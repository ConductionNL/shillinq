<?php

/**
 * Tests for JournalPostings: a journal entry goes through the booking only on the declared journal path.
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
use OCA\Shillinq\Service\Ledger\Booking\BookingConfiguration;
use OCA\Shillinq\Service\Ledger\Booking\BookingJournal;
use OCA\Shillinq\Service\Ledger\Booking\BookingType;
use OCA\Shillinq\Service\Ledger\Booking\JournalBalance;
use OCA\Shillinq\Service\Ledger\Booking\JournalEntryBooking;
use OCA\Shillinq\Service\Ledger\Booking\JournalPostings;
use OCA\Shillinq\Service\Ledger\Booking\MappedPostingLines;
use OCA\Shillinq\Tests\Unit\Service\Support\InMemoryObjectServiceStub;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * A journal entry books on its ledgers on the journal path, and passes through unchanged off it.
 *
 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
 */
#[CoversClass(JournalPostings::class)]
#[UsesClass(AccountLedgers::class)]
#[UsesClass(BookingConfiguration::class)]
#[UsesClass(BookingJournal::class)]
#[UsesClass(BookingType::class)]
#[UsesClass(JournalBalance::class)]
#[UsesClass(JournalEntryBooking::class)]
#[UsesClass(MappedPostingLines::class)]
final class JournalPostingsTest extends TestCase {

	/**
	 * The entry's posting as mapped: two lines that balance.
	 *
	 * @var array{header: array<string,mixed>, lines: list<array<string,mixed>>}
	 */
	private const MAPPED = [
		'header' => ['transactionNumber' => 'JE-7'],
		'lines'  => [
			['accountNumber' => '4510', 'side' => 'debit', 'cents' => 500],
			['accountNumber' => '1600', 'side' => 'credit', 'cents' => 500],
		],
	];

	/**
	 * On the journal path each line carries the ledger of its account in the entry's administration.
	 *
	 * @return void
	 */
	public function testOnTheJournalPathEachLineGetsItsLedger(): void {
		$posting = self::postings(booking: 'journal')->journalEntry(mapped: self::MAPPED, administrationId: 'adm-1');

		$this->assertSame('JE-7', $posting['header']['transactionNumber']);
		$this->assertSame(['led-4510', 'led-1600'], array_column($posting['lines'], 'ledgerId'));
		$this->assertSame(['debit', 'credit'], array_column($posting['lines'], 'side'));
	}//end testOnTheJournalPathEachLineGetsItsLedger()

	/**
	 * Off the journal path the mapped posting comes back as it was.
	 *
	 * @return void
	 */
	public function testOffTheJournalPathTheMappedPostingIsKept(): void {
		$posting = self::postings(booking: '')->journalEntry(mapped: self::MAPPED, administrationId: 'adm-1');

		$this->assertSame(self::MAPPED, $posting);
	}//end testOffTheJournalPathTheMappedPostingIsKept()

	/**
	 * The postings over one administration's two accounts.
	 *
	 * @param string $booking The declared booking path.
	 *
	 * @return JournalPostings
	 */
	private static function postings(string $booking): JournalPostings {
		$account = static fn (string $number): array => ['id' => 'led-'.$number, 'accountNumber' => $number, 'administrationId' => 'adm-1'];
		$store   = new InMemoryObjectServiceStub(data: ['Account' => array_map($account, ['4510', '1600'])]);

		return new JournalPostings(objectService: $store, context: ['register' => 'shillinq', 'accounts' => [], 'booking' => $booking]);
	}//end postings()
}//end class
