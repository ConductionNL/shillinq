<?php

/**
 * Unit tests for StagedBookings.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service\Ledger\Booking
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/ledger-booking-types/tasks.md#task-5
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service\Ledger\Booking;

use OCA\Shillinq\Service\Ledger\Booking\BookingJournal;
use OCA\Shillinq\Service\Ledger\Booking\StagedBookings;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Staged transactions with a booking become balanced entries or findings (REQ-LBT-007).
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
#[CoversClass(StagedBookings::class)]
#[UsesClass(\OCA\Shillinq\Service\Ledger\Booking\BookingJournal::class)]
#[UsesClass(\OCA\Shillinq\Service\Ledger\Booking\BookingType::class)]
#[UsesClass(\OCA\Shillinq\Service\Ledger\Booking\JournalBalance::class)]
#[UsesClass(\OCA\Shillinq\Service\Ledger\Booking\UnbalancedJournalException::class)]
#[UsesClass(\OCA\Shillinq\Service\Ledger\Booking\VatSplit::class)]
final class StagedBookingsTest extends TestCase {

	/**
	 * Every synthetic ledger with its account number.
	 */
	private const ACCOUNTS = ['src:ledger:1300' => '1300', 'src:ledger:8000' => '8000', 'src:ledger:1500' => '1500'];

	/**
	 * The bookings under test, with synthetic ledgers and one output VAT code.
	 *
	 * @param array<string,string> $accounts Account number by ledger identity.
	 *
	 * @return StagedBookings
	 */
	private function bookings(array $accounts = self::ACCOUNTS): StagedBookings {
		return new StagedBookings(new BookingJournal(['high-sales' => ['rate' => 21, 'ledgerId' => 'src:ledger:1500']]), $accounts);
	}

	/**
	 * A staged payload holding the given transactions.
	 *
	 * @param list<array<string,mixed>> $transactions The transactions.
	 *
	 * @return array<string,mixed>
	 */
	private static function staging(array $transactions): array {
		return ['journals' => [['journalId' => 'memo', 'transactions' => $transactions]]];
	}

	/**
	 * An invoice sent of 100.00 excluding 21% VAT.
	 *
	 * @return array<string,mixed>
	 */
	private static function invoiceSent(): array {
		return [
			'transactionId' => '42',
			'date'          => '2026-11-03T00:00:00',
			'description'   => 'Invoice 2026-001',
			'sourceRef'     => 'src:adm:mutation:42',
			'hash'          => 'abc',
			'booking'       => [
				'type'         => 2,
				'mainLedgerId' => 'src:ledger:1300',
				'inExVat'      => 'ex',
				'lines'        => [['ledgerId' => 'src:ledger:8000', 'amount' => 10000, 'vatCode' => 'high-sales']],
			],
		];
	}

	/**
	 * An invoice sent books revenue net, the VAT on its own ledger, and receivables gross.
	 *
	 * @return void
	 */
	public function testAnInvoiceSentBooksTheVatOnItsOwnLine(): void {
		$result = $this->bookings()->entries(self::staging([self::invoiceSent()]));

		$this->assertSame([], $result['findings']);
		$entry = $result['entries'][0];
		$this->assertSame('2026-11-03', $entry['entryDate']);
		$this->assertSame('src:adm:mutation:42', $entry['sourceRef']);
		$this->assertSame(
			[
				['8000', 'credit', 100.0],
				['1500', 'credit', 21.0],
				['1300', 'debit', 121.0],
			],
			array_map(static fn (array $line): array => [$line['accountNumber'], $line['side'], $line['amount']], $entry['lines'])
		);
		$this->assertSame('src:ledger:1500', $entry['lines'][1]['ledgerId']);
	}

	/**
	 * A transaction without a booking block is left alone.
	 *
	 * @return void
	 */
	public function testATransactionWithoutABookingIsLeftAlone(): void {
		$plain = ['transactionId' => '7', 'lines' => [['accountCode' => '8000', 'amount' => 1.0, 'amountType' => 'C']]];

		$this->assertSame(['entries' => [], 'findings' => []], $this->bookings()->entries(self::staging([$plain])));
	}

	/**
	 * A memorial that does not balance is a finding, not an entry.
	 *
	 * @return void
	 */
	public function testAnUnbalancedMemorialIsAFinding(): void {
		$memorial = [
			'transactionId' => '9',
			'sourceRef'     => 'src:adm:mutation:9',
			'booking'       => [
				'type'  => 7,
				'lines' => [
					['ledgerId' => 'src:ledger:8000', 'amount' => 500, 'side' => 'debit'],
					['ledgerId' => 'src:ledger:1300', 'amount' => 400, 'side' => 'credit'],
				],
			],
		];

		$result = $this->bookings()->entries(self::staging([$memorial, self::invoiceSent()]));

		$this->assertCount(1, $result['entries']);
		$this->assertSame('unbalanced-mutation', $result['findings'][0]['code']);
		$this->assertSame('src:adm:mutation:9', $result['findings'][0]['context']['sourceRef']);
	}

	/**
	 * A ledger without an account, or an unknown VAT code, makes the booking not bookable.
	 *
	 * @return void
	 */
	public function testALedgerWithoutAnAccountOrAnUnknownVatCodeIsNotBookable(): void {
		$unknownCode = self::invoiceSent();
		$unknownCode['booking']['lines'][0]['vatCode'] = 'low-sales';

		$noAccount = $this->bookings(['src:ledger:8000' => '8000'])->entries(self::staging([self::invoiceSent()]));
		$noCode    = $this->bookings()->entries(self::staging([$unknownCode]));

		$this->assertSame([], $noAccount['entries']);
		$this->assertSame('booking-not-bookable', $noAccount['findings'][0]['code']);
		$this->assertStringContainsString('src:ledger:1500', $noAccount['findings'][0]['message']);
		$this->assertSame('booking-not-bookable', $noCode['findings'][0]['code']);
		$this->assertStringContainsString('low-sales', $noCode['findings'][0]['message']);
	}
}
