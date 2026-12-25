<?php

/**
 * Shillinq PostedBookingLines
 *
 * The lines of posted booking entries, in cents, as the reconciliation reads them (task 7.2b).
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
 * @spec openspec/changes/ledger-booking-types/tasks.md#task-7
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service\Ledger\Booking;

/**
 * Flattens posted journal entries into the lines LedgerYearReconciliation sums.
 *
 * Only a line that names its ledger by identity (`ledgerId`) is read: a line
 * booked on an account alone cannot be matched to a source ledger.
 *
 * @spec openspec/changes/ledger-booking-types/specs/bookkeeping-journal-entries/spec.md
 */
final class PostedBookingLines {

	/**
	 * The entries' lines with their entry date and the amount in cents.
	 *
	 * @param list<array<string,mixed>> $entries Posted journal entries, with `entryDate` and `lines`.
	 *
	 * @return list<array{ledgerId:string,date:string,side:string,amount:int}>
	 *
	 * @spec openspec/changes/ledger-booking-types/specs/bookkeeping-journal-entries/spec.md
	 */
	public static function fromEntries(array $entries): array {
		$lines = [];
		foreach ($entries as $entry) {
			array_push($lines, ...self::linesOf(entry: $entry));
		}

		return $lines;
	}//end fromEntries()

	/**
	 * The years the lines fall in, ascending.
	 *
	 * @param list<array{date:string}> $lines The lines.
	 *
	 * @return list<string>
	 *
	 * @spec openspec/changes/ledger-booking-types/specs/bookkeeping-journal-entries/spec.md
	 */
	public static function years(array $lines): array {
		$years = array_unique(
			array: array_map(callback: static fn (array $line): string => substr(string: $line['date'], offset: 0, length: 4), array: $lines)
		);
		sort($years);

		return $years;
	}//end years()

	/**
	 * The lines of one entry that name a ledger.
	 *
	 * @param array<string,mixed> $entry One journal entry.
	 *
	 * @return list<array{ledgerId:string,date:string,side:string,amount:int}>
	 */
	private static function linesOf(array $entry): array {
		$lines = [];
		foreach ((array) ($entry['lines'] ?? []) as $line) {
			$ledgerId = (string) ($line['ledgerId'] ?? '');
			if ($ledgerId !== '') {
				$cents   = (int) round(num: ((float) ($line['amount'] ?? 0) * 100));
				$date    = (string) ($entry['entryDate'] ?? '');
				$lines[] = ['ledgerId' => $ledgerId, 'date' => $date, 'side' => (string) ($line['side'] ?? ''), 'amount' => $cents];
			}
		}

		return $lines;
	}//end linesOf()
}//end class
