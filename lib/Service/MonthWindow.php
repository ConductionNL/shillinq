<?php

/**
 * Month Window
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The month keys (`YYYY-MM`) a financial figure is bucketed into: a trailing
 * window ending at a date, or every month between two dates. Plain calendar
 * arithmetic with no register data, so the financial dashboard can keep it
 * when its old series calculator is removed (ConductionNL/shillinq#4303).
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

use DateTimeImmutable;

/**
 * Month keys for a trailing window or a date range.
 *
 * @spec openspec/specs/financial-dashboard-graphs/spec.md
 */
final class MonthWindow {
	/**
	 * Maximum number of month keys a from/to range expands to.
	 *
	 * @var int
	 */
	public const MAX_RANGE_MONTHS = 60;

	/**
	 * Trailing `count` month keys ending at `now`, ascending.
	 *
	 * @param int               $count Number of months.
	 * @param DateTimeImmutable $now   Reference date.
	 *
	 * @return array<int,string> Month keys, ascending.
	 *
	 * @spec openspec/specs/financial-dashboard-graphs/spec.md
	 */
	public function lastMonths(int $count, DateTimeImmutable $now): array {
		$months = [];
		$index  = self::monthIndex(date: $now);
		for ($i = ($count - 1); $i >= 0; $i--) {
			$months[] = self::monthKeyFromIndex(index: ($index - $i));
		}

		return $months;
	}//end lastMonths()

	/**
	 * All month keys from the month containing `from` through the month
	 * containing `to`, ascending, at most {@see MAX_RANGE_MONTHS}. Invalid or
	 * missing bounds yield an empty list, so the caller falls back to a
	 * trailing window.
	 *
	 * @param string $from ISO-8601 lower bound.
	 * @param string $to   ISO-8601 upper bound.
	 *
	 * @return array<int,string> Month keys, ascending.
	 *
	 * @spec openspec/specs/financial-dashboard-graphs/spec.md
	 */
	public function monthsInRange(string $from, string $to): array {
		$start = self::parseDay(value: substr($from, 0, 10));
		$end   = self::parseDay(value: substr($to, 0, 10));
		if ($start === null || $end === null) {
			return [];
		}

		return self::monthKeysBetween(start: $start, endKey: $end->format('Y-m'));
	}//end monthsInRange()

	/**
	 * Month keys from a start day's month up to an end key, at most
	 * {@see MAX_RANGE_MONTHS}.
	 *
	 * @param DateTimeImmutable $start  The first day.
	 * @param string            $endKey The last month key.
	 *
	 * @return array<int,string>
	 */
	private static function monthKeysBetween(DateTimeImmutable $start, string $endKey): array {
		$first = self::monthIndex(date: $start);
		$months = [];
		for ($index = $first; $index < ($first + self::MAX_RANGE_MONTHS); $index++) {
			$key = self::monthKeyFromIndex(index: $index);
			if ($key > $endKey) {
				break;
			}

			$months[] = $key;
		}

		return $months;
	}//end monthKeysBetween()

	/**
	 * The zero-based absolute month index of a date (year * 12 + month - 1).
	 *
	 * @param DateTimeImmutable $date The date.
	 *
	 * @return int The index.
	 */
	private static function monthIndex(DateTimeImmutable $date): int {
		return (((int)$date->format('Y')) * 12) + ((int)$date->format('n') - 1);
	}//end monthIndex()

	/**
	 * Month key for a zero-based absolute month index.
	 *
	 * @param int $index Absolute month index.
	 *
	 * @return string `YYYY-MM` key.
	 */
	private static function monthKeyFromIndex(int $index): string {
		return sprintf('%04d-%02d', intdiv($index, 12), (($index % 12) + 1));
	}//end monthKeyFromIndex()

	/**
	 * Strict `Y-m-d` day parser; null for an empty, malformed or impossible date.
	 *
	 * @param string $value Candidate day string.
	 *
	 * @return DateTimeImmutable|null Parsed day or null.
	 */
	private static function parseDay(string $value): ?DateTimeImmutable {
		$date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
		if ($date === false || $date->format('Y-m-d') !== $value) {
			return null;
		}

		return $date;
	}//end parseDay()
}//end class
