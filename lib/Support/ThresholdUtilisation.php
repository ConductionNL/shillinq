<?php

/**
 * ThresholdUtilisation — how much of a limit a running total has used.
 *
 * The arithmetic every threshold watch shares: the used fraction of a limit, a linear
 * end-of-year projection from the year-to-date average, the status that projection
 * implies and the alert band a change in use newly crosses. It knows no regime and
 * no rate: the caller passes the limit, in cents.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Support
 * @package  OCA\Shillinq\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Shillinq\Support;

/**
 * Pure threshold arithmetic over integer cents.
 *
 * @spec openspec/specs/bookkeeping-kor-kleine-ondernemersregeling/spec.md
 */
final class ThresholdUtilisation {

	/**
	 * The alert bands, highest first: the fraction at which each fires.
	 *
	 * @var list<array{threshold:float,trigger:string,severity:string}>
	 */
	private const BANDS = [
		['threshold' => 1.0, 'trigger' => 'THRESHOLD_100_PCT', 'severity' => 'OVERRUN'],
		['threshold' => 0.9, 'trigger' => 'THRESHOLD_90_PCT', 'severity' => 'CRITICAL'],
		['threshold' => 0.8, 'trigger' => 'THRESHOLD_80_PCT', 'severity' => 'EARLY'],
	];

	/**
	 * The used fraction of a limit.
	 *
	 * @param int $totalCents Running total in cents.
	 * @param int $limitCents The limit in cents.
	 *
	 * @return float The fraction (0..1+); zero when the limit is zero or less.
	 *
	 * @spec openspec/specs/bookkeeping-kor-kleine-ondernemersregeling/spec.md
	 */
	public static function fraction(int $totalCents, int $limitCents): float {
		if ($limitCents <= 0) {
			return 0.0;
		}

		return ($totalCents / $limitCents);
	}//end fraction()

	/**
	 * Project end-of-year revenue from the year-to-date monthly average.
	 *
	 * The projection is the total so far plus the average of the elapsed months for each
	 * month still to come.
	 *
	 * @param int $totalCents   Running total in cents.
	 * @param int $currentMonth Current calendar month (1..12); values outside are clamped.
	 *
	 * @return int The projected year-end total in cents.
	 *
	 * @spec openspec/specs/bookkeeping-kor-kleine-ondernemersregeling/spec.md
	 */
	public static function projectYearEnd(int $totalCents, int $currentMonth): int {
		$month = max(1, min(12, $currentMonth));
		$average = intdiv($totalCents, $month);
		return ($totalCents + ($average * (12 - $month)));
	}//end projectYearEnd()

	/**
	 * The status a projected total implies against the limit.
	 *
	 * @param int $projectedCents The projected total in cents.
	 * @param int $limitCents     The limit in cents.
	 *
	 * @return string OVERRUN_EXPECTED at or above the limit, WARNING from 80 percent, else UNDER_THRESHOLD.
	 *
	 * @spec openspec/specs/bookkeeping-kor-kleine-ondernemersregeling/spec.md
	 */
	public static function projectedStatus(int $projectedCents, int $limitCents): string {
		$used = self::fraction(totalCents: $projectedCents, limitCents: $limitCents);
		if ($used >= 1.0) {
			return 'OVERRUN_EXPECTED';
		}

		if ($used >= 0.8) {
			return 'WARNING';
		}

		return 'UNDER_THRESHOLD';
	}//end projectedStatus()

	/**
	 * The highest alert band a change in use newly reaches, so each band fires once.
	 *
	 * @param float $previousUsed Used fraction before the change.
	 * @param float $newUsed      Used fraction after the change.
	 *
	 * @return array{trigger:string,severity:string}|null The crossed band, or null when none is newly crossed.
	 *
	 * @spec openspec/specs/bookkeeping-kor-kleine-ondernemersregeling/spec.md
	 */
	public static function crossedBand(float $previousUsed, float $newUsed): ?array {
		foreach (self::BANDS as $band) {
			if ($newUsed >= $band['threshold'] && $previousUsed < $band['threshold']) {
				return ['trigger' => $band['trigger'], 'severity' => $band['severity']];
			}
		}

		return null;
	}//end crossedBand()
}//end class
