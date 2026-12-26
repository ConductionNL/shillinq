<?php

/**
 * Shillinq MappedPostingLines
 *
 * Turns the lines a mapper resolved (account number, side, cents) into booking lines on ledgers, and a
 * balanced booking back into posting rows (design D8, task 8).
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

use DomainException;

/**
 * The shared half of every booking built from mapped lines: the ledger of a line, the fields it
 * carries, and the posting rows of the balanced journal. No VAT code is applied here; a mapped
 * line names its own VAT.
 *
 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
 */
final class MappedPostingLines {

	/**
	 * Hold the administration's ledgers.
	 *
	 * @param AccountLedgers $ledgers The ledger identity of each account number.
	 *
	 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
	 */
	public function __construct(
		private readonly AccountLedgers $ledgers,
	) {
	}//end __construct()

	/**
	 * The posting of a booking: the given header, rows from the balanced journal in cents.
	 *
	 * @param array<string,mixed> $header  The posting header.
	 * @param array<string,mixed> $booking The booking.
	 *
	 * @return array{header:array<string,mixed>,lines:list<array<string,mixed>>}
	 *
	 * @throws UnbalancedJournalException When the booking's debits and credits differ.
	 *
	 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
	 */
	public function posted(array $header, array $booking): array {
		$rows = [];
		foreach ((new BookingJournal(vatCodes: []))->lines(booking: $booking) as $line) {
			$line['cents'] = (int) $line['amount'];
			unset($line['amount']);
			$rows[] = $line;
		}

		return ['header' => $header, 'lines' => $rows];
	}//end posted()

	/**
	 * A mapped line as a booking line on its ledger; with `$keepSide` it keeps the side it was entered on.
	 *
	 * @param array<string,mixed> $line     A mapped line.
	 * @param bool                $keepSide Whether the line names its own side (a memorial) or the type decides it.
	 *
	 * @return array<string,mixed>
	 *
	 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
	 */
	public function bookingLine(array $line, bool $keepSide): array {
		$booked = ['ledgerId' => $this->ledgerOf(line: $line), 'amount' => (int) $line['cents'], 'carry' => $this->carry(line: $line)];
		if ($keepSide === true) {
			$booked['side'] = (string) $line['side'];
		}

		return $booked;
	}//end bookingLine()

	/**
	 * The ledger identity of a mapped line: the identity it names, else the one its account number belongs to.
	 *
	 * @param array<string,mixed> $line A mapped line.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
	 */
	public function ledgerOf(array $line): string {
		$identity = trim((string) ($line['ledgerId'] ?? ''));
		if ($identity !== '') {
			// A named ledger must carry the line's number, so a stale or mistyped identity is refused, not posted elsewhere.
			$number = trim((string) $line['accountNumber']);
			if ($this->ledgers->accountNumberOf(ledgerId: $identity) !== $number) {
				throw new DomainException(message: sprintf('Ledger %s does not carry account number %s.', $identity, $number));
			}

			return $identity;
		}

		return $this->ledgers->ledgerIdOf(accountNumber: (string) $line['accountNumber']);
	}//end ledgerOf()

	/**
	 * A mapped line's fields other than its side and amount, which the journal decides.
	 *
	 * @param array<string,mixed> $line A mapped line.
	 *
	 * @return array<string,mixed>
	 *
	 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
	 */
	public function carry(array $line): array {
		unset($line['side'], $line['cents']);

		return $line;
	}//end carry()
}//end class
