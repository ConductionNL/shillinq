<?php

/**
 * Ledger Pivot Controller
 *
 * GET /api/analysis/pivot: the result of posted ledger lines over two chosen
 * axes for one administration the caller belongs to
 * (reporting-custom-analysis REQ-RCA-002).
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
 * @spec openspec/specs/financial-dashboard-graphs/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Controller;

use OCA\Shillinq\Kernel\AppIdentity;
use OCA\Shillinq\Kernel\Contracts\AdministrationContextServiceInterface;
use OCA\Shillinq\Kernel\Contracts\LedgerPivotServiceInterface;
use OCA\Shillinq\Kernel\Exception\LedgerPivotRefusedException;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use Psr\Log\LoggerInterface;

/**
 * Serves the financial pivot.
 *
 * @spec openspec/specs/financial-dashboard-graphs/spec.md
 */
class LedgerPivotController extends Controller {

	/**
	 * Constructor.
	 *
	 * @param IRequest                     $request The request.
	 * @param AdministrationContextServiceInterface $context The caller's administrations.
	 * @param LedgerPivotServiceInterface           $pivot   The pivot.
	 * @param LoggerInterface              $logger  The logger.
	 */
	public function __construct(
		IRequest $request,
		private readonly AdministrationContextServiceInterface $context,
		private readonly LedgerPivotServiceInterface $pivot,
		private readonly LoggerInterface $logger,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);

	}//end __construct()

	/**
	 * GET /api/analysis/pivot?rows=&columns=&from=&to=&administrationId=
	 *
	 * The administration defaults to the one the caller is working in. One the
	 * caller is not a member of is masked as absent (ADR-005).
	 *
	 * @return JSONResponse The pivot, 400 on a refused request, 401, a masked 404 or 500.
	 *
	 * @spec openspec/specs/financial-dashboard-graphs/spec.md
	 */
	#[NoAdminRequired]
	public function pivot(): JSONResponse {
		if ($this->context->currentUserId() === null) {
			return new JSONResponse(['error' => 'Not authenticated'], Http::STATUS_UNAUTHORIZED);
		}

		$administrationId = $this->administrationId();
		if ($administrationId === '') {
			return new JSONResponse(['error' => 'No administration selected'], Http::STATUS_BAD_REQUEST);
		}

		if ($this->context->canAccess(administrationId: $administrationId) === false) {
			return new JSONResponse(['error' => 'Not found'], Http::STATUS_NOT_FOUND);
		}

		return $this->pivoted(administrationId: $administrationId);
	}//end pivot()

	/**
	 * The requested administration, else the one the caller is working in, trimmed; '' when neither is set.
	 *
	 * @return string
	 */
	private function administrationId(): string {
		$administrationId = trim((string)$this->request->getParam('administrationId', ''));
		if ($administrationId !== '') {
			return $administrationId;
		}

		return trim((string)($this->context->buildContext()['activeAdministrationId'] ?? ''));
	}//end administrationId()

	/**
	 * The pivot over the requested axes and period, the 400 for a refused request or the logged 500.
	 *
	 * @param string $administrationId The administration, already checked.
	 *
	 * @return JSONResponse
	 */
	private function pivoted(string $administrationId): JSONResponse {
		try {
			return new JSONResponse($this->pivotOf(administrationId: $administrationId));
		} catch (LedgerPivotRefusedException $refusal) {
			// Only the service's own refusals, worded for the caller, reach the response (REQ-003).
			return new JSONResponse(['message' => $refusal->getMessage(), 'error' => $refusal->slug], Http::STATUS_BAD_REQUEST);
		} catch (\Throwable $e) {
			$this->logger->error('LedgerPivotController: pivot failed', ['exception' => $e->getMessage()]);
			return new JSONResponse(['error' => 'Pivot unavailable'], Http::STATUS_INTERNAL_SERVER_ERROR);
		}
	}//end pivoted()

	/**
	 * Ask the pivot over the rows, columns, from and to parameters, read in that order.
	 *
	 * @param string $administrationId The administration, already checked.
	 *
	 * @return array<string,mixed>
	 */
	private function pivotOf(string $administrationId): array {
		return $this->pivot->pivot(
			administrationId: $administrationId,
			request: [
				'rowAxis' => (string)$this->request->getParam('rows', ''),
				'columnAxis' => (string)$this->request->getParam('columns', ''),
				'from' => (string)$this->request->getParam('from', ''),
				'to' => (string)$this->request->getParam('to', ''),
			]
		);
	}//end pivotOf()
}//end class
