<?php

/**
 * Tests for BankLineBooking: a bank line as a booking of type 3, 4, 5 or 6.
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
 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service\Ledger\Booking;

use DomainException;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Shillinq\Service\Bank\ManualMatchService;
use OCA\Shillinq\Service\Lifecycle\ObjectTransitionRunner;
use OCA\Shillinq\Service\Ledger\Booking\AccountLedgers;
use OCA\Shillinq\Service\Ledger\Booking\BankLineBooking;
use OCA\Shillinq\Service\Ledger\Booking\BankPosting;
use OCA\Shillinq\Service\Ledger\Booking\BookingJournal;
use OCA\Shillinq\Service\Ledger\Booking\BookingType;
use OCA\Shillinq\Service\Ledger\Booking\JournalBalance;
use OCA\Shillinq\Service\Ledger\Booking\VatSplit;
use OCA\Shillinq\Service\RegisterLocation;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * The bank on its own ledger, the counter line on the account, the VAT line generated from its code.
 *
 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
 */
#[CoversClass(BankLineBooking::class)]
#[CoversClass(BankPosting::class)]
#[UsesClass(AccountLedgers::class)]
#[UsesClass(BookingJournal::class)]
#[UsesClass(BookingType::class)]
#[UsesClass(JournalBalance::class)]
#[UsesClass(VatSplit::class)]
#[UsesClass(ManualMatchService::class)]
#[UsesClass(ObjectTransitionRunner::class)]
final class BankLineBookingTest extends TestCase {

	/**
	 * Money spent with 21% VAT: cost and input VAT debited, the bank credited, gross.
	 *
	 * @return void
	 */
	public function testMoneySpentGeneratesTheVatLineFromTheChosenRate(): void {
		$rows = self::booking()->ledgerRows(
			posting: new BankPosting(line: ['amount' => -121.00], bankAccount: '1100'),
			choice: ['accountNumber' => '4500', 'vatRate' => 21, 'vatAccountNumber' => '1520', 'description' => 'Software']
		);

		$this->assertSame(
			[['4500', 'debit', 100.0, 'led-4500'], ['1520', 'debit', 21.0, 'led-1520'], ['1100', 'credit', 121.0, 'led-1100']],
			self::shape(rows: $rows)
		);
		$this->assertSame(['Software'], array_values(array_unique(array_column($rows, 'description'))));
	}

	/**
	 * A bank line booked by hand to 4910 with 21 percent VAT posts its VAT line on 1230.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bookkeeping-chart-of-accounts/spec.md#scenario-a-bank-booking-posts-its-vat-line
	 */
	public function testABankLineBookedToOtherCostsPostsItsVatLineOnTheInputVatAccount(): void {
		$numbers = ['1100', '1230', '4910'];
		$booking = new BankLineBooking(
			ledgers: new AccountLedgers(accounts: array_map(static fn (string $n): array => ['accountNumber' => $n, 'id' => 'led-'.$n], $numbers))
		);

		$rows = $booking->ledgerRows(
			posting: new BankPosting(line: ['amount' => -121.00], bankAccount: '1100'),
			choice: ['accountNumber' => '4910', 'vatRate' => 21, 'vatAccountNumber' => '1230']
		);

		$this->assertSame(
			[['4910', 'debit', 100.0, 'led-4910'], ['1230', 'debit', 21.0, 'led-1230'], ['1100', 'credit', 121.0, 'led-1100']],
			self::shape(rows: $rows)
		);
	}

	/**
	 * Money received on a named output VAT code: the bank debited, revenue and output VAT credited.
	 *
	 * @return void
	 */
	public function testMoneyReceivedUsesANamedVatCode(): void {
		$booking = new BankLineBooking(
			ledgers: self::ledgers(),
			vatCodes: ['low-out' => ['rate' => 9, 'ledgerId' => 'led-1510']]
		);
		$rows    = $booking->ledgerRows(
			posting: new BankPosting(line: ['amount' => 109.00, 'remittanceInfo' => 'Kassa 12'], bankAccount: '1100'),
			choice: ['accountNumber' => '8000', 'vatCode' => 'low-out']
		);

		$this->assertSame(
			[['8000', 'credit', 100.0, 'led-8000'], ['1510', 'credit', 9.0, 'led-1510'], ['1100', 'debit', 109.0, 'led-1100']],
			self::shape(rows: $rows)
		);
		$this->assertSame('Kassa 12', $rows[0]['description']);
	}

	/**
	 * Without VAT the line books as it is: two rows.
	 *
	 * @return void
	 */
	public function testWithoutVatTwoRows(): void {
		$rows = self::booking()->ledgerRows(posting: new BankPosting(line: ['amount' => -12.50], bankAccount: '1100'), choice: ['accountNumber' => '4910']);

		$this->assertSame([['4910', 'debit', 12.5, 'led-4910'], ['1100', 'credit', 12.5, 'led-1100']], self::shape(rows: $rows));
		$this->assertSame('Bank line', $rows[0]['description']);
	}

	/**
	 * A rate without a VAT account is refused, never booked into the cost.
	 *
	 * @return void
	 */
	public function testARateWithoutAVatAccountIsRefused(): void {
		$this->expectException(DomainException::class);
		$this->expectExceptionMessage('Choose the VAT account for the VAT amount.');

		self::booking()->ledgerRows(posting: new BankPosting(line: ['amount' => -121.00], bankAccount: '1100'), choice: ['accountNumber' => '4500', 'vatRate' => 21]);
	}

	/**
	 * A receivable paid (type 3) and a payable paid (type 4) carry no VAT, even with a rate chosen.
	 *
	 * @return void
	 */
	public function testPaymentsOfOpenItemsCarryNoVat(): void {
		$in  = self::booking()->paymentRows(posting: new BankPosting(line: ['amount' => 1210.00, 'reference' => 'F-2026-001'], bankAccount: '1100', controlAccount: '1300'));
		$out = self::booking()->paymentRows(posting: new BankPosting(line: ['amount' => -605.00], bankAccount: '1100', controlAccount: '1600'));

		$this->assertSame([['1300', 'credit', 1210.0, 'led-1300'], ['1100', 'debit', 1210.0, 'led-1100']], self::shape(rows: $in));
		$this->assertSame('F-2026-001', $in[1]['description']);
		$this->assertSame([['1600', 'debit', 605.0, 'led-1600'], ['1100', 'credit', 605.0, 'led-1100']], self::shape(rows: $out));
	}

	/**
	 * A payment of several invoices books one counter row per invoice, each carrying its invoice (D8d).
	 *
	 * @return void
	 */
	public function testAPaymentOfSeveralInvoicesBooksAShareEach(): void {
		$rows = self::booking()->paymentRows(
			posting: new BankPosting(line: ['amount' => 1000.00], bankAccount: '1100', controlAccount: '1300'),
			shares: [['amount' => 600.00, 'carry' => ['arInvoiceId' => 'ar-a']], ['amount' => 400.00, 'carry' => ['arInvoiceId' => 'ar-b']]]
		);

		$this->assertSame(
			[['1300', 'credit', 600.0, 'led-1300'], ['1300', 'credit', 400.0, 'led-1300'], ['1100', 'debit', 1000.0, 'led-1100']],
			self::shape(rows: $rows)
		);
		$this->assertSame(['ar-a', 'ar-b'], [$rows[0]['arInvoiceId'], $rows[1]['arInvoiceId']]);
		$this->assertArrayNotHasKey('arInvoiceId', $rows[2]);
	}

	/**
	 * Shares that do not add up to the bank line are refused, never balanced by the bank row.
	 *
	 * @return void
	 */
	public function testSharesThatDoNotAddUpAreRefused(): void {
		$this->expectException(DomainException::class);
		$this->expectExceptionMessage('The invoice shares add up to 99999 cents, the bank line is 100000 cents.');

		self::booking()->paymentRows(
			posting: new BankPosting(line: ['amount' => -1000.00], bankAccount: '1100', controlAccount: '1600'),
			shares: [['amount' => 600.00], ['amount' => 399.99]]
		);
	}

	/**
	 * An account without a ledger refuses the booking.
	 *
	 * @return void
	 */
	public function testAnAccountWithoutALedgerIsRefused(): void {
		$this->expectException(DomainException::class);

		self::booking()->paymentRows(posting: new BankPosting(line: ['amount' => 10.00], bankAccount: '1100', controlAccount: '9999'));
	}

	/**
	 * Parity: every account ends on the same side and amount as the bank ledger's journal today.
	 *
	 * @param float               $amount The signed line amount.
	 * @param array<string,mixed> $choice The account and VAT choice.
	 *
	 * @return void
	 */
	#[DataProvider('ledgerChoices')]
	public function testParityWithTheBankLedgerJournal(float $amount, array $choice): void {
		$line    = ['id' => 'x', 'amount' => $amount, 'administrationId' => 'adm', 'valueDate' => '2026-09-15', 'remittanceInfo' => 'Omschrijving'];
		$journal = $this->manualMatch()->buildJournalEntry(line: $line, bankAccount: '1100', ledger: $choice);
		$rows    = self::booking()->ledgerRows(posting: new BankPosting(line: $line, bankAccount: '1100'), choice: $choice);

		$this->assertSame(
			array_map(static fn (array $l): array => [$l['accountNumber'], $l['side'], (float) $l['amount'], $l['description']], $journal['lines']),
			array_map(static fn (array $r): array => [$r['accountNumber'], $r['side'], $r['amount'], $r['description']], $rows)
		);
	}

	/**
	 * Lines out and in, with and without VAT, including a rate whose split rounds.
	 *
	 * @return array<string,array{0: float, 1: array<string,mixed>}>
	 */
	public static function ledgerChoices(): array {
		return [
			'costs, no vat'       => [-12.50, ['accountNumber' => '4910']],
			'costs, 21%'          => [-121.00, ['accountNumber' => '4500', 'vatRate' => 21, 'vatAccountNumber' => '1520']],
			'costs, 21% rounding' => [-10.01, ['accountNumber' => '4500', 'vatRate' => 21, 'vatAccountNumber' => '1520', 'description' => 'Koffie']],
			'receipt, 9%'         => [33.33, ['accountNumber' => '8000', 'vatRate' => 9, 'vatAccountNumber' => '1510']],
			'receipt, no vat'     => [250.00, ['accountNumber' => '8000']],
		];
	}

	/**
	 * Rows as account, side, amount and ledger.
	 *
	 * @param list<array<string,mixed>> $rows The rows.
	 *
	 * @return list<array{0: string, 1: string, 2: float, 3: string}>
	 */
	private static function shape(array $rows): array {
		return array_map(static fn (array $r): array => [$r['accountNumber'], $r['side'], $r['amount'], $r['ledgerId']], $rows);
	}

	/**
	 * The booking over synthetic ledgers.
	 *
	 * @return BankLineBooking
	 */
	private static function booking(): BankLineBooking {
		return new BankLineBooking(ledgers: self::ledgers());
	}

	/**
	 * Ledgers `led-<number>` for the accounts these tests book on.
	 *
	 * @return AccountLedgers
	 */
	private static function ledgers(): AccountLedgers {
		$numbers = ['1100', '1300', '1510', '1520', '1600', '4500', '4910', '8000'];

		return new AccountLedgers(accounts: array_map(static fn (string $n): array => ['accountNumber' => $n, 'id' => 'led-'.$n], $numbers));
	}

	/**
	 * The bank ledger's journal builder of today, for parity.
	 *
	 * @return ManualMatchService
	 */
	private function manualMatch(): ManualMatchService {
		return new ManualMatchService(
			objectService: $this->createMock(ObjectServiceInterface::class),
			transitions: new ObjectTransitionRunner(container: $this->createMock(ContainerInterface::class)),
			registerLocation: $this->createMock(RegisterLocation::class),
			logger: $this->createMock(LoggerInterface::class),
		);
	}
}
