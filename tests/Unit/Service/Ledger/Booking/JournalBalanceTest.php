<?php

/**
 * Unit tests for the journal balance helper.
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
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service\Ledger\Booking;

use OCA\Shillinq\Service\Ledger\Booking\JournalBalance;
use OCA\Shillinq\Service\Ledger\Booking\UnbalancedJournalException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Covers the side flip, the net amount and the balance check.
 */
#[CoversClass(JournalBalance::class)]
#[CoversClass(UnbalancedJournalException::class)]
final class JournalBalanceTest extends TestCase {
	/**
	 * The opposite of a debit is a credit and the other way round.
	 *
	 * @return void
	 */
	public function testOppositeFlipsTheSide(): void {
		$this->assertSame(expected: JournalBalance::CREDIT, actual: JournalBalance::opposite(side: JournalBalance::DEBIT));
		$this->assertSame(expected: JournalBalance::DEBIT, actual: JournalBalance::opposite(side: JournalBalance::CREDIT));
	}//end testOppositeFlipsTheSide()

	/**
	 * Net is debit minus credit, in cents.
	 *
	 * @return void
	 */
	public function testNetIsDebitMinusCredit(): void {
		$lines = [
			['side' => 'debit', 'amount' => 12100],
			['side' => 'credit', 'amount' => 10000],
			['side' => 'credit', 'amount' => 2100],
			['side' => 'debit', 'amount' => 500],
		];

		$this->assertSame(expected: 500, actual: JournalBalance::net(lines: $lines));
		$this->assertSame(expected: 0, actual: JournalBalance::net(lines: []));
	}//end testNetIsDebitMinusCredit()

	/**
	 * A balanced entry passes without an exception.
	 *
	 * @return void
	 */
	public function testBalancedEntryIsAccepted(): void {
		$lines = [
			['side' => 'debit', 'amount' => 12100],
			['side' => 'credit', 'amount' => 10000],
			['side' => 'credit', 'amount' => 2100],
		];

		JournalBalance::assertBalanced(lines: $lines);
		JournalBalance::assertBalanced(lines: []);
		$this->addToAssertionCount(count: 1);
	}//end testBalancedEntryIsAccepted()

	/**
	 * An entry whose totals differ is refused and names both totals.
	 *
	 * @return void
	 */
	public function testUnbalancedEntryIsRefusedWithBothTotals(): void {
		$lines = [
			['side' => 'debit', 'amount' => 12100],
			['side' => 'credit', 'amount' => 10000],
		];

		try {
			JournalBalance::assertBalanced(lines: $lines);
			$this->fail(message: 'An unbalanced entry must throw.');
		} catch (UnbalancedJournalException $exception) {
			$this->assertSame(expected: 12100, actual: $exception->debit);
			$this->assertSame(expected: 10000, actual: $exception->credit);
			$this->assertSame(
				expected: 'Journal entry does not balance: debit 12100 cents, credit 10000 cents.',
				actual: $exception->getMessage()
			);
		}
	}//end testUnbalancedEntryIsRefusedWithBothTotals()

	/**
	 * Credits above debits are refused too.
	 *
	 * @return void
	 */
	public function testCreditHeavyEntryIsRefused(): void {
		$this->expectException(exception: UnbalancedJournalException::class);
		JournalBalance::assertBalanced(lines: [['side' => 'credit', 'amount' => 100]]);
	}//end testCreditHeavyEntryIsRefused()
}//end class
