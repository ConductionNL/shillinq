<?php

/**
 * StatementEntryMatcherTest — claiming statement entries for payment run lines.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\PaymentRun
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\PaymentRun;

use OCA\Shillinq\PaymentRun\StatementEntryMatcher;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\PaymentRun\StatementEntryMatcher.
 */
#[CoversClass(StatementEntryMatcher::class)]
final class StatementEntryMatcherTest extends TestCase {

	/**
	 * An EndToEndId claims the first unclaimed carrying entry, once.
	 *
	 * @return void
	 */
	public function testClaimByEndToEndClaimsEachEntryOnce(): void {
		$matcher = new StatementEntryMatcher(
			entries: [
				['endToEndId' => 'E2E-1', 'creditorIban' => 'NL01', 'amount' => 10.0],
				['endToEndId' => 'E2E-1', 'creditorIban' => 'NL02', 'amount' => 20.0],
			]
		);

		self::assertTrue(condition: $matcher->claimByEndToEnd(endToEnd: 'E2E-1'));
		self::assertTrue(condition: $matcher->claimByEndToEnd(endToEnd: 'E2E-1'));
		self::assertFalse(condition: $matcher->claimByEndToEnd(endToEnd: 'E2E-1'));
		self::assertFalse(condition: $matcher->claimByEndToEnd(endToEnd: 'E2E-2'));
	}//end testClaimByEndToEndClaimsEachEntryOnce()

	/**
	 * An empty EndToEndId never claims an entry without one.
	 *
	 * @return void
	 */
	public function testEmptyEndToEndNeverMatches(): void {
		$matcher = new StatementEntryMatcher(entries: [['endToEndId' => '', 'creditorIban' => 'NL01', 'amount' => 10.0]]);

		self::assertFalse(condition: $matcher->claimByEndToEnd(endToEnd: ''));
	}//end testEmptyEndToEndNeverMatches()

	/**
	 * IBAN case and spacing are ignored and amounts match within half a cent.
	 *
	 * @return void
	 */
	public function testClaimByCreditorAmountIgnoresCaseSpaceAndRounding(): void {
		$matcher = new StatementEntryMatcher(entries: [['endToEndId' => '', 'creditorIban' => ' nl01bank ', 'amount' => 10.004]]);

		self::assertTrue(condition: $matcher->claimByCreditorAmount(line: ['creditorIban' => 'NL01BANK ', 'amount' => '9.999']));
		self::assertFalse(condition: $matcher->claimByCreditorAmount(line: ['creditorIban' => 'NL01BANK', 'amount' => 10.0]));
	}//end testClaimByCreditorAmountIgnoresCaseSpaceAndRounding()

	/**
	 * Another IBAN, an empty IBAN or a differing amount is not claimed.
	 *
	 * @return void
	 */
	public function testClaimByCreditorAmountRefusesMismatches(): void {
		$matcher = new StatementEntryMatcher(
			entries: [
				['endToEndId' => '', 'creditorIban' => 'NL01', 'amount' => 10.0],
				['endToEndId' => '', 'creditorIban' => '', 'amount' => 5.0],
			]
		);

		self::assertFalse(condition: $matcher->claimByCreditorAmount(line: ['creditorIban' => 'NL02', 'amount' => 10.0]));
		self::assertFalse(condition: $matcher->claimByCreditorAmount(line: ['creditorIban' => 'NL01', 'amount' => 10.01]));
		self::assertFalse(condition: $matcher->claimByCreditorAmount(line: ['amount' => 5.0]));
	}//end testClaimByCreditorAmountRefusesMismatches()

	/**
	 * An entry claimed by EndToEndId cannot be claimed again by amount.
	 *
	 * @return void
	 */
	public function testEndToEndClaimBlocksAmountClaim(): void {
		$matcher = new StatementEntryMatcher(entries: [['endToEndId' => 'E2E-1', 'creditorIban' => 'NL01', 'amount' => 10.0]]);

		self::assertTrue(condition: $matcher->claimByEndToEnd(endToEnd: 'E2E-1'));
		self::assertFalse(condition: $matcher->claimByCreditorAmount(line: ['creditorIban' => 'NL01', 'amount' => 10.0]));
	}//end testEndToEndClaimBlocksAmountClaim()
}//end class
