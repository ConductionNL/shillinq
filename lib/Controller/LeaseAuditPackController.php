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
use OCA\Shillinq\Service\LeaseAuditPackExportRecorder;
use OCA\Shillinq\Service\LeaseAuditPackGenerator;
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
	 * Identifier validation pattern (short slugs).
	 *
	 * @var string
	 */
	private const ID_PATTERN = '/^[A-Za-z0-9_.\\-]{1,64}$/';

	/**
	 * Construct the controller.
	 *
	 * @param IRequest                     $request   The request object.
	 * @param LeaseAuditPackGenerator      $generator Builds the pack index, scoped to the administration.
	 * @param LeaseAuditPackExportRecorder $recorder  Writes the export to the audit trail.
	 * @param AdministrationContextService $context   The caller's administrations.
	 * @param LoggerInterface              $logger    Logger (no stack traces to client).
	 */
	public function __construct(
		IRequest $request,
		private readonly LeaseAuditPackGenerator $generator,
		private readonly LeaseAuditPackExportRecorder $recorder,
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
		$operatorId = $this->context->currentUserId();
		if ($operatorId === null) {
			return new JSONResponse(['error' => 'Authentication required'], Http::STATUS_UNAUTHORIZED);
		}

		$leaseId          = trim((string)$this->request->getParam('lease_id', ''));
		$administrationId = trim((string)$this->request->getParam('administration_id', ''));
		if (preg_match(self::ID_PATTERN, $leaseId) !== 1 || preg_match(self::ID_PATTERN, $administrationId) !== 1) {
			return new JSONResponse(
				['error' => 'lease_id and administration_id must be valid identifiers'],
				Http::STATUS_BAD_REQUEST
			);
		}

		if ($this->context->canAccess(administrationId: $administrationId) === false) {
			return new JSONResponse(['error' => 'Not found'], Http::STATUS_NOT_FOUND);
		}

		return $this->exported(leaseId: $leaseId, administrationId: $administrationId, operatorId: $operatorId);
	}//end export()

	/**
	 * Build, record and hand over the pack; a lease out of scope is "not found", a failure a logged 500.
	 *
	 * @param string $leaseId          The lease contract.
	 * @param string $administrationId The administration, already checked against the caller.
	 * @param string $operatorId       The caller.
	 *
	 * @return JSONResponse|DataDownloadResponse
	 */
	private function exported(string $leaseId, string $administrationId, string $operatorId): JSONResponse|DataDownloadResponse {
		try {
			$pack = $this->generator->generate(
				leaseContractId: $leaseId,
				administrationId: $administrationId,
				operatorId: $operatorId
			);
			if ($pack === null) {
				return new JSONResponse(['error' => 'Not found'], Http::STATUS_NOT_FOUND);
			}

			$this->recorder->record(leaseContractId: $leaseId, administrationId: $administrationId, operatorId: $operatorId);
		} catch (Throwable $e) {
			$this->logger->error(
				'LeaseAuditPackController: failed to export the audit pack',
				['leaseId' => $leaseId, 'administrationId' => $administrationId, 'exception' => $e->getMessage()]
			);

			return new JSONResponse(['error' => 'Failed to export the audit pack'], Http::STATUS_INTERNAL_SERVER_ERROR);
		}//end try

		return new DataDownloadResponse(
			(string)json_encode($pack, (JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)),
			'lease-audit-pack-' . $leaseId . '.json',
			'application/json'
		);
	}//end exported()
}//end class
