<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Posting Line Balance Test
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Lifecycle\Action
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Lifecycle\Action;

use OCA\Shillinq\Lifecycle\Action\PostingLineBalance;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The line rules of a posting.
 *
 * @spec exclude test of a helper split out of MaterialiseGlTransactionAction
 */
final class PostingLineBalanceTest extends TestCase {

	/**
	 * Zero lines drop out and a negative amount moves to the other side.
	 *
	 * @return void
	 */
	public function testNormaliseDropsZeroLinesAndFlipsNegatives(): void {
		$lines = PostingLineBalance::normalise(
			lines: [
				['side' => 'debit', 'accountNumber' => '1000', 'cents' => 0],
				['side' => 'debit', 'accountNumber' => '1000', 'cents' => -500],
				['side' => 'credit', 'accountNumber' => '2000', 'cents' => 300],
			]
		);

		$this->assertCount(2, $lines);
		$this->assertSame('credit', $lines[0]['side']);
		$this->assertSame(500, $lines[0]['cents']);
		$this->assertSame('credit', $lines[1]['side']);

	}//end testNormaliseDropsZeroLinesAndFlipsNegatives()

	/**
	 * A line without an account or with a wrong side is refused.
	 *
	 * @return void
	 */
	public function testNormaliseRefusesABadLine(): void {
		$this->expectException(RuntimeException::class);
		PostingLineBalance::normalise(lines: [['side' => 'debit', 'accountNumber' => '', 'cents' => 5]]);

	}//end testNormaliseRefusesABadLine()

	/**
	 * An unbalanced or empty posting is refused, a balanced one passes.
	 *
	 * @return void
	 */
	public function testAssertBalancedRefusesDifferingOrEmptyPostings(): void {
		PostingLineBalance::assertBalanced(
			lines: [['side' => 'debit', 'cents' => 100], ['side' => 'credit', 'cents' => 100]],
			label: 'Entry'
		);
		$this->addToAssertionCount(1);

		$this->expectException(RuntimeException::class);
		PostingLineBalance::assertBalanced(lines: [], label: 'Entry');

	}//end testAssertBalancedRefusesDifferingOrEmptyPostings()

	/**
	 * The base-currency check names the currency when it differs.
	 *
	 * @return void
	 */
	public function testAssertBalancedInBaseNamesTheCurrency(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessageMatches('/in EUR after booking/');
		PostingLineBalance::assertBalancedInBase(
			lines: [['side' => 'debit', 'cents' => 100], ['side' => 'credit', 'cents' => 99]],
			label: 'Entry',
			base: 'EUR'
		);

	}//end testAssertBalancedInBaseNamesTheCurrency()

	/**
	 * Euros become integer cents; a non-number is zero.
	 *
	 * @return void
	 */
	public function testCentsReadsEuros(): void {
		$this->assertSame(1250, PostingLineBalance::cents(amount: 12.5));
		$this->assertSame(0, PostingLineBalance::cents(amount: 'n/a'));

	}//end testCentsReadsEuros()
}//end class
