<?php

/**
 * Entry Change
 *
 * One drawdown source entry as it is now (or deleted), together with the
 * configured rules that say whether and how it draws down a prepaid pool
 * (REQ-RETN-015).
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
 * A source entry and its rules.
 *
 * @spec openspec/changes/prepaid-hour-bundles/specs/retainer-billing-management/spec.md
 */
final class EntryChange {
	/**
	 * Construct the change.
	 *
	 * @param PrepaidDrawdownRules      $rules   The source's rules.
	 * @param string                    $entryId The entry's id.
	 * @param array<string, mixed>|null $entry   The entry now; null when deleted.
	 */
	public function __construct(
		public readonly PrepaidDrawdownRules $rules,
		public readonly string $entryId,
		public readonly ?array $entry,
	) {
	}//end __construct()

	/**
	 * Whether the entry exists and draws down.
	 *
	 * @return bool True when it counts.
	 *
	 * @spec openspec/changes/prepaid-hour-bundles/specs/retainer-billing-management/spec.md
	 */
	public function counts(): bool {
		return $this->entry !== null && $this->rules->counts(entry: $this->entry);
	}//end counts()

	/**
	 * A field of the entry as a trimmed string, '' when absent or deleted.
	 *
	 * @param string $field The field.
	 *
	 * @return string The value.
	 *
	 * @spec openspec/changes/prepaid-hour-bundles/specs/retainer-billing-management/spec.md
	 */
	public function field(string $field): string {
		return trim((string) ($this->entry[$field] ?? ''));
	}//end field()

	/**
	 * The hours the entry draws.
	 *
	 * @return float The hours.
	 *
	 * @spec openspec/changes/prepaid-hour-bundles/specs/retainer-billing-management/spec.md
	 */
	public function hours(): float {
		return (float) ($this->entry[$this->rules->hoursField] ?? 0);
	}//end hours()

	/**
	 * Why a drawdown of this entry is reversed.
	 *
	 * @return string The reason.
	 *
	 * @spec openspec/changes/prepaid-hour-bundles/specs/retainer-billing-management/spec.md
	 */
	public function reversalReason(): string {
		if ($this->entry === null) {
			return 'time entry deleted';
		}

		return 'time entry no longer approved';
	}//end reversalReason()
}//end class
