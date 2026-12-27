<?php

/**
 * Tests for JournalEntryBooking: a journal entry's posting as a type 7 booking.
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
use OCA\Shillinq\Service\Ledger\Booking\BookingJournal;
use OCA\Shillinq\Service\Ledger\Booking\BookingType;
use OCA\Shillinq\Service\Ledger\Booking\JournalBalance;
use OCA\Shillinq\Service\Ledger\Booking\JournalEntryBooking;
use OCA\Shillinq\Service\Ledger\Booking\MappedPostingLines;
use OCA\Shillinq\Service\Ledger\Booking\UnbalancedJournalException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Each entry line on its ledger and side, no main ledger, an unbalanced entry refused.
 *
 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
 */
#[CoversClass(JournalEntryBooking::class)]
#[UsesClass(AccountLedgers::class)]
#[UsesClass(BookingJournal::class)]
#[UsesClass(BookingType::class)]
#[UsesClass(JournalBalance::class)]
#[UsesClass(MappedPostingLines::class)]
#[UsesClass(UnbalancedJournalException::class)]
final class JournalEntryBookingTest extends TestCase {

	/**
	 * A memorial keeps every line as entered: same account, side, cents and dimensions, plus its ledger, and books no main ledger.
	 *
	 * @return void
	 */
	public function testEveryLineKeepsItsSideAmountAndDimensions(): void {
		$lines   = [
			['accountNumber' => '4510', 'side' => 'debit', 'cents' => 12000, 'description' => 'Correctie', 'costCenterCode' => 'CC100', 'fxRate' => '1.1'],
			['accountNumber' => '1230', 'side' => 'debit', 'cents' => 2520, 'description' => 'Correctie btw'],
			['accountNumber' => '1600', 'side' => 'credit', 'cents' => 14520, 'description' => 'Correctie'],
		];
		$posting = self::booking()->posting(['header' => ['transactionNumber' => 'JE-7'], 'lines' => $lines]);

		$this->assertSame('JE-7', $posting['header']['transactionNumber']);
		$this->assertCount(3, $posting['lines']);
		foreach ($lines as $index => $line) {
			$row = $posting['lines'][$index];
			$this->assertSame('led-'.$line['accountNumber'], $row['ledgerId']);
			$this->assertEquals($line, array_diff_key($row, ['ledgerId' => true]));
		}
	}

	/**
	 * A credit-heavy line order books the same: no line's side is decided by the booking type.
	 *
	 * @return void
	 */
	public function testACreditFirstEntryKeepsItsSides(): void {
		$lines   = [
			['accountNumber' => '1600', 'side' => 'credit', 'cents' => 500],
			['accountNumber' => '4510', 'side' => 'debit', 'cents' => 500],
		];
		$posting = self::booking()->posting(['header' => [], 'lines' => $lines]);

		$this->assertSame(['credit', 'debit'], array_column($posting['lines'], 'side'));
	}

	/**
	 * An entry whose debits and credits differ is refused, not stored.
	 *
	 * @return void
	 */
	public function testAnUnbalancedEntryIsRefused(): void {
		$this->expectException(UnbalancedJournalException::class);

		self::booking()->posting([
			'header' => [],
			'lines'  => [
				['accountNumber' => '4510', 'side' => 'debit', 'cents' => 500],
				['accountNumber' => '1600', 'side' => 'credit', 'cents' => 499],
			],
		]);
	}

	/**
	 * A line on an account without a ledger refuses the whole entry.
	 *
	 * @return void
	 */
	public function testAnAccountWithoutALedgerIsRefused(): void {
		$this->expectException(DomainException::class);

		self::booking()->posting(['header' => [], 'lines' => [['accountNumber' => '9999', 'side' => 'debit', 'cents' => 1]]]);
	}

	/**
	 * The booking over synthetic ledgers.
	 *
	 * @return JournalEntryBooking
	 */
	private static function booking(): JournalEntryBooking {
		$ledger = static fn (string $number): array => ['id' => 'led-'.$number, 'accountNumber' => $number];

		return new JournalEntryBooking(new MappedPostingLines(new AccountLedgers(array_map($ledger, ['4510', '1230', '1600']))));
	}
}
