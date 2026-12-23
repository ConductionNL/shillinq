<?php

/**
 * Shillinq JournalBalance
 *
 * The ledger principle: an entry's debit total equals its credit total, in cents (REQ-LBT-003, design D3).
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
 * @spec openspec/changes/ledger-booking-types/tasks.md#task-2
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service\Ledger\Booking;

/**
 * Sums journal lines and refuses an entry that does not balance.
 *
 * @spec openspec/specs/bookkeeping-journal-entries/spec.md
 */
final class JournalBalance {

	public const DEBIT  = 'debit';
	public const CREDIT = 'credit';

	/**
	 * The other side.
	 *
	 * @param string $side Debit or credit.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/bookkeeping-journal-entries/spec.md
	 */
	public static function opposite(string $side): string {
		if ($side === self::DEBIT) {
			return self::CREDIT;
		}

		return self::DEBIT;
	}//end opposite()

	/**
	 * Debit minus credit, in cents.
	 *
	 * @param array<int,array{side:string,amount:int}> $lines Journal lines.
	 *
	 * @return int
	 *
	 * @spec openspec/specs/bookkeeping-journal-entries/spec.md
	 */
	public static function net(array $lines): int {
		$net = 0;
		foreach ($lines as $line) {
			$net += self::signed(line: $line);
		}

		return $net;
	}//end net()

	/**
	 * Refuse an entry whose debit and credit totals differ.
	 *
	 * @param array<int,array{side:string,amount:int}> $lines Journal lines.
	 *
	 * @return void
	 *
	 * @throws UnbalancedJournalException When the totals differ.
	 *
	 * @spec openspec/specs/bookkeeping-journal-entries/spec.md
	 */
	public static function assertBalanced(array $lines): void {
		$debit = 0;
		foreach ($lines as $line) {
			$debit += max(0, self::signed(line: $line));
		}

		$credit = $debit - self::net(lines: $lines);
		if ($debit !== $credit) {
			throw new UnbalancedJournalException(debit: $debit, credit: $credit);
		}
	}//end assertBalanced()

	/**
	 * A line's amount, positive for debit and negative for credit.
	 *
	 * @param array{side:string,amount:int} $line A journal line.
	 *
	 * @return int
	 */
	private static function signed(array $line): int {
		if ($line['side'] === self::DEBIT) {
			return $line['amount'];
		}

		return -$line['amount'];
	}//end signed()
}//end class
