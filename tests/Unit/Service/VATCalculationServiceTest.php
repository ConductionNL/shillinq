<?php

/**
 * VATCalculationService unit tests (issue #111, Task 29).
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-06-14-invoice-from-time-and-expense/tasks.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\Shillinq\Service\VATCalculationService;
use PHPUnit\Framework\TestCase;

/**
 * Pure totaller tests — no Nextcloud bootstrap required.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
final class VATCalculationServiceTest extends TestCase {

	/**
	 * Single 21% rate sums correctly.
	 *
	 * @return void
	 */
	public function testSingle21PercentRate(): void {
		$svc = new VATCalculationService();
		$result = $svc->calculateVAT(
			[
				['costAmountCents' => 40000, 'vatRate' => 21.0],
				['costAmountCents' => 60000, 'vatRate' => 21.0],
			]
		);

		$this->assertSame(100000, $result['netCents']);
		$this->assertSame(21000, $result['vatCents']);
		$this->assertSame(121000, $result['grossCents']);
		$this->assertCount(1, $result['breakdown']);

	}//end testSingle21PercentRate()

	/**
	 * Mixed 21% + 9% rates report a per-rate breakdown.
	 *
	 * @return void
	 */
	public function testMixedRates(): void {
		$svc = new VATCalculationService();
		$result = $svc->calculateVAT(
			[
				['costAmountCents' => 40000, 'vatRate' => 21.0],
				['costAmountCents' => 10000, 'vatRate' => 9.0],
			]
		);

		$this->assertSame(50000, $result['netCents']);
		$this->assertSame(8400 + 900, $result['vatCents']);
		$this->assertSame(2, count($result['breakdown']));

	}//end testMixedRates()

	/**
	 * VAT on small amount rounds with bankers' rounding.
	 *
	 * @return void
	 */
	public function testBankersRoundingHalfEven(): void {
		$svc = new VATCalculationService();

		// 10 cents @ 21% = 2.1 cents → 2 (down, bankers rounds 0.5 even but 2.1 -> 2).
		$this->assertSame(2, $svc->vatOnNet(10, 21.0));

		// 50 cents @ 21% = 10.5 cents → 10 (banker's rounds half to even = 10).
		$this->assertSame(10, $svc->vatOnNet(50, 21.0));

	}//end testBankersRoundingHalfEven()

	/**
	 * Zero VAT rate flows through.
	 *
	 * @return void
	 */
	public function testZeroRate(): void {
		$svc = new VATCalculationService();
		$result = $svc->calculateVAT([['costAmountCents' => 12345, 'vatRate' => 0.0]]);

		$this->assertSame(12345, $result['netCents']);
		$this->assertSame(0, $result['vatCents']);
		$this->assertSame(12345, $result['grossCents']);

	}//end testZeroRate()

	/**
	 * Golden: rates grouped in first-seen order, the 21 % default, and the empty invoice.
	 *
	 * @return void
	 */
	public function testBreakdownGolden(): void {
		self::assertSame(
			[
				'netCents' => 3001,
				'vatCents' => 510,
				'grossCents' => 3511,
				'breakdown' => [
					['rate' => 9.0, 'netCents' => 1000, 'vatCents' => 90, 'grossCents' => 1090],
					['rate' => 21.0, 'netCents' => 2001, 'vatCents' => 420, 'grossCents' => 2421],
				],
			],
			(new VATCalculationService())->calculateVAT([
				['costAmountCents' => 1000, 'vatRate' => 9],
				['costAmountCents' => 1000],
				['costAmountCents' => '1001', 'vatRate' => '21'],
			])
		);
		self::assertSame(['netCents' => 0, 'vatCents' => 0, 'grossCents' => 0, 'breakdown' => []], (new VATCalculationService())->calculateVAT([]));
	}

	/**
	 * Scenario: an invoice with a 21% consultant line of EUR 400 and a 6% books line of EUR 100 totals EUR 500 net, EUR 90 VAT, EUR 590 gross, broken down per rate.
	 *
	 * @return void
	 */
	public function testAConsultantLineAt21AndBooksAt6TotalAndBreakDownPerRate(): void {
		$result = (new VATCalculationService())->calculateVAT(
			[
				['costAmountCents' => 40000, 'vatRate' => 21.0],
				['costAmountCents' => 10000, 'vatRate' => 6.0],
			]
		);

		self::assertSame([50000, 9000, 59000], [$result['netCents'], $result['vatCents'], $result['grossCents']]);
		$perRate = array_column($result['breakdown'], 'vatCents', 'rate');
		self::assertSame(8400, $perRate['21']);
		self::assertSame(600, $perRate['6']);
		$gross = array_column($result['breakdown'], 'grossCents', 'rate');
		self::assertSame([48400, 10600], [$gross['21'], $gross['6']]);

	}//end testAConsultantLineAt21AndBooksAt6TotalAndBreakDownPerRate()
}//end class
