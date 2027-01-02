<?php

/**
 * Billable Hours
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The monthly billable and non-billable hours of the financial dashboard.
 * The hour entries come from humaniq, not from shillinq's register, so this
 * arithmetic stays in shillinq when the dashboard's register figures move to
 * the report engine (ConductionNL/shillinq#4303).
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
 * @spec openspec/specs/financial-dashboard-graphs/spec.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service;

/**
 * Billable against non-billable hours per month.
 *
 * @spec openspec/specs/financial-dashboard-graphs/spec.md
 */
final class BillableHours {
	/**
	 * Monthly billable vs non-billable hours, and the billable share.
	 * Billable = the entry's own `billable` flag when it carries one (humaniq
	 * `TimeEntry`), else `recognisedRate` greater than zero (UrenRegistratie).
	 *
	 * @param array<int,array<string,mixed>> $entries Hour entries.
	 * @param array<int,string>              $months  Month keys to bucket into.
	 *
	 * @return array{billable: array<int,float>, nonBillable: array<int,float>, pct: array<int,float|null>}
	 *
	 * @spec openspec/specs/financial-dashboard-graphs/spec.md
	 * @spec openspec/changes/hours-to-humaniq/tasks.md#4-repoint-each-consumer-statutory-ones-last
	 */
	public function series(array $entries, array $months): array {
		$hours  = self::hoursByMonth(entries: $entries);
		$series = ['billable' => [], 'nonBillable' => [], 'pct' => []];
		foreach ($months as $key) {
			$total = ($hours['total'][$key] ?? 0.0);
			$bill  = ($hours['billable'][$key] ?? 0.0);
			$series['billable'][]    = self::round2(value: $bill);
			$series['nonBillable'][] = self::round2(value: $total - $bill);
			$series['pct'][]         = self::percentOf(part: $bill, whole: $total);
		}

		return $series;
	}//end series()

	/**
	 * Total and billable hours per month; an entry without a readable date is skipped.
	 *
	 * @param array<int,array<string,mixed>> $entries Hour entries.
	 *
	 * @return array{total: array<string,float>, billable: array<string,float>}
	 */
	private static function hoursByMonth(array $entries): array {
		$byMonth = ['total' => [], 'billable' => []];
		foreach ($entries as $entry) {
			$key = self::monthKey(value: ($entry['date'] ?? null));
			if ($key === null) {
				continue;
			}

			$hours = self::toFloat(value: $entry['hours'] ?? null);
			$byMonth['total'][$key] = (($byMonth['total'][$key] ?? 0.0) + $hours);
			if (self::isBillable(entry: $entry) === true) {
				$byMonth['billable'][$key] = (($byMonth['billable'][$key] ?? 0.0) + $hours);
			}
		}

		return $byMonth;
	}//end hoursByMonth()

	/**
	 * Whether an hour entry is billable: its own `billable` flag when it has
	 * one, else a `recognisedRate` above zero.
	 *
	 * @param array<string,mixed> $entry The hour entry.
	 *
	 * @return bool
	 */
	private static function isBillable(array $entry): bool {
		if (array_key_exists('billable', $entry) === true) {
			return ($entry['billable'] === true);
		}

		return (self::toFloat(value: $entry['recognisedRate'] ?? null) > 0);
	}//end isBillable()

	/**
	 * The `YYYY-MM` key of a date string, or null when it does not start with one.
	 *
	 * @param mixed $value The date.
	 *
	 * @return string|null
	 */
	private static function monthKey(mixed $value): ?string {
		if (is_string($value) === false || preg_match('/^(\d{4})-(\d{2})/', $value, $matches) !== 1) {
			return null;
		}

		return $matches[1] . '-' . $matches[2];
	}//end monthKey()

	/**
	 * A part as a percentage of a whole, rounded to two decimals; null without a whole.
	 *
	 * @param float $part  The part.
	 * @param float $whole The whole.
	 *
	 * @return float|null
	 */
	private static function percentOf(float $part, float $whole): ?float {
		if ($whole > 0) {
			return self::round2(value: ($part / $whole) * 100);
		}

		return null;
	}//end percentOf()

	/**
	 * A number, or 0.0 for anything not numeric.
	 *
	 * @param mixed $value The value.
	 *
	 * @return float
	 */
	private static function toFloat(mixed $value): float {
		if (is_numeric($value) === true) {
			return (float)$value;
		}

		return 0.0;
	}//end toFloat()

	/**
	 * Round to two decimals.
	 *
	 * @param float $value The value.
	 *
	 * @return float
	 */
	private static function round2(float $value): float {
		return (round($value * 100) / 100);
	}//end round2()
}//end class
