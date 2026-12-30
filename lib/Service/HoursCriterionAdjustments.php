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
	 * @param array<int, array<string, mixed>> $entries Day entries of the year.
	 * @param array{hours: float, date: string} $wbso   S&O hours in the WBSO administration and the date the added entry carries (Y-m-d).
	 *
	 * @return array<int, array<string, mixed>> The entries, with the missing WBSO hours appended.
	 *
	 * @spec openspec/specs/zzp-urencriterium-tracker/spec.md#requirement-req-urc-005-wbso-uren-dubbeltelling
	 */
	public function withWbsoHours(array $entries, array $wbso): array {
		$missing = max(0.0, ($wbso['hours'] - $this->trackedWbsoHours(entries: $entries)));
		if ($missing > 0.0) {
			$entries[] = [
				'category' => self::CATEGORY_WBSO,
				'hours'    => $missing,
				'date'     => $wbso['date'],
				'source'   => 'wbso-administration',
			];
		}

		return $entries;
	}//end withWbsoHours()

	/**
	 * The S&O hours time tracking already holds.
	 *
	 * @param array<int, array<string, mixed>> $entries Day entries.
	 *
	 * @return float Hours in the WBSO category.
	 */
	private function trackedWbsoHours(array $entries): float {
		$tracked = 0.0;
		foreach ($entries as $entry) {
			if (is_array($entry) === true && ($entry['category'] ?? '') === self::CATEGORY_WBSO) {
				$tracked += (float)($entry['hours'] ?? 0);
			}
		}

		return $tracked;
	}//end trackedWbsoHours()

	/**
	 * The fiction hours for pregnancy leave: up to 16 weeks of the average
	 * weekly hours of the year before, only with a ZEZ benefit.
	 *
	 * @param array{start: string, end: string, hasBenefit: bool} $leave Leave dates (Y-m-d) and whether a ZEZ benefit was granted.
	 * @param float $priorYearHours Counted hours of the year before.
	 *
	 * @return array<string, mixed>|null A day entry, or null when nothing is added.
	 *
	 * @spec openspec/specs/zzp-urencriterium-tracker/spec.md#requirement-req-urc-008-zwangerschap-fictie-16-weken
	 */
	public function zezFictionEntry(array $leave, float $priorYearHours): ?array {
		$hours = $this->zezHours(leave: $leave, priorYearHours: $priorYearHours);
		if ($hours <= 0.0) {
			return null;
		}

		return [
			'category' => self::CATEGORY_ZEZ,
			'hours'    => round($hours, 2),
			'date'     => $leave['start'],
			'source'   => 'zez-fiction',
		];
	}//end zezFictionEntry()

	/**
	 * Hours of fiction: counted weeks times the prior year's average week; zero without a benefit or a readable range.
	 *
	 * @param array{start: string, end: string, hasBenefit: bool} $leave          Leave dates and benefit flag.
	 * @param float                                               $priorYearHours Counted hours of the year before.
	 *
	 * @return float The hours.
	 */
	private function zezHours(array $leave, float $priorYearHours): float {
		$weeks = $this->leaveWeeks(start: $leave['start'], end: $leave['end']);
		if ($leave['hasBenefit'] === false || $weeks === null) {
			return 0.0;
		}

		return ($weeks * ($priorYearHours / self::WEEKS_PER_YEAR));
	}//end zezHours()

	/**
	 * Weeks of leave that count, capped at 16; null for an unreadable or reversed range.
	 *
	 * @param string $start First day (Y-m-d).
	 * @param string $end   Last day (Y-m-d).
	 *
	 * @return float|null Counted weeks.
	 */
	private function leaveWeeks(string $start, string $end): ?float {
		$from = strtotime($start);
		$to   = strtotime($end);
		if ($from === false || $to === false || $to < $from) {
			return null;
		}

		return min(self::ZEZ_MAX_WEEKS, (((int)round(($to - $from) / 86400) + 1) / 7));
	}//end leaveWeeks()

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
		$perBusiness = array_map(
			static fn (float $hours): bool => ($hours >= $threshold),
			$hoursPerBusiness
		);
		$allowed = in_array(true, $perBusiness, true);

		return [
			'perBusiness'      => $perBusiness,
			'deductionAllowed' => $allowed,
			'warning'          => $this->warningFor(allowed: $allowed),
		];
	}//end checkBusinesses()

	/**
	 * The warning code when no business passes.
	 *
	 * @param bool $allowed Whether the deduction is allowed.
	 *
	 * @return string|null The code, or null.
	 */
	private function warningFor(bool $allowed): ?string {
		if ($allowed === true) {
			return null;
		}

		return self::WARNING_NO_BUSINESS_MEETS_THRESHOLD;
	}//end warningFor()
}//end class
