<?php

/**
 * Tests for ExpenseClaimBooking: an expense claim's posting as a type 1 booking.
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

use InvalidArgumentException;
use OCA\Shillinq\Service\Ledger\Booking\AccountLedgers;
use OCA\Shillinq\Service\Ledger\Booking\BookingJournal;
use OCA\Shillinq\Service\Ledger\Booking\ExpenseClaimBooking;
use OCA\Shillinq\Service\Ledger\Booking\MappedPostingLines;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use OCA\Shillinq\Service\Ledger\Booking\BookingType;
use OCA\Shillinq\Service\Ledger\Booking\JournalBalance;

/**
 * Each claim line on its ledger, the payable as the main ledger, the receipt's VAT a line of its own.
 *
 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
 */
#[CoversClass(ExpenseClaimBooking::class)]
#[UsesClass(AccountLedgers::class)]
#[UsesClass(BookingJournal::class)]
#[UsesClass(BookingType::class)]
#[UsesClass(JournalBalance::class)]
#[UsesClass(MappedPostingLines::class)]
final class ExpenseClaimBookingTest extends TestCase {

	/**
	 * The booking is type 1 on the payable; the journal computes the payable from the lines, not the mapper's total.
	 *
	 * @return void
	 */
	public function testTheClaimIsATypeOneBookingOnThePayable(): void {
		$lines   = [
			['accountNumber' => '4510', 'side' => 'debit', 'cents' => 3927, 'description' => 'Trein', 'costCenterCode' => 'CC100'],
			['accountNumber' => '1230', 'side' => 'debit', 'cents' => 353, 'description' => 'Trein VAT'],
			['accountNumber' => '2200', 'side' => 'credit', 'cents' => 1, 'description' => 'Expense claim E-1'],
		];
		$posting = self::booking()->posting(['header' => ['transactionNumber' => 'E-1'], 'lines' => $lines]);
		$booking = self::booking()->booking($lines);

		$this->assertSame([1, 'led-2200'], [$booking['type'], $booking['mainLedgerId']]);
		$this->assertSame(['E-1', 4280], [$posting['header']['transactionNumber'], end($posting['lines'])['cents']]);
		$this->assertSame(['led-4510', 'debit', 3927, 'CC100'], [$posting['lines'][0]['ledgerId'], $posting['lines'][0]['side'], $posting['lines'][0]['cents'], $posting['lines'][0]['costCenterCode']]);
		$this->assertArrayNotHasKey('amount', $posting['lines'][0]);
	}

	/**
	 * A posting that does not end on the payable credit is refused.
	 *
	 * @return void
	 */
	public function testAPostingWithoutThePayableCreditIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('An expense claim posting ends on the payable it owes, a credit line.');

		self::booking()->booking([['accountNumber' => '4510', 'side' => 'debit', 'cents' => 100]]);
	}

	/**
	 * The booking over synthetic ledgers.
	 *
	 * @return ExpenseClaimBooking
	 */
	private static function booking(): ExpenseClaimBooking {
		$ledger = static fn (string $number): array => ['id' => 'led-'.$number, 'accountNumber' => $number];

		return new ExpenseClaimBooking(new AccountLedgers(array_map($ledger, ['4510', '1230', '2200'])));
	}
}
