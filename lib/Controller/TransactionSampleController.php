<?php

/**
 * Transaction Sample Controller
 *
 * The steekproef of the rekenkamer audit pack (REQ-REK-002): a reproducible
 * sample of the posted GL transactions of one period.
 *
 * @category Controller
 * @package  OCA\Shillinq\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bookkeeping-rekenkamer-audit-pack/spec.md#requirement-an-auditor-draws-a-reproducible-sample-of-posted-transactions-req-rek-002
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Controller;

use OCA\Shillinq\Kernel\AppIdentity;
use OCA\Shillinq\Kernel\Contracts\AdministrationContextServiceInterface;
use OCA\Shillinq\Kernel\Contracts\TransactionSampleServiceInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * GET /api/audit/sample?periodId=…&sampleSize=…&seed=…[&administrationId=…]
 *
 * Authenticated (#[NoAdminRequired]) and authorised per administration here,
 * through AdministrationContextService::canAccess() (ADR-005): an
 * administration the caller may not read answers the same 404 as one that
 * does not exist. Without `administrationId` the caller's active
 * administration is used.
 *
 * @spec openspec/specs/bookkeeping-rekenkamer-audit-pack/spec.md#requirement-an-auditor-draws-a-reproducible-sample-of-posted-transactions-req-rek-002
 */
class TransactionSampleController extends Controller {

	/**
	 * What an administration or period id may look like.
	 */
	private const ID_PATTERN = '/^[A-Za-z0-9_.\-]{1,64}$/';

	/**
	 * The largest sample one request may draw.
	 */
	public const MAX_SAMPLE_SIZE = 500;

	/**
	 * The longest seed accepted.
	 */
	private const MAX_SEED_LENGTH = 128;

	/**
	 * Constructor.
	 *
	 * @param IRequest                              $request The request.
	 * @param AdministrationContextServiceInterface $context Who the caller is and which administrations they may read.
	 * @param TransactionSampleServiceInterface     $samples Draws the sample.
	 * @param LoggerInterface                       $logger  Where a failed draw is reported.
	 *
	 * @spec openspec/specs/bookkeeping-rekenkamer-audit-pack/spec.md#requirement-an-auditor-draws-a-reproducible-sample-of-posted-transactions-req-rek-002
	 */
	public function __construct(
		IRequest $request,
		private readonly AdministrationContextServiceInterface $context,
		private readonly TransactionSampleServiceInterface $samples,
		private readonly LoggerInterface $logger,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * A reproducible sample of the posted GL transactions of one period.
	 *
	 * @return JSONResponse 200 `{administrationId, periodId, sampleSize, seed, seedHash, population, results}`;
	 *                      400 for a missing or malformed parameter; 401 anonymous; 404 for an
	 *                      administration the caller may not read or that does not exist; 500 without detail.
	 *
	 * @spec openspec/specs/bookkeeping-rekenkamer-audit-pack/spec.md#requirement-an-auditor-draws-a-reproducible-sample-of-posted-transactions-req-rek-002
	 */
	#[NoAdminRequired]
	public function index(): JSONResponse {
		if ($this->context->currentUserId() === null) {
			return new JSONResponse(['error' => 'Not authenticated'], Http::STATUS_UNAUTHORIZED);
		}

		$administrationId = trim((string) $this->request->getParam('administrationId', ''));
		if ($administrationId === '') {
			$administrationId = (string) ($this->context->buildContext()['activeAdministrationId'] ?? '');
		}

		$periodId   = trim((string) $this->request->getParam('periodId', ''));
		$seed       = trim((string) $this->request->getParam('seed', ''));
		$sampleSize = filter_var($this->request->getParam('sampleSize', ''), FILTER_VALIDATE_INT);

		$invalid = self::invalidParameter(
			params: ['administrationId' => $administrationId, 'periodId' => $periodId, 'sampleSize' => $sampleSize, 'seed' => $seed]
		);
		if ($invalid !== null) {
			return new JSONResponse(['error' => $invalid], Http::STATUS_BAD_REQUEST);
		}

		if ($this->context->canAccess(administrationId: $administrationId) === false) {
			// 404, never 403: a 403 would confirm the administration exists.
			return new JSONResponse(['error' => 'Administration not found'], Http::STATUS_NOT_FOUND);
		}

		try {
			$sample = $this->samples->sample(
				administrationId: $administrationId,
				periodId: $periodId,
				sampleSize: (int) $sampleSize,
				seed: $seed
			);
		} catch (Throwable $e) {
			$this->logger->error(
				'[TransactionSampleController] Could not draw the sample: ' . $e->getMessage(),
				['administrationId' => $administrationId, 'periodId' => $periodId]
			);
			return new JSONResponse(['error' => 'Could not draw the sample'], Http::STATUS_INTERNAL_SERVER_ERROR);
		}

		return new JSONResponse($sample);
	}//end index()

	/**
	 * What is wrong with the parameters, or null when they are usable.
	 *
	 * @param array<string, mixed> $params The parameters. Keys: administrationId ('' when none is known), periodId,
	 *                                     sampleSize (false when not a whole number), seed.
	 *
	 * @return string|null The refusal message, or null.
	 *
	 * @spec openspec/specs/bookkeeping-rekenkamer-audit-pack/spec.md#requirement-an-auditor-draws-a-reproducible-sample-of-posted-transactions-req-rek-002
	 */
	private static function invalidParameter(array $params): ?string {
		$administrationId = (string)$params['administrationId'];
		$periodId         = (string)$params['periodId'];
		$sampleSize       = $params['sampleSize'];
		$seed             = (string)$params['seed'];
		if (preg_match(self::ID_PATTERN, $administrationId) !== 1) {
			return 'administrationId must be a valid identifier';
		}

		if (preg_match(self::ID_PATTERN, $periodId) !== 1) {
			return 'periodId must be a valid identifier';
		}

		return self::invalidSizeOrSeed(sampleSize: $sampleSize, seed: $seed);
	}//end invalidParameter()

	/**
	 * Refuse a sample size or seed outside its allowed range.
	 *
	 * @param int|false $sampleSize The parsed sample size, false when not a whole number.
	 * @param string    $seed       The seed.
	 *
	 * @return string|null The refusal message, or null.
	 */
	private static function invalidSizeOrSeed(int|false $sampleSize, string $seed): ?string {
		if ($sampleSize === false || $sampleSize < 1 || $sampleSize > self::MAX_SAMPLE_SIZE) {
			return 'sampleSize must be a whole number from 1 to ' . self::MAX_SAMPLE_SIZE;
		}

		if ($seed === '' || mb_strlen($seed) > self::MAX_SEED_LENGTH) {
			return 'seed must be 1 to ' . self::MAX_SEED_LENGTH . ' characters';
		}

		return null;
	}//end invalidSizeOrSeed()
}//end class
