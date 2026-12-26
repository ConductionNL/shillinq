<?php

/**
 * Lease Audit Pack Controller
 *
 * The auditor's "Export audit pack" action on a lease contract.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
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
 * @spec openspec/changes/lease-audit-pack-export/specs/bookkeeping-lease-disclosures/spec.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\Controller;

use OCA\Shillinq\Kernel\AppIdentity;
use OCA\Shillinq\Service\AdministrationContextService;
use OCA\Shillinq\Service\LeaseAuditPackExporter;
use OCA\Shillinq\Service\LeaseAuditPackRequest;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Exports the audit-pack index of one lease as a JSON download.
 *
 * @spec openspec/changes/lease-audit-pack-export/specs/bookkeeping-lease-disclosures/spec.md
 */
class LeaseAuditPackController extends Controller {

	/**
	 * Construct the controller.
	 *
	 * @param IRequest                     $request  The request object.
	 * @param LeaseAuditPackExporter       $exporter Builds the pack and records the export.
	 * @param AdministrationContextService $context  The caller's administrations.
	 * @param LoggerInterface              $logger   Logger (no stack traces to client).
	 */
	public function __construct(
		IRequest $request,
		private readonly LeaseAuditPackExporter $exporter,
		private readonly AdministrationContextService $context,
		private readonly LoggerInterface $logger,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * Export the audit pack of a lease.
	 *
	 * Query parameters: `lease_id` and `administration_id`, both required. An
	 * administration the caller is not a member of, and a lease outside it, are
	 * both answered "not found" (ADR-005). The export is recorded on the audit
	 * trail before it is handed over; when it cannot be recorded nothing is
	 * exported.
	 *
	 * @return JSONResponse|DataDownloadResponse The pack index as a JSON download; 400, 401 or 404 otherwise.
	 *
	 * @spec openspec/changes/lease-audit-pack-export/specs/bookkeeping-lease-disclosures/spec.md
	 */
	#[NoAdminRequired]
	public function export(): JSONResponse|DataDownloadResponse {
		$ask = $this->askedFor();

		if ($ask === null) {
			return $this->signInRequired();
		}

		return $this->refusal(ask: $ask) ?? $this->exported(ask: $ask);
	}//end export()

	/**
	 * The lease and administration the request names, for the signed-in operator; null without a user.
	 *
	 * @return LeaseAuditPackRequest|null
	 */
	private function askedFor(): ?LeaseAuditPackRequest {
		$operatorId = $this->context->currentUserId();
		if ($operatorId === null) {
			return null;
		}

		return new LeaseAuditPackRequest(
			leaseId: trim((string)$this->request->getParam('lease_id', '')),
			administrationId: trim((string)$this->request->getParam('administration_id', '')),
			operatorId: $operatorId
		);
	}//end askedFor()

	/**
	 * The 401 for a request without a signed-in user.
	 *
	 * @return JSONResponse
	 */
	private function signInRequired(): JSONResponse {
		return new JSONResponse(['error' => 'Authentication required'], Http::STATUS_UNAUTHORIZED);
	}//end signInRequired()

	/**
	 * The 400 for a malformed identifier, or the 404 for an administration the caller is not in.
	 *
	 * @param LeaseAuditPackRequest $ask The request.
	 *
	 * @return JSONResponse|null The refusal, or null.
	 */
	private function refusal(LeaseAuditPackRequest $ask): ?JSONResponse {
		if ($ask->isWellFormed() === false) {
			return new JSONResponse(
				['error' => 'lease_id and administration_id must be valid identifiers'],
				Http::STATUS_BAD_REQUEST
			);
		}

		if ($this->context->canAccess(administrationId: $ask->administrationId) === false) {
			return new JSONResponse(['error' => 'Not found'], Http::STATUS_NOT_FOUND);
		}

		return null;
	}//end refusal()

	/**
	 * Build, record and hand over the pack; a lease out of scope is "not found", a failure a logged 500.
	 *
	 * @param LeaseAuditPackRequest $ask The checked request.
	 *
	 * @return JSONResponse|DataDownloadResponse
	 */
	private function exported(LeaseAuditPackRequest $ask): JSONResponse|DataDownloadResponse {
		try {
			$pack = $this->exporter->export(export: $ask);
		} catch (Throwable $e) {
			$this->logger->error(
				'LeaseAuditPackController: failed to export the audit pack',
				['leaseId' => $ask->leaseId, 'exception' => $e->getMessage()]
			);

			return new JSONResponse(['error' => 'Failed to export the audit pack'], Http::STATUS_INTERNAL_SERVER_ERROR);
		}

		if ($pack === null) {
			return new JSONResponse(['error' => 'Not found'], Http::STATUS_NOT_FOUND);
		}

		return $this->download(pack: $pack, leaseId: $ask->leaseId);
	}//end exported()

	/**
	 * The pack index as a JSON download named after the lease.
	 *
	 * @param array<string, mixed> $pack    The pack index.
	 * @param string               $leaseId The lease.
	 *
	 * @return DataDownloadResponse
	 */
	private function download(array $pack, string $leaseId): DataDownloadResponse {
		$json = (string)json_encode($pack, (JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

		return new DataDownloadResponse($json, 'lease-audit-pack-' . $leaseId . '.json', 'application/json');
	}//end download()
}//end class
