<?php

/**
 * Hours Criterion Adjustments
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Pure calculations that add what the day entries alone do not carry to the
 * hours criterion tally: WBSO hours from the WBSO administration, the ZEZ
 * pregnancy-leave fiction hours, and the per-business check against the
 * threshold. The caller persists the results.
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
 * @spec openspec/changes/hours-criterion-adjustments/tasks.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service;

/**
 * Hours that count toward the criterion without being typed in as day entries.
 *
 * @spec openspec/changes/hours-criterion-adjustments/tasks.md
 */
final class HoursCriterionAdjustments {

	public const CATEGORY_WBSO = 'R_AND_D_WBSO';

	public const CATEGORY_ZEZ = 'FICTION_ZEZ';

	public const ZEZ_MAX_WEEKS = 16.0;

	public const WEEKS_PER_YEAR = 52.0;

	public const WARNING_NO_BUSINESS_MEETS_THRESHOLD = 'NO_BUSINESS_MEETS_THRESHOLD';

	/**
	 * Add the WBSO administration hours as one day entry, minus the S&O hours
	 * time tracking already holds, so no hour counts twice.
	 *
	 * @param array<int, array<string, mixed>> $entries    Day entries of the year.
	 * @param float                            $wbsoHours  S&O hours in the WBSO administration.
	 * @param string                           $date       Date the added entry carries (Y-m-d).
	 *
	 * @return array<int, array<string, mixed>> The entries, with the missing WBSO hours appended.
	 *
	 * @spec openspec/specs/zzp-urencriterium-tracker/spec.md#requirement-req-urc-005-wbso-uren-dubbeltelling
	 */
	public function withWbsoHours(array $entries, float $wbsoHours, string $date): array {
		$tracked = 0.0;
		foreach ($entries as $entry) {
			if (is_array($entry) === true && ($entry['category'] ?? '') === self::CATEGORY_WBSO) {
				$tracked += (float)($entry['hours'] ?? 0);
			}
		}

		$missing = max(0.0, ($wbsoHours - $tracked));
		if ($missing > 0.0) {
			$entries[] = [
				'category' => self::CATEGORY_WBSO,
				'hours'    => $missing,
				'date'     => $date,
				'source'   => 'wbso-administration',
			];
		}

		return $entries;
	}//end withWbsoHours()

	/**
	 * The fiction hours for pregnancy leave: up to 16 weeks of the average
	 * weekly hours of the year before, only with a ZEZ benefit.
	 *
	 * @param string $leaveStart       First day of the leave (Y-m-d).
	 * @param string $leaveEnd         Last day of the leave (Y-m-d).
	 * @param bool   $hasZezBenefit    Whether a ZEZ benefit was granted.
	 * @param float  $priorYearHours   Counted hours of the year before.
	 *
	 * @return array<string, mixed>|null A day entry, or null when nothing is added.
	 *
	 * @spec openspec/specs/zzp-urencriterium-tracker/spec.md#requirement-req-urc-008-zwangerschap-fictie-16-weken
	 */
	public function zezFictionEntry(string $leaveStart, string $leaveEnd, bool $hasZezBenefit, float $priorYearHours): ?array {
		$start = strtotime($leaveStart);
		$end   = strtotime($leaveEnd);
		if ($hasZezBenefit === false || $start === false || $end === false || $end < $start) {
			return null;
		}

		$leaveDays = ((int)round(($end - $start) / 86400) + 1);
		$weeks     = min(self::ZEZ_MAX_WEEKS, ($leaveDays / 7));
		$hours     = ($weeks * ($priorYearHours / self::WEEKS_PER_YEAR));
		if ($hours <= 0.0) {
			return null;
		}

		return [
			'category' => self::CATEGORY_ZEZ,
			'hours'    => round($hours, 2),
			'date'     => $leaveStart,
			'source'   => 'zez-fiction',
		];
	}//end zezFictionEntry()

	/**
	 * Check each business on its own against the threshold. The deduction is
	 * allowed when at least one business passes.
	 *
	 * @param array<string, float> $hoursPerBusiness Counted hours keyed by business.
	 * @param float                $threshold        Hours a business needs (1225).
	 *
	 * @return array{perBusiness: array<string, bool>, deductionAllowed: bool, warning: string|null}
	 *
	 * @spec openspec/specs/zzp-urencriterium-tracker/spec.md#requirement-req-urc-014-multi-onderneming-consolidatie
	 */
	public function checkBusinesses(array $hoursPerBusiness, float $threshold): array {
		$perBusiness = [];
		foreach ($hoursPerBusiness as $business => $hours) {
			$perBusiness[(string)$business] = ($hours >= $threshold);
		}

		$allowed = in_array(true, $perBusiness, true);
		$warning = null;
		if ($allowed === false) {
			$warning = self::WARNING_NO_BUSINESS_MEETS_THRESHOLD;
		}

		return [
			'perBusiness'      => $perBusiness,
			'deductionAllowed' => $allowed,
			'warning'          => $warning,
		];
	}//end checkBusinesses()
}//end class
