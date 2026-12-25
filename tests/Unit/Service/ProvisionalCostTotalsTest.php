<?php

/**
 * ProvisionalCostTotalsTest — components and overhead buckets sum and round; price per unit.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\Shillinq\Service\ProvisionalCostTotals;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Service\ProvisionalCostTotals.
 */
#[CoversClass(ProvisionalCostTotals::class)]
final class ProvisionalCostTotalsTest extends TestCase {

	/**
	 * A new total has zero components, no overhead buckets and zero cost.
	 *
	 * @return void
	 */
	public function testStartsAtZero(): void {
		$totals = new ProvisionalCostTotals();

		self::assertSame(expected: 0.0, actual: $totals->totalCost);
		self::assertSame(
			expected: [
				'directPayrollCost' => 0.0,
				'directMaterials' => 0.0,
				'directDepreciations' => 0.0,
				'indirecteOverhead' => [],
				'capitalCost' => 0.0,
				'profitMarkup' => 0.0,
			],
			actual: $totals->componenten()
		);
	}//end testStartsAtZero()

	/**
	 * Records add per component and per overhead bucket, rounded to cents.
	 *
	 * @return void
	 */
	public function testAddsComponentsAndBuckets(): void {
		$totals = new ProvisionalCostTotals();
		$totals->add(
			record: [
				'componenten' => [
					'directPayrollCost' => 100.004,
					'directMaterials' => 50,
					'indirecteOverhead' => ['huisvesting' => 10.111, 'ict' => 5],
					'unknown' => 999,
				],
				'totalCost' => 165.12,
			]
		);
		$totals->add(
			record: [
				'componenten' => [
					'directPayrollCost' => 0.002,
					'capitalCost' => 3,
					'profitMarkup' => 1.5,
					'indirecteOverhead' => ['huisvesting' => 0.004],
				],
				'totalCost' => 4.5,
			]
		);
		$totals->add(record: []);

		self::assertSame(
			expected: [
				'directPayrollCost' => 100.01,
				'directMaterials' => 50.0,
				'directDepreciations' => 0.0,
				'indirecteOverhead' => ['huisvesting' => 10.12, 'ict' => 5.0],
				'capitalCost' => 3.0,
				'profitMarkup' => 1.5,
			],
			actual: $totals->componenten()
		);
		self::assertEqualsWithDelta(expected: 169.62, actual: $totals->totalCost, delta: 0.0001);
	}//end testAddsComponentsAndBuckets()

	/**
	 * Cost price per unit divides by sold units to four decimals, null for zero units.
	 *
	 * @return void
	 */
	public function testCostPricePerUnit(): void {
		$totals = new ProvisionalCostTotals();
		$totals->add(record: ['totalCost' => 100]);

		self::assertSame(expected: 33.3333, actual: $totals->costPricePerUnit(soldUnits: 3.0));
		self::assertNull(actual: $totals->costPricePerUnit(soldUnits: 0.0));
		self::assertNull(actual: $totals->costPricePerUnit(soldUnits: -1.0));
	}//end testCostPricePerUnit()
}//end class
