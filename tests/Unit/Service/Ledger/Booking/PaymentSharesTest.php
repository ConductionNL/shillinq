<?php

/**
 * Tests for PaymentShares: a bank line's share per matched invoice.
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
use OCA\Shillinq\Service\Ledger\Booking\AccountLedgers;
use OCA\Shillinq\Service\Ledger\Booking\BankLineBooking;
use OCA\Shillinq\Service\Ledger\Booking\BankPosting;
use OCA\Shillinq\Service\Ledger\Booking\BookingJournal;
use OCA\Shillinq\Service\Ledger\Booking\BookingType;
use OCA\Shillinq\Service\Ledger\Booking\JournalBalance;
use OCA\Shillinq\Service\Ledger\Booking\PaymentShares;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * One invoice takes the line, several pay in full and must add up to it.
 *
 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
 */
#[CoversClass(PaymentShares::class)]
#[UsesClass(AccountLedgers::class)]
#[UsesClass(BankLineBooking::class)]
#[UsesClass(BankPosting::class)]
#[UsesClass(BookingJournal::class)]
#[UsesClass(BookingType::class)]
#[UsesClass(JournalBalance::class)]
final class PaymentSharesTest extends TestCase {

	/**
	 * A part payment of one invoice books the whole line on it.
	 *
	 * @return void
	 */
	public function testOneInvoiceTakesTheWholeLine(): void {
		$this->assertSame(
			[['amount' => 1000.0, 'carry' => ['arInvoiceId' => 'ar-0901']]],
			(new PaymentShares(field: 'arInvoiceId'))->overInvoices(lineAmount: 1000.00, invoices: [['id' => 'ar-0901', 'amount' => 1500.00]])
		);
	}

	/**
	 * Several invoices are paid in full, each its own amount.
	 *
	 * @return void
	 */
	public function testSeveralInvoicesPayInFull(): void {
		$shares = (new PaymentShares(field: 'apTransactionId'))->overInvoices(
			lineAmount: -1600.01,
			invoices: [['id' => 'ap-a', 'amount' => 800.00], ['id' => 'ap-b', 'amount' => 800.01]]
		);

		$this->assertSame([800.0, 800.01], array_column($shares, 'amount'));
		$this->assertSame(['ap-a', 'ap-b'], array_map(static fn (array $s): string => $s['carry']['apTransactionId'], $shares));
	}

	/**
	 * The shares post as a balanced type 3 booking, one receivables row per invoice.
	 *
	 * @return void
	 */
	public function testTheSharesPostAsOneBalancedPayment(): void {
		$ledgers = new AccountLedgers(accounts: [['accountNumber' => '1100', 'id' => 'bank'], ['accountNumber' => '1300', 'id' => 'ar']]);
		$rows    = (new BankLineBooking(ledgers: $ledgers))->paymentRows(
			posting: new BankPosting(line: ['amount' => 1600.00], bankAccount: '1100', controlAccount: '1300'),
			shares: (new PaymentShares(field: 'arInvoiceId'))->overInvoices(lineAmount: 1600.00, invoices: [['id' => 'ar-a', 'amount' => 800], ['id' => 'ar-b', 'amount' => 800]])
		);

		$this->assertSame(['credit', 'credit', 'debit'], array_column($rows, 'side'));
		$this->assertSame(['ar-a', 'ar-b'], [$rows[0]['arInvoiceId'], $rows[1]['arInvoiceId']]);
	}

	/**
	 * A cent of difference over several invoices is refused, and so is no invoice.
	 *
	 * @return void
	 */
	public function testADifferenceOrNoInvoiceIsRefused(): void {
		try {
			(new PaymentShares(field: 'arInvoiceId'))->overInvoices(lineAmount: 1000.00, invoices: [['id' => 'a', 'amount' => 800], ['id' => 'b', 'amount' => 199.99]]);
			$this->fail('a cent of difference is refused');
		} catch (DomainException $e) {
			$this->assertSame('The invoices add up to 99999 cents, the bank line is 100000 cents.', $e->getMessage());
		}

		$this->expectException(DomainException::class);
		(new PaymentShares(field: 'arInvoiceId'))->overInvoices(lineAmount: 10.00, invoices: []);
	}
}
