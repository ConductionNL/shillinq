<?php

/**
 * Revenue Cutoff
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\Shillinq\Service\Revenue
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/revenue-cutoff-posting/specs/bookkeeping-ifrs15-revenue/spec.md#requirement-the-soft-close-posts-the-periods-recognised-revenue-once
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service\Revenue;

/**
 * The revenue one period of one administration recognises, as the soft close posts it.
 *
 * @spec openspec/changes/revenue-cutoff-posting/specs/bookkeeping-ifrs15-revenue/spec.md#requirement-the-soft-close-posts-the-periods-recognised-revenue-once
 */
final class RevenueCutoff {

	/**
	 * Constructor.
	 *
	 * @param string $administrationId The administration.
	 * @param string $periodId         The yyyy-mm period.
	 * @param string $entryDate        The date the entries carry (Y-m-d): the period's last day.
	 * @param int    $cents            The recognised revenue in cents.
	 */
	public function __construct(
		public readonly string $administrationId,
		public readonly string $periodId,
		public readonly string $entryDate,
		public readonly int $cents,
	) {
	}//end __construct()
}//end class
