<?php

/**
 * Tests for MemorialBooking: a journal entry's posting as a type 7 booking.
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

use OCA\Shillinq\Service\Ledger\Booking\AccountLedgers;
use OCA\Shillinq\Service\Ledger\Booking\BookedPosting;
use OCA\Shillinq\Service\Ledger\Booking\BookingJournal;
use OCA\Shillinq\Service\Ledger\Booking\BookingType;
use OCA\Shillinq\Service\Ledger\Booking\JournalBalance;
use OCA\Shillinq\Service\Ledger\Booking\MemorialBooking;
use OCA\Shillinq\Service\Ledger\Booking\UnbalancedJournalException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Each entry line on its ledger and its own side, no main line and no VAT line added.
 *
 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
 */
#[CoversClass(MemorialBooking::class)]
#[UsesClass(AccountLedgers::class)]
#[UsesClass(BookingJournal::class)]
#[UsesClass(BookedPosting::class)]
#[UsesClass(BookingType::class)]
#[UsesClass(JournalBalance::class)]
#[UsesClass(UnbalancedJournalException::class)]
final class MemorialBookingTest extends TestCase {

	/**
	 * The entry's lines post one to one, on their ledgers, with their dimensions carried.
	 *
	 * @return void
	 */
	public function testTheEntryIsATypeSevenBookingOfItsOwnLines(): void {
		$lines   = [
			['accountNumber' => '4510', 'side' => 'debit', 'cents' => 12500, 'description' => 'Correctie', 'costCenterCode' => 'CC100'],
			['accountNumber' => '4600', 'side' => 'credit', 'cents' => 12500, 'description' => 'Correctie'],
		];
		$booking = (new MemorialBooking())->booking(self::ledgers(), $lines);
		$posting = self::posting(['header' => ['transactionNumber' => 'JE-7'], 'lines' => $lines]);

		$this->assertSame(7, $booking['type']);
		$this->assertArrayNotHasKey('mainLedgerId', $booking);
		$this->assertSame('JE-7', $posting['header']['transactionNumber']);
		$this->assertCount(2, $posting['lines']);
		$this->assertSame(['led-4510', 'debit', 12500, 'CC100'], [$posting['lines'][0]['ledgerId'], $posting['lines'][0]['side'], $posting['lines'][0]['cents'], $posting['lines'][0]['costCenterCode']]);
		$this->assertSame(['led-4600', 'credit', 12500, '4600'], [$posting['lines'][1]['ledgerId'], $posting['lines'][1]['side'], $posting['lines'][1]['cents'], $posting['lines'][1]['accountNumber']]);
		$this->assertArrayNotHasKey('amount', $posting['lines'][0]);
	}

	/**
	 * A negative amount books on the other side, as the journal places every line.
	 *
	 * @return void
	 */
	public function testANegativeLineFlipsItsSide(): void {
		$lines   = [
			['accountNumber' => '4510', 'side' => 'debit', 'cents' => -500],
			['accountNumber' => '4600', 'side' => 'debit', 'cents' => 500],
		];
		$posting = self::posting(['header' => [], 'lines' => $lines]);

		$this->assertSame(['credit', 500], [$posting['lines'][0]['side'], $posting['lines'][0]['cents']]);
	}

	/**
	 * An entry whose sides differ is refused, not balanced on some ledger.
	 *
	 * @return void
	 */
	public function testAnUnbalancedEntryIsRefused(): void {
		$this->expectException(UnbalancedJournalException::class);

		self::posting([
			'header' => [],
			'lines'  => [
				['accountNumber' => '4510', 'side' => 'debit', 'cents' => 100],
				['accountNumber' => '4600', 'side' => 'credit', 'cents' => 99],
			],
		]);
	}

	/**
	 * The posting of mapped lines as a type 7 booking over the synthetic ledgers.
	 *
	 * @param array{header:array<string,mixed>,lines:list<array<string,mixed>>} $mapped The mapped posting.
	 *
	 * @return array{header:array<string,mixed>,lines:list<array<string,mixed>>}
	 */
	private static function posting(array $mapped): array {
		$booking = (new MemorialBooking())->booking(self::ledgers(), $mapped['lines']);

		return (new BookedPosting())->posting($mapped['header'], $booking);
	}

	/**
	 * Two synthetic ledgers.
	 *
	 * @return AccountLedgers
	 */
	private static function ledgers(): AccountLedgers {
		$ledger = static fn (string $number): array => ['id' => 'led-'.$number, 'accountNumber' => $number];

		return new AccountLedgers(array_map($ledger, ['4510', '4600']));
	}
}
