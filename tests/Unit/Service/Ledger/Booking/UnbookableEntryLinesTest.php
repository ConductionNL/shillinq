<?php

/**
 * Unit tests for UnbookableEntryLines.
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
use OCA\Shillinq\Service\Ledger\Booking\UnbookableEntryLines;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * A line whose account number names no single ledger is listed with the journal's own refusal.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
#[CoversClass(UnbookableEntryLines::class)]
#[UsesClass(AccountLedgers::class)]
final class UnbookableEntryLinesTest extends TestCase {

	/**
	 * Entries whose every number names one account list nothing.
	 *
	 * @return void
	 */
	public function testEntriesOnSingleLedgersListNothing(): void {
		$entry = self::entry('je-1', ['4000', '1100']);

		self::assertSame([], self::scan()->inEntries([$entry]));
	}//end testEntriesOnSingleLedgersListNothing()

	/**
	 * An unknown number and a shared number are each listed once per entry, with the reason.
	 *
	 * @return void
	 */
	public function testAnUnknownAndASharedNumberAreListed(): void {
		$rows = self::scan()->inEntries([self::entry('je-1', ['4000', '9999', '9999']), self::entry('je-2', ['1600', '1100'])]);

		self::assertSame(['je-1:9999', 'je-2:1600'], array_map(static fn (array $row): string => $row['id'].':'.$row['accountNumber'], $rows));
		self::assertSame('MEM-je-1', $rows[0]['journalNumber']);
		self::assertSame('No account carries number 9999.', $rows[0]['reason']);
		self::assertSame('Account number 1600 is shared by acc-1600a, acc-1600b; name the ledger by identity.', $rows[1]['reason']);
	}//end testAnUnknownAndASharedNumberAreListed()

	/**
	 * A line without an account number is listed too: the journal cannot place it either.
	 *
	 * @return void
	 */
	public function testALineWithoutANumberIsListed(): void {
		$entry = ['id' => 'je-3', 'lines' => [['debit' => 10.0]]];

		self::assertSame([['id' => 'je-3', 'journalNumber' => '', 'accountNumber' => '', 'reason' => 'No account carries number .']], self::scan()->inEntries([$entry]));
	}//end testALineWithoutANumberIsListed()

	/**
	 * The scan over a chart with one shared number.
	 *
	 * @return UnbookableEntryLines
	 */
	private static function scan(): UnbookableEntryLines {
		$accounts = [
			['id' => 'acc-4000', 'accountNumber' => '4000'],
			['id' => 'acc-1100', 'accountNumber' => '1100'],
			['id' => 'acc-1600a', 'accountNumber' => '1600'],
			['id' => 'acc-1600b', 'accountNumber' => '1600'],
		];

		return new UnbookableEntryLines(new AccountLedgers($accounts));
	}//end scan()

	/**
	 * A journal entry with one line per account number.
	 *
	 * @param string       $id      The entry id.
	 * @param list<string> $numbers The lines' account numbers.
	 *
	 * @return array<string,mixed>
	 */
	private static function entry(string $id, array $numbers): array {
		$lines = array_map(static fn (string $number): array => ['accountNumber' => $number, 'debit' => 1.0], $numbers);

		return ['id' => $id, 'journalNumber' => 'MEM-'.$id, 'lines' => $lines];
	}//end entry()
}//end class
