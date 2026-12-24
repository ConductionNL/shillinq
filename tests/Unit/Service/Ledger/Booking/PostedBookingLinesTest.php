<?php

/**
 * Unit tests for PostedBookingLines.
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
 * @spec openspec/changes/ledger-booking-types/tasks.md#task-7
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service\Ledger\Booking;

use OCA\Shillinq\Service\Ledger\Booking\PostedBookingLines;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Posted entries flattened into lines in cents, and the years they fall in.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
#[CoversClass(PostedBookingLines::class)]
final class PostedBookingLinesTest extends TestCase {

	/**
	 * Each line that names a ledger carries its entry's date and its amount in cents.
	 *
	 * @return void
	 */
	public function testALineCarriesItsEntrysDateAndCents(): void {
		$entries = [
			[
				'entryDate' => '2025-03-01',
				'lines'     => [
					['ledgerId' => 'src:ledger:1', 'side' => 'debit', 'amount' => 121.0],
					['ledgerId' => 'src:ledger:2', 'side' => 'credit', 'amount' => '100.10'],
				],
			],
		];

		$this->assertSame(
			[
				['ledgerId' => 'src:ledger:1', 'date' => '2025-03-01', 'side' => 'debit', 'amount' => 12100],
				['ledgerId' => 'src:ledger:2', 'date' => '2025-03-01', 'side' => 'credit', 'amount' => 10010],
			],
			PostedBookingLines::fromEntries($entries)
		);
	}

	/**
	 * A line booked on an account without a ledger identity is not read.
	 *
	 * @return void
	 */
	public function testALineWithoutALedgerIsSkipped(): void {
		$entries = [['entryDate' => '2025-03-01', 'lines' => [['account' => 'acc-1', 'side' => 'debit', 'amount' => 5]]], ['entryDate' => '2025-03-02']];

		$this->assertSame([], PostedBookingLines::fromEntries($entries));
	}

	/**
	 * The years are unique and ascending.
	 *
	 * @return void
	 */
	public function testTheYearsAreUniqueAndAscending(): void {
		$lines = [['date' => '2026-01-02'], ['date' => '2024-12-31'], ['date' => '2026-05-01']];

		$this->assertSame(['2024', '2026'], PostedBookingLines::years($lines));
	}
}//end class
