<?php

/**
 * Prepaid Drawdown Rules
 *
 * Which approved hours draw down a prepaid pool, read from the register
 * fragment (`x-shillinq-drawdown-sources` on RetainerDrawdown), so the match
 * order is configuration and not code. Each source names the app whose
 * schema it reads, the field values that make an entry count (approved), the
 * hours and date fields, and the match rules in order.
 *
 * @category Service
 * @package  OCA\Shillinq\Service\Retainer
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/prepaid-hour-bundles/specs/retainer-billing-management/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service\Retainer;

/**
 * The drawdown sources of one schema, as the register fragment declares them.
 *
 * @spec openspec/changes/prepaid-hour-bundles/specs/retainer-billing-management/spec.md
 */
final class PrepaidDrawdownRules {
	/**
	 * Construct the rules of one source schema.
	 *
	 * @param string                           $schema     The source schema (TimeEntry).
	 * @param string                           $app        The app whose register holds it.
	 * @param array<string, string>            $when       Field values an entry must carry to draw down.
	 * @param string                           $hoursField The field holding the hours.
	 * @param string                           $dateField  The field holding the day.
	 * @param array<int, array<string, mixed>> $match      The match rules, in order.
	 */
	public function __construct(
		public readonly string $schema,
		public readonly string $app,
		public readonly array $when,
		public readonly string $hoursField,
		public readonly string $dateField,
		public readonly array $match,
	) {
	}//end __construct()

	/**
	 * Whether an entry carries every value that makes it draw down.
	 *
	 * @param array<string, mixed> $entry The source entry.
	 *
	 * @return bool True when it counts.
	 *
	 * @spec openspec/changes/prepaid-hour-bundles/specs/retainer-billing-management/spec.md
	 */
	public function counts(array $entry): bool {
		foreach ($this->when as $field => $value) {
			if ((string) ($entry[$field] ?? '') !== $value) {
				return false;
			}
		}

		return (float) ($entry[$this->hoursField] ?? 0) > 0;
	}//end counts()
}//end class
