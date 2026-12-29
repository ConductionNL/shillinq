<?php

/**
 * VAT Position Controller
 *
 * GET /api/vat-position?administrationId=&period= answers the running VAT
 * position of a period per return box (REQ-VPS-001). Authenticated with
 * #[NoAdminRequired] and authorised per administration through
 * AdministrationContextService::canAccess(): an administration the caller is
 * not a member of answers 404, the same as one that does not exist.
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
 * @spec openspec/changes/archive/2026-11-24-tax-vat-position-and-suppletie/tasks.md#task-1.2
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Controller;

use DateTimeImmutable;
use OCA\Shillinq\Kernel\AppIdentity;
use OCA\Shillinq\Kernel\Contracts\AdministrationContextServiceInterface;
use OCA\Shillinq\Kernel\Contracts\VatPositionServiceInterface;
use OCA\Shillinq\Kernel\Exception\VatPositionRefusedException;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * The VAT position endpoint.
 *
 * @spec openspec/changes/archive/2026-11-24-tax-vat-position-and-suppletie/tasks.md#task-1.2
 */
class VatPositionController extends Controller {

	/**
	 * The shape of an administration id.
	 *
	 * @var string
	 */
	private const ID_PATTERN = '/^[A-Za-z0-9_.\\-]{1,64}$/';

	/**
	 * Constructor.
	 *
	 * @param IRequest                              $request  The request.
	 * @param VatPositionServiceInterface           $position The position service.
	 * @param IUserSession                          $session  The user session.
	 * @param AdministrationContextServiceInterface $context  The caller's administrations.
	 * @param LoggerInterface                       $logger   The logger.
	 */
	public function __construct(
		IRequest $request,
		private readonly VatPositionServiceInterface $position,
		private readonly IUserSession $session,
		private readonly AdministrationContextServiceInterface $context,
		private readonly LoggerInterface $logger,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * The VAT position of an administration for a period.
	 *
	 * Without `administrationId` the caller's active administration is read; without `period`
	 * the quarter of today, the open period.
	 *
	 * @return JSONResponse 200 with the position; 400 without any administration or for a malformed
	 *                      period; 401 without a user; 404 for an administration the caller may not see.
	 *
	 * @spec openspec/changes/archive/2026-11-24-tax-vat-position-and-suppletie/tasks.md#task-1.2
	 */
	#[NoAdminRequired]
	public function show(): JSONResponse {
		if ($this->session->getUser() === null) {
			return new JSONResponse(['error' => 'Not logged in'], Http::STATUS_UNAUTHORIZED);
		}

		$administrationId = trim((string)$this->request->getParam('administrationId', ''));
		if ($administrationId === '') {
			// The VAT reports page asks without one: the caller's active administration.
			$administrationId = (string)($this->context->buildContext()['activeAdministrationId'] ?? '');
		}

		if (preg_match(self::ID_PATTERN, $administrationId) !== 1) {
			return new JSONResponse(['error' => 'administrationId is required'], Http::STATUS_BAD_REQUEST);
		}

		if ($this->context->canAccess(administrationId: $administrationId) === false) {
			return new JSONResponse(['error' => 'Administration not found'], Http::STATUS_NOT_FOUND);
		}

		$period = trim((string)$this->request->getParam('period', ''));
		if ($period === '') {
			$period = self::openQuarter(today: new DateTimeImmutable());
		}

		try {
			$position = $this->position->positionFor(administrationId: $administrationId, period: $period);
		} catch (VatPositionRefusedException $refusal) {
			// Only the service's own refusals, worded for the caller, reach the response (REQ-003).
			return new JSONResponse(['message' => $refusal->getMessage(), 'error' => $refusal->slug], Http::STATUS_BAD_REQUEST);
		} catch (\Throwable $e) {
			$this->logger->error(
				'VatPositionController: failed to read the VAT position',
				['administrationId' => $administrationId, 'period' => $period, 'exception' => $e->getMessage()]
			);

			return new JSONResponse(['error' => 'Failed to read the VAT position'], Http::STATUS_INTERNAL_SERVER_ERROR);
		}

		$position['boxes'] = self::withRowIds(boxes: (array)($position['boxes'] ?? []));

		return new JSONResponse(['data' => $position], Http::STATUS_OK);
	}//end show()

	/**
	 * The quarter a day falls in, as `YYYY-Qn`: the open period the VAT reports page shows.
	 *
	 * @param DateTimeImmutable $today The day.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/archive/2026-11-24-tax-vat-position-and-suppletie/tasks.md#task-1.3
	 */
	public static function openQuarter(DateTimeImmutable $today): string {
		return $today->format('Y') . '-Q' . (string)intdiv(((int)$today->format('n') + 2), 3);
	}//end openQuarter()

	/**
	 * Each box with an `id` (box, type and rate), so a table can key and act on its rows.
	 *
	 * @param array<int,array<string,mixed>> $boxes The boxes.
	 *
	 * @return array<int,array<string,mixed>>
	 *
	 * @spec openspec/changes/archive/2026-11-24-tax-vat-position-and-suppletie/tasks.md#task-1.3
	 */
	private static function withRowIds(array $boxes): array {
		foreach ($boxes as $index => $box) {
			if (is_array($box) === false) {
				continue;
			}

			$boxes[$index] = ['id' => implode('-', [(string)($box['returnBox'] ?? ''), (string)($box['type'] ?? ''), (string)($box['taxRate'] ?? '')])] + $box;
		}

		return $boxes;
	}//end withRowIds()
}//end class
