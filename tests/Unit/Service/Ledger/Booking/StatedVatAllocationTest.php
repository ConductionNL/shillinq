<?php

/**
 * Unit tests for StatedVatAllocation.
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

use OCA\Shillinq\Service\Ledger\Booking\BookingJournal;
use OCA\Shillinq\Service\Ledger\Booking\BookingType;
use OCA\Shillinq\Service\Ledger\Booking\JournalBalance;
use OCA\Shillinq\Service\Ledger\Booking\StatedVatAllocation;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The document's VAT per code reaches the lines of that code to the cent.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
#[CoversClass(StatedVatAllocation::class)]
#[UsesClass(BookingJournal::class)]
#[UsesClass(BookingType::class)]
#[UsesClass(JournalBalance::class)]
final class StatedVatAllocationTest extends TestCase {

	/**
	 * The stated VAT of each line, null where none is stated.
	 *
	 * @param array<int,array<string,mixed>> $lines The allocated lines.
	 *
	 * @return array<int,int|null>
	 */
	private static function stated(array $lines): array {
		return array_map(static fn (array $l): ?int => ($l['vatAmount'] ?? null), $lines);
	}

	/**
	 * Three equal lines share a total that does not divide, and still add up to it.
	 *
	 * @return void
	 */
	public function testAnIndivisibleTotalAddsUpToTheCent(): void {
		$lines = array_fill(0, 3, ['amount' => 100, 'vatCode' => 'high']);
		$this->assertSame([21, 21, 21], self::stated(StatedVatAllocation::allocate($lines, ['high' => 63])));
		$this->assertSame([7, 6, 7], self::stated(StatedVatAllocation::allocate($lines, ['high' => 20])));
	}

	/**
	 * Each code keeps its own total; a line without a code or a code without a total states nothing.
	 *
	 * @return void
	 */
	public function testEachCodeKeepsItsOwnTotal(): void {
		$lines = [
			['amount' => 1000, 'vatCode' => 'high'],
			['amount' => 500, 'vatCode' => 'low'],
			['amount' => 3000, 'vatCode' => 'high'],
			['amount' => 200],
			['amount' => 700, 'vatCode' => 'zero'],
		];
		$this->assertSame([210, 45, 631, null, null], self::stated(StatedVatAllocation::allocate($lines, ['high' => 841, 'low' => 45])));
	}

	/**
	 * An allowance gets a negative share, and lines that cancel out state nothing.
	 *
	 * @return void
	 */
	public function testAnAllowanceTakesANegativeShare(): void {
		$lines = [['amount' => 10000, 'vatCode' => 'high'], ['amount' => -1000, 'vatCode' => 'high']];
		$this->assertSame([2100, -210], self::stated(StatedVatAllocation::allocate($lines, ['high' => 1890])));
		$even = [['amount' => 500, 'vatCode' => 'high'], ['amount' => -500, 'vatCode' => 'high']];
		$this->assertSame([null, null], self::stated(StatedVatAllocation::allocate($even, ['high' => 0])));
	}

	/**
	 * Booked through the journal, the output VAT ledger carries exactly the document's VAT.
	 *
	 * @return void
	 */
	public function testTheJournalBooksTheDocumentVatExactly(): void {
		$lines   = StatedVatAllocation::allocate([
			['ledgerId' => 'rev', 'amount' => 333, 'vatCode' => 'high'],
			['ledgerId' => 'rev', 'amount' => 333, 'vatCode' => 'high'],
			['ledgerId' => 'rev', 'amount' => -50, 'vatCode' => 'high'],
		], ['high' => 129]);
		$journal = new BookingJournal(['high' => ['rate' => 21, 'ledgerId' => 'vat-out']]);
		$booked  = $journal->lines(['type' => 2, 'mainLedgerId' => 'ar', 'inExVat' => 'ex', 'lines' => $lines]);
		$vat     = 0;
		foreach ($booked as $line) {
			if ($line['ledgerId'] === 'vat-out' && $line['side'] === 'credit') {
				$vat += $line['amount'];
			}

			if ($line['ledgerId'] === 'vat-out' && $line['side'] === 'debit') {
				$vat -= $line['amount'];
			}
		}

		$this->assertSame(129, $vat);
		$this->assertSame(['ar', 'debit', 745], [end($booked)['ledgerId'], end($booked)['side'], end($booked)['amount']]);
	}

	/**
	 * Tariffs that share a code add up; a tariff the split does not name adds nothing.
	 *
	 * @return void
	 */
	public function testPerCodeAddsTheTariffsOfOneCode(): void {
		$codes = ['high' => 'h', 'eu-services' => 'h', 'low' => 'l', 'zero' => 'z'];
		$this->assertSame(['h' => 2150, 'l' => 90, 'z' => 0], StatedVatAllocation::perCode($codes, ['high' => 2100, 'eu-services' => 50.0, 'low' => 90]));
	}
}
