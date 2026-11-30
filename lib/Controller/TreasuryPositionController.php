<?php

/**
 * Treasury Position Controller
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * GET /api/v1/public-sector/treasury-position: the daily treasury position
 * (schatkistbankieren) of one administration with its threshold amount, the
 * line and reference line the Treasury position dashboard draws.
 *
 * ## Authorisation posture
 *
 * `#[NoAdminRequired]`: reading a treasury position is a finance capability,
 * not an admin one. The only identifier crossing the boundary is the optional
 * `administrationId`; it (or the caller's active administration) is checked
 * with AdministrationContextServiceInterface::canAccess() and an
 * administration the caller is no member of is masked as 404 (ADR-005).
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
 * @spec openspec/specs/bookkeeping-wet-fido-treasury/spec.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\Controller;

use OCA\Shillinq\Kernel\AppIdentity;
use OCA\Shillinq\Kernel\Contracts\AdministrationContextServiceInterface;
use OCA\Shillinq\Service\TreasuryPositionSeries;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use OCP\IRequest;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Serves the treasury position series of one administration.
 *
 * @spec openspec/specs/bookkeeping-wet-fido-treasury/spec.md
 */
class TreasuryPositionController extends Controller {

	/**
	 * The window when the request names none: one quarter.
	 *
	 * @var integer
	 */
	public const DEFAULT_DAYS = 90;

	/**
	 * The longest window a request may ask for: one leap year.
	 *
	 * @var integer
	 */
	public const MAX_DAYS = 366;

	/**
	 * Construct the controller.
	 *
	 * @param IRequest                              $request The request.
	 * @param IL10N                                 $l10n    Translations for error messages.
	 * @param LoggerInterface                       $logger  Logger, never receives a record body.
	 * @param TreasuryPositionSeries                $series  Reads the positions.
	 * @param AdministrationContextServiceInterface $context The caller's administrations (ADR-005).
	 */
	public function __construct(
		IRequest $request,
		private readonly IL10N $l10n,
		private readonly LoggerInterface $logger,
		private readonly TreasuryPositionSeries $series,
		private readonly AdministrationContextServiceInterface $context,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * GET /api/v1/public-sector/treasury-position?administrationId=&days=
	 *
	 * @return JSONResponse `{dates, position, threshold, currency, daysAboveThreshold}`, 400, 401, a masked 404 or 500.
	 *
	 * @spec openspec/specs/bookkeeping-wet-fido-treasury/spec.md
	 */
	#[NoAdminRequired]
	public function series(): JSONResponse {
		if ($this->context->currentUserId() === null) {
			return $this->error(message: $this->l10n->t('Not logged in'), status: Http::STATUS_UNAUTHORIZED);
		}

		$days = $this->days();
		if ($days === null) {
			return $this->error(message: $this->l10n->t('days must be a whole number from 1 to 366'), status: Http::STATUS_BAD_REQUEST);
		}

		$administrationId = $this->administrationId();
		if ($administrationId === '') {
			return $this->error(message: $this->l10n->t('No administration selected'), status: Http::STATUS_BAD_REQUEST);
		}

		if ($this->context->canAccess(administrationId: $administrationId) === false) {
			return $this->error(message: $this->l10n->t('Not found'), status: Http::STATUS_NOT_FOUND);
		}

		try {
			return new JSONResponse($this->series->series(administrationId: $administrationId, days: $days));
		} catch (Throwable $e) {
			$this->logger->error('Treasury position series failed: '.$e->getMessage(), ['exception' => $e]);
			return $this->error(message: $this->l10n->t('The treasury position could not be read'), status: Http::STATUS_INTERNAL_SERVER_ERROR);
		}
	}//end series()

	/**
	 * The requested window in days, the default without one, null when malformed.
	 *
	 * @return integer|null The window, or null.
	 */
	private function days(): ?int {
		$raw = trim((string)$this->request->getParam('days', ''));
		if ($raw === '') {
			return self::DEFAULT_DAYS;
		}

		if (preg_match('/^\d{1,3}$/', $raw) !== 1 || (int)$raw < 1 || (int)$raw > self::MAX_DAYS) {
			return null;
		}

		return (int)$raw;
	}//end days()

	/**
	 * The administrationId parameter, or the administration the user works in.
	 *
	 * @return string The administration id, '' when none.
	 */
	private function administrationId(): string {
		$administrationId = trim((string)$this->request->getParam('administrationId', ''));
		if ($administrationId === '') {
			$administrationId = trim((string)($this->context->buildContext()['activeAdministrationId'] ?? ''));
		}

		return $administrationId;
	}//end administrationId()

	/**
	 * An error envelope.
	 *
	 * @param string  $message The translated message.
	 * @param integer $status  The HTTP status.
	 *
	 * @return JSONResponse The response.
	 */
	private function error(string $message, int $status): JSONResponse {
		return new JSONResponse(['error' => $message], $status);
	}//end error()
}//end class
