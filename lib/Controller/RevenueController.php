<?php

/**
 * Revenue Controller
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Tier-2 read-only IFRS 15 revenue cut-off API (REQ-IFRS15-007, REQ-IFRS15-008).
 * Exposes a single GET endpoint that returns the per-contract revenue cut-off for
 * one administration + period end: cumulative recognised, contract asset /
 * liability split, allocated transaction price, and the remaining-performance-
 * obligation amount. The endpoint is available to any authenticated user
 * (#[NoAdminRequired]); the administration scope is validated AND authorised
 * here against the caller's memberships
 * (AdministrationContextService::canAccess(), ADR-005 IDOR-safety, REQ-MA-001).
 *
 * ⚠️ This paragraph used to claim the scope was "validated and reads are
 * delegated to OpenRegister's ObjectService, which enforces multitenancy / RBAC,
 * so no cross-administration data leaks". The validation was a character-class
 * regex, no administration term reached OpenRegister, and OpenRegister grants
 * everything on a schema with no `authorization` block. The cut-off is a
 * derived read — there is no create/update/delete route (the ContractAsset /
 * ContractLiability / RevenueWaterfall schemas are read-only).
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
 * @spec openspec/changes/archive/2026-06-14-bookkeeping-ifrs15-revenue/tasks.md#task-17
 */

declare(strict_types=1);

namespace OCA\Shillinq\Controller;

use OCA\Shillinq\Kernel\AppIdentity;
use OCA\Shillinq\Kernel\Contracts\AdministrationContextServiceInterface;
use OCA\Shillinq\Kernel\Contracts\RevenueCutoffServiceInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * GET /api/revenue-cutoff — per-contract IFRS 15 revenue cut-off for a period.
 *
 * @spec openspec/changes/archive/2026-06-14-bookkeeping-ifrs15-revenue/tasks.md#task-17
 */
class RevenueController extends Controller {
	/**
	 * Constructor for the RevenueController.
	 *
	 * @param IRequest $request The request object.
	 * @param RevenueCutoffServiceInterface $cutoffService The revenue cut-off computation service.
	 * @param IUserSession $userSession Session for the auth body-guard.
	 * @param AdministrationContextServiceInterface $context RBAC guard — resolves the user's administration memberships.
	 * @param LoggerInterface $logger Logger for diagnostics (no stack traces to client).
	 *
	 * @return void
	 */
	public function __construct(
		IRequest $request,
		private readonly RevenueCutoffServiceInterface $cutoffService,
		private readonly IUserSession $userSession,
		private readonly AdministrationContextServiceInterface $context,
		private readonly LoggerInterface $logger,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * Return the per-contract revenue cut-off for a period (REQ-IFRS15-007, REQ-IFRS15-008).
	 *
	 * Query parameters:
	 *  - administration_id (required) administration scope (ADR-005 IDOR-safety).
	 *  - period_end        (required) ISO date the cut-off covers.
	 *
	 * Returns HTTP 200 with { data, total } on success; HTTP 400 on a missing or
	 * malformed parameter; HTTP 500 (without a stack trace) on an unexpected fetch
	 * failure.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookkeeping-ifrs15-revenue/tasks.md#task-17
	 */
	#[NoAdminRequired]
	public function cutoff(): JSONResponse {
		if ($this->userSession->getUser() === null) {
			return new JSONResponse(['error' => 'Authentication required'], Http::STATUS_UNAUTHORIZED);
		}

		$administrationId = trim((string)$this->request->getParam('administration_id', ''));
		$periodEnd = trim((string)$this->request->getParam('period_end', ''));

		$refusal = $this->inputRefusal(administrationId: $administrationId, periodEnd: $periodEnd)
			?? $this->accessRefusal(administrationId: $administrationId);
		if ($refusal !== null) {
			return $refusal;
		}

		return $this->computed(administrationId: $administrationId, periodEnd: $periodEnd);
	}//end cutoff()

	/**
	 * The 400 for a missing administration or period end, then for a malformed one.
	 *
	 * @param string $administrationId The trimmed administration id.
	 * @param string $periodEnd        The trimmed period end.
	 *
	 * @return JSONResponse|null The refusal, or null.
	 */
	private function inputRefusal(string $administrationId, string $periodEnd): ?JSONResponse {
		if ($administrationId === '') {
			return $this->badRequest(error: 'administration_id is required');
		}

		if ($periodEnd === '') {
			return $this->badRequest(error: 'period_end is required');
		}

		return $this->shapeRefusal(administrationId: $administrationId, periodEnd: $periodEnd);
	}//end inputRefusal()

	/**
	 * The 400 for a malformed administration id or a non-ISO period end.
	 *
	 * Reject obviously malformed identifiers before touching the data layer
	 * (ADR-005 input validation) — administration ids are short slugs; the
	 * period_end must be an ISO date (YYYY-MM-DD).
	 *
	 * @param string $administrationId The administration id.
	 * @param string $periodEnd        The period end.
	 *
	 * @return JSONResponse|null The refusal, or null.
	 */
	private function shapeRefusal(string $administrationId, string $periodEnd): ?JSONResponse {
		if (preg_match('/^[A-Za-z0-9_.\\-]{1,64}$/', $administrationId) !== 1) {
			return $this->badRequest(error: 'administration_id must be a valid administration identifier');
		}

		if (preg_match('/^\\d{4}-\\d{2}-\\d{2}$/', $periodEnd) !== 1) {
			return $this->badRequest(error: 'period_end must be an ISO date (YYYY-MM-DD)');
		}

		return null;
	}//end shapeRefusal()

	/**
	 * ⚠️ The checks before are INPUT VALIDATION. The docblock's "ADR-005
	 * IDOR-safety" needs a membership check, which is this (REQ-MA-001):
	 * a masked 404.
	 *
	 * @param string $administrationId The administration.
	 *
	 * @return JSONResponse|null The refusal, or null.
	 *
	 * @spec openspec/specs/security-endpoint-guards/spec.md#req-001
	 */
	private function accessRefusal(string $administrationId): ?JSONResponse {
		if ($this->context->canAccess(administrationId: $administrationId) === false) {
			return new JSONResponse(['error' => 'Administration not found'], Http::STATUS_NOT_FOUND);
		}

		return null;
	}//end accessRefusal()

	/**
	 * A 400 with an error.
	 *
	 * @param string $error The error.
	 *
	 * @return JSONResponse
	 */
	private function badRequest(string $error): JSONResponse {
		return new JSONResponse(
			['error' => $error],
			Http::STATUS_BAD_REQUEST
		);
	}//end badRequest()

	/**
	 * Compute the revenue cut-off; a failure is a logged 500.
	 *
	 * @param string $administrationId The authorised administration.
	 * @param string $periodEnd        The period end.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookkeeping-ifrs15-revenue/tasks.md#task-17
	 */
	private function computed(string $administrationId, string $periodEnd): JSONResponse {
		try {
			$result = $this->cutoffService->compute(
				administrationId: $administrationId,
				periodEnd: $periodEnd
			);
		} catch (\Throwable $e) {
			return $this->computeFailed(
				context: ['administrationId' => $administrationId, 'periodEnd' => $periodEnd],
				e: $e
			);
		}//end try

		return new JSONResponse($result, Http::STATUS_OK);
	}//end computed()

	/**
	 * Log a failed computation and answer 500 without a stack trace.
	 *
	 * @param array<string, string> $context The administration and period end, as log context.
	 * @param \Throwable            $e       The failure.
	 *
	 * @return JSONResponse
	 */
	private function computeFailed(array $context, \Throwable $e): JSONResponse {
		$this->logger->error(
			'RevenueController: failed to compute revenue cut-off',
			$context + ['exception' => $e->getMessage()]
		);

		return new JSONResponse(
			['error' => 'Failed to compute revenue cut-off'],
			Http::STATUS_INTERNAL_SERVER_ERROR
		);
	}//end computeFailed()
}//end class
