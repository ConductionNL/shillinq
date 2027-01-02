<?php

/**
 * HeldPeriodDecision
 *
 * What an operator decides about one held period: which period, and whether to issue it.
 *
 * @category  Service
 * @package   OCA\Shillinq\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/shillinq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/bounded-catch-up-holds-older-periods/proposal.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service;

/**
 * The period key and the outcome of one held-period decision.
 *
 * @spec openspec/specs/recurring-invoicing/spec.md#requirement-req-rin-004
 */
final class HeldPeriodDecision {
	/**
	 * Constructor.
	 *
	 * @param string $billingPeriod The held period key (Y-m).
	 * @param bool   $issue         True to create the period's invoice, false to skip the period.
	 */
	public function __construct(
		public readonly string $billingPeriod,
		public readonly bool $issue,
	) {
	}//end __construct()
}//end class
