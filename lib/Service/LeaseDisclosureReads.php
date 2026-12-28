<?php

/**
 * Lease Disclosure Reads
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The register reads behind a lease disclosure: the administration's active
 * leases and the note on its low-value threshold. A failed read gives none, so
 * a disclosure still generates (ADR-005).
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
 * @spec openspec/specs/bookkeeping-lease-disclosures/spec.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Reads the leases and exemption policies a lease disclosure is built from.
 *
 * @spec openspec/specs/bookkeeping-lease-disclosures/spec.md
 */
class LeaseDisclosureReads {

	/**
	 * Construct the reader.
	 *
	 * @param ObjectServiceInterface $objectService OpenRegister's object service.
	 * @param LoggerInterface        $logger        Logs a failed read.
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The administration's active and modified leases, as payloads.
	 *
	 * @param string $register         The register slug.
	 * @param string $administrationId Administration scope.
	 *
	 * @return list<array<string,mixed>>
	 *
	 * @spec openspec/specs/bookkeeping-lease-disclosures/spec.md
	 */
	public function activeLeases(string $register, string $administrationId): array {
		$rows = $this->rows(schema: 'LeaseContract', register: $register, administrationId: $administrationId);

		return array_values(
			array_filter(
				array_map(static fn ($row): ?array => self::payload(row: $row), $rows),
				static fn ($lease): bool => is_array($lease) === true
					&& in_array(($lease['status'] ?? ''), ['active', 'modified'], true) === true
			)
		);
	}//end activeLeases()

	/**
	 * The low-value threshold note of the administration's exemption policies; empty when there is none.
	 *
	 * @param string $register         The register slug.
	 * @param string $administrationId Administration scope.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/bookkeeping-lease-exemptions/spec.md#req-le-005-policy-changes-and-overrides-are-auditable
	 */
	public function thresholdNote(string $register, string $administrationId): string {
		$rows = $this->rows(schema: 'LeasePortfolioExemption', register: $register, administrationId: $administrationId);

		return (new LeaseThresholdReconciliation())->noteFrom(rows: $rows);
	}//end thresholdNote()

	/**
	 * The administration's rows of a schema; a failed read gives none.
	 *
	 * ObjectService::findAll() hands back ObjectEntity rows, which payload() turns into arrays.
	 *
	 * @param string $schema           The schema.
	 * @param string $register         The register slug.
	 * @param string $administrationId Administration scope.
	 *
	 * @return array<mixed>
	 */
	private function rows(string $schema, string $register, string $administrationId): array {
		try {
			return $this->objectService
				->setRegister($register)
				->setSchema($schema)
				->findAll(['filters' => ['administrationId' => $administrationId]]);
		} catch (Throwable $e) {
			// Fail soft: an OpenRegister read failure yields an empty result rather than a
			// stack trace to the client (ADR-005). Only the administration id is logged.
			// The leases are what the disclosure is built from, so their failure is a warning;
			// the policies only add a note, so theirs is debug.
			$context = ['administrationId' => $administrationId, 'exception' => $e->getMessage()];
			if ($schema === 'LeaseContract') {
				$this->logger->warning('LeaseDisclosureService: failed to read leases for disclosure', $context);
				return [];
			}

			$this->logger->debug('LeaseDisclosureService: failed to read exemption policies for disclosure', $context);

			return [];
		}
	}//end rows()

	/**
	 * A findAll() row as its payload, or null for anything that is not a row.
	 *
	 * @param mixed $row An array row or an ObjectEntity.
	 *
	 * @return array<string,mixed>|null
	 */
	private static function payload(mixed $row): ?array {
		if (is_object($row) === true && method_exists($row, 'jsonSerialize') === true) {
			return (array) $row->jsonSerialize();
		}

		if (is_array($row) === true) {
			return $row;
		}

		return null;
	}//end payload()
}//end class
