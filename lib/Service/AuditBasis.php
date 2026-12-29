<?php

/**
 * What an audit opinion is measured against.
 *
 * @category Service
 * @package  OCA\Shillinq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://github.com/ConductionNL/shillinq
 *
 * @spec openspec/specs/bookkeeping-bado-controleprotocol/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service;

/**
 * The audit base in EUR that the tolerances are percentages of, and whether the auditor could test the whole population.
 *
 * @spec openspec/specs/bookkeeping-bado-controleprotocol/spec.md
 */
final class AuditBasis {
	/**
	 * Constructor.
	 *
	 * @param float|int|string $baseAmount The audit base in EUR.
	 * @param bool  $scopeLimitation True when the auditor could not test the whole population.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) scope limitation is a first-class BADO decision-tree input, not a behaviour toggle.
	 */
	public function __construct(
		public readonly float|int|string $baseAmount = 0,
		public readonly bool $scopeLimitation = false,
	) {
	}//end __construct()
}//end class
