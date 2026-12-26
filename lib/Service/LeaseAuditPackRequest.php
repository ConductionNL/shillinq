<?php

/**
 * Lease Audit Pack Request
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
 * Which lease an operator exports the audit pack of, and for which administration.
 *
 * @spec openspec/changes/lease-audit-pack-export/specs/bookkeeping-lease-disclosures/spec.md
 */
final class LeaseAuditPackRequest {

	/**
	 * Identifier validation pattern (short slugs).
	 *
	 * @var string
	 */
	private const ID_PATTERN = '/^[A-Za-z0-9_.\\-]{1,64}$/';

	/**
	 * Constructor.
	 *
	 * @param string $leaseId          The lease contract id or slug.
	 * @param string $administrationId The administration the lease belongs to.
	 * @param string $operatorId       The operator who exports it.
	 */
	public function __construct(
		public readonly string $leaseId,
		public readonly string $administrationId,
		public readonly string $operatorId,
	) {
	}//end __construct()

	/**
	 * Whether both identifiers are well-formed short slugs.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/lease-audit-pack-export/specs/bookkeeping-lease-disclosures/spec.md
	 */
	public function isWellFormed(): bool {
		return preg_match(self::ID_PATTERN, $this->leaseId) === 1
			&& preg_match(self::ID_PATTERN, $this->administrationId) === 1;
	}//end isWellFormed()
}//end class
