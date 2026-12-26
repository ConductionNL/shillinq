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
	 * The type 7 booking of the entry's lines, each on its ledger and side; the journal refuses it unbalanced.
	 *
	 * @param AccountLedgers            $ledgers The ledger identity of each account number.
	 * @param list<array<string,mixed>> $lines   The mapped lines.
	 *
	 * @return array<string,mixed>
	 *
	 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
	 */
	public function booking(AccountLedgers $ledgers, array $lines): array {
		return [
			'type'    => BookingType::Memorial->value,
			'inExVat' => 'ex',
			'lines'   => array_map(static fn (array $line): array => self::line(ledgers: $ledgers, line: $line), $lines),
		];
	}//end booking()

	/**
	 * One line on its ledger and side, its other fields carried.
	 *
	 * @param AccountLedgers      $ledgers The ledger identity of each account number.
	 * @param array<string,mixed> $line    A mapped line.
	 *
	 * @return array<string,mixed>
	 */
	private static function line(AccountLedgers $ledgers, array $line): array {
		return [
			'ledgerId' => $ledgers->ledgerIdOf(accountNumber: (string) $line['accountNumber']),
			'side'     => (string) $line['side'],
			'amount'   => (int) $line['cents'],
			'carry'    => (new BookedPosting())->carry(line: $line),
		];
	}//end line()
}//end class
