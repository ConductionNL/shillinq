<?php

/**
 * Lease Audit Pack Exporter
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\Shillinq\Service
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

namespace OCA\Shillinq\Service;

/**
 * Builds the audit pack of a lease and records the export before handing it over.
 *
 * @spec openspec/changes/lease-audit-pack-export/specs/bookkeeping-lease-disclosures/spec.md
 */
class LeaseAuditPackExporter {

	/**
	 * Constructor.
	 *
	 * @param LeaseAuditPackGenerator      $generator Builds the pack index, scoped to the administration.
	 * @param LeaseAuditPackExportRecorder $recorder  Writes the export to the audit trail.
	 */
	public function __construct(
		private readonly LeaseAuditPackGenerator $generator,
		private readonly LeaseAuditPackExportRecorder $recorder,
	) {
	}//end __construct()

	/**
	 * The pack index, recorded on the audit trail; null when the lease is outside the administration.
	 *
	 * @param LeaseAuditPackRequest $export The lease, administration and operator.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @throws \Throwable When the pack cannot be built or the export cannot be recorded.
	 *
	 * @spec openspec/changes/lease-audit-pack-export/specs/bookkeeping-lease-disclosures/spec.md
	 */
	public function export(LeaseAuditPackRequest $export): ?array {
		$pack = $this->generator->generate(
			leaseContractId: $export->leaseId,
			administrationId: $export->administrationId,
			operatorId: $export->operatorId
		);
		if ($pack === null) {
			return null;
		}

		$this->recorder->record(export: $export);

		return $pack;
	}//end export()
}//end class
