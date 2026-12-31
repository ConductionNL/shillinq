<?php

/**
 * Shillinq StatedVatAllocation
 *
 * Hands each VAT code's document total to the booked lines of that code as their stated VAT (design D8, task 8.3).
 *
 * @category Service
 * @package  OCA\Shillinq\Service\Ledger\Booking
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service\Ledger\Booking;

/**
 * The document's VAT per code, spread over that code's lines in proportion to their amounts.
 *
 * Cumulative rounding makes a code's lines add up to its total to the cent. A
 * negative line (an allowance) gets a negative share, which `BookingJournal`
 * places on the flipped side with the line. A code without a total, or whose
 * lines sum to zero, states nothing and keeps the computed VAT.
 *
 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
 */
final class StatedVatAllocation {

	/**
	 * The booked lines with `vatAmount` set from their code's total.
	 *
	 * @param array<int,array<string,mixed>> $lines  Booked lines: `amount` (cents) and `vatCode`.
	 * @param array<string,int>              $totals The document's VAT per code, in cents.
	 *
	 * @return array<int,array<string,mixed>>
	 *
	 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
	 */
	public static function allocate(array $lines, array $totals): array {
		foreach (self::indexByCode(lines: $lines) as $code => $indexes) {
			$shares = self::shares(amounts: self::amountsAt(lines: $lines, indexes: $indexes), total: ($totals[$code] ?? null));
			foreach ($shares as $position => $share) {
				$lines[$indexes[$position]]['vatAmount'] = $share;
			}
		}

		return $lines;
	}//end allocate()

	/**
	 * Each code's share of a VAT split made per tariff: the tariffs a code applies, added up.
	 *
	 * @param array<string,string>   $codes The VAT code per tariff.
	 * @param array<string,int|float> $split The VAT per tariff, in cents.
	 *
	 * @return array<string,int> The VAT per code, in cents.
	 *
	 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
	 */
	public static function perCode(array $codes, array $split): array {
		$perCode = [];
		foreach ($codes as $tariff => $code) {
			$perCode[$code] = (($perCode[$code] ?? 0) + (int) ($split[$tariff] ?? 0));
		}

		return $perCode;
	}//end perCode()

	/**
	 * The positions of the lines of each VAT code, in booking order.
	 *
	 * @param array<int,array<string,mixed>> $lines The booked lines.
	 *
	 * @return array<string,array<int,int>>
	 */
	private static function indexByCode(array $lines): array {
		$byCode = [];
		foreach ($lines as $index => $line) {
			$code = (string) ($line['vatCode'] ?? '');
			if ($code !== '') {
				$byCode[$code][] = $index;
			}
		}

		return $byCode;
	}//end indexByCode()

	/**
	 * The amounts of the lines at the given positions.
	 *
	 * @param array<int,array<string,mixed>> $lines   The booked lines.
	 * @param array<int,int>                 $indexes The positions.
	 *
	 * @return array<int,int>
	 */
	private static function amountsAt(array $lines, array $indexes): array {
		return array_map(static fn (int $index): int => (int) ($lines[$index]['amount'] ?? 0), $indexes);
	}//end amountsAt()

	/**
	 * A total spread over amounts by cumulative rounding; nothing without a total or a base.
	 *
	 * @param array<int,int> $amounts The line amounts, in cents.
	 * @param int|null       $total   The total to spread, in cents.
	 *
	 * @return array<int,int>
	 */
	private static function shares(array $amounts, ?int $total): array {
		$base = array_sum($amounts);
		if ($total === null || $base === 0) {
			return [];
		}

		$upTo = array_map(static fn (int $sum): int => (int) round(($total * $sum) / $base), self::runningSums(amounts: $amounts));

		return array_map(static fn (int $end, int $start): int => ($end - $start), $upTo, [0, ...array_slice($upTo, 0, -1)]);
	}//end shares()

	/**
	 * The running sum after each amount.
	 *
	 * @param array<int,int> $amounts The line amounts, in cents.
	 *
	 * @return list<int>
	 */
	private static function runningSums(array $amounts): array {
		$sums = [];
		$sum  = 0;
		foreach ($amounts as $amount) {
			$sum   += $amount;
			$sums[] = $sum;
		}

		return $sums;
	}//end runningSums()
}//end class
