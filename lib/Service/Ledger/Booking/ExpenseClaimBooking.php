<?php

/**
 * Shillinq ExpenseClaimBooking
 *
 * An expense claim's posting as a booking of type 1 (invoice received), balanced by BookingJournal (design D8, task 8.4c).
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

use InvalidArgumentException;

/**
 * Each receipt, mileage and per diem line on its own ledger, the expense payable account as the main
 * ledger, and the posting rows of the balanced journal.
 *
 * The lines are the ones the expense claim mapping resolves (accounts, cost centres, the VAT a
 * receipt states). A receipt names no tariff, so no VAT code follows from it and none is guessed
 * (design D8a): its deductible VAT stays a line of its own on the input VAT ledger, as it is today.
 *
 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
 */
final class ExpenseClaimBooking {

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
	 * The claim's posting through the journal: the same header, rows from the balanced type 1 booking.
	 *
	 * @param array{header:array<string,mixed>,lines:list<array<string,mixed>>} $mapped The mapped posting, ending on the payable.
	 *
	 * @return array{header:array<string,mixed>,lines:list<array<string,mixed>>}
	 *
	 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
	 */
	public function posting(array $mapped): array {
		$lines = (new BookingJournal(vatCodes: []))->lines(booking: $this->booking(lines: $mapped['lines']));

		return ['header' => $mapped['header'], 'lines' => array_map(self::row(...), $lines)];
	}//end posting()

	/**
	 * The type 1 booking of the claim's lines: the last line is the payable it owes the claimant.
	 *
	 * @param list<array<string,mixed>> $lines The mapped lines.
	 *
	 * @return array<string,mixed>
	 *
	 * @throws InvalidArgumentException When the last line is not the payable credit.
	 *
	 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
	 */
	public function booking(array $lines): array {
		$payable = array_pop($lines);
		if (is_array($payable) === false || ($payable['side'] ?? '') !== 'credit') {
			throw new InvalidArgumentException(message: 'An expense claim posting ends on the payable it owes, a credit line.');
		}

		return [
			'type'         => BookingType::InvoiceReceived->value,
			'mainLedgerId' => $this->ledgers->ledgerIdOf(accountNumber: (string) $payable['accountNumber']),
			'mainCarry'    => self::carry(line: $payable),
			'inExVat'      => 'ex',
			'lines'        => array_map(fn (array $line): array => $this->line(line: $line), $lines),
		];
	}//end booking()

	/**
	 * One debit line on its ledger, its account, description and cost centre carried.
	 *
	 * @param array<string,mixed> $line A mapped debit line.
	 *
	 * @return array<string,mixed>
	 */
	private function line(array $line): array {
		$ledgerId = $this->ledgers->ledgerIdOf(accountNumber: (string) $line['accountNumber']);

		return ['ledgerId' => $ledgerId, 'amount' => (int) $line['cents'], 'carry' => self::carry(line: $line)];
	}//end line()

	/**
	 * A mapped line's fields other than its side and amount, which the journal decides.
	 *
	 * @param array<string,mixed> $line A mapped line.
	 *
	 * @return array<string,mixed>
	 */
	private static function carry(array $line): array {
		unset($line['side'], $line['cents']);

		return $line;
	}//end carry()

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
