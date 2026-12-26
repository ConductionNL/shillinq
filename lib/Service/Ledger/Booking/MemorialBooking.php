<?php

/**
 * Shillinq MemorialBooking
 *
 * A journal entry's posting as a booking of type 7 (memorial), balanced by BookingJournal (design D8, task 8.6).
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
 * Each line of a journal entry on its own ledger and its own side, with no main ledger and no VAT
 * generated: a memorial books its lines one to one, and the journal only refuses it when it does not
 * balance.
 *
 * The lines are the ones the journal entry mapping produces (accounts, sides, cents, dimensions and
 * the deductible-share split already applied), so their amounts are posted as they are.
 *
 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
 */
final class MemorialBooking {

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
	 * The entry's posting through the journal: the same header, rows from the balanced type 7 booking.
	 *
	 * @param array{header:array<string,mixed>,lines:list<array<string,mixed>>} $mapped The mapped posting.
	 *
	 * @return array{header:array<string,mixed>,lines:list<array<string,mixed>>}
	 *
	 * @throws UnbalancedJournalException When the lines do not balance.
	 *
	 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
	 */
	public function posting(array $mapped): array {
		$lines = (new BookingJournal(vatCodes: []))->lines(booking: $this->booking(lines: $mapped['lines']));

		return ['header' => $mapped['header'], 'lines' => array_map(self::row(...), $lines)];
	}//end posting()

	/**
	 * The type 7 booking of the entry's lines, each on its ledger and side.
	 *
	 * @param list<array<string,mixed>> $lines The mapped lines.
	 *
	 * @return array<string,mixed>
	 *
	 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
	 */
	public function booking(array $lines): array {
		return [
			'type'    => BookingType::Memorial->value,
			'inExVat' => 'ex',
			'lines'   => array_map(fn (array $line): array => $this->line(line: $line), $lines),
		];
	}//end booking()

	/**
	 * One line on its ledger and side, its other fields carried.
	 *
	 * @param array<string,mixed> $line A mapped line.
	 *
	 * @return array<string,mixed>
	 */
	private function line(array $line): array {
		$ledgerId = $this->ledgers->ledgerIdOf(accountNumber: (string) $line['accountNumber']);
		$carry    = $line;
		unset($carry['side'], $carry['cents']);

		return ['ledgerId' => $ledgerId, 'side' => (string) $line['side'], 'amount' => (int) $line['cents'], 'carry' => $carry];
	}//end line()

	/**
	 * A journal line as a posting row in cents.
	 *
	 * @param array<string,mixed> $line A journal line.
	 *
	 * @return array<string,mixed>
	 */
	private static function row(array $line): array {
		$line['cents'] = (int) $line['amount'];
		unset($line['amount']);

		return $line;
	}//end row()
}//end class
