<?php

/**
 * Tests for DepreciationCalculator split-transfer allocations and the
 * non-depreciating / today-dated book values.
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
 * @spec openspec/specs/bookkeeping-fixed-assets-depreciation/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\Shillinq\Service\DepreciationCalculator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Pins splitTransferAllocations(), currentBookValue() for a 'none' method
 * and the default reference date of the stream book values.
 */
#[CoversClass(\OCA\Shillinq\Service\DepreciationCalculator::class)]
#[UsesClass(\OCA\Shillinq\Support\Cents::class)]
// phpcs:disable CustomSniffs.Functions.NamedParameters
final class DepreciationCalculatorSplitTest extends TestCase {

	/**
	 * A 30% split moves 30% of cost and residual to the new asset, keeps the
	 * remainder on the original and references the source id.
	 *
	 * @return void
	 */
	public function testSplitAllocatesCostAndResidualProportionally(): void {
		$result = (new DepreciationCalculator())->splitTransferAllocations(
			['id' => 'fa-1', 'acquisitionCost' => 10000.0, 'residualValue' => 1000.0],
			0.3
		);

		self::assertSame(
			[
				'original' => ['purchaseCost' => 7000.0, 'residualValue' => 700.0],
				'split' => ['purchaseCost' => 3000.0, 'residualValue' => 300.0, 'transferSourceAssetRef' => 'fa-1'],
			],
			$result
		);

	}//end testSplitAllocatesCostAndResidualProportionally()

	/**
	 * The percentage is clamped to 0..1, purchaseCost is the fallback cost,
	 * the given precision applies and an id-less asset has no reference.
	 *
	 * @return void
	 */
	public function testSplitClampsFallsBackAndRounds(): void {
		$calc = new DepreciationCalculator();

		$all = $calc->splitTransferAllocations(['purchaseCost' => 99.99], 1.5);
		self::assertSame(['purchaseCost' => 0.0, 'residualValue' => 0.0], $all['original']);
		self::assertSame(['purchaseCost' => 99.99, 'residualValue' => 0.0, 'transferSourceAssetRef' => null], $all['split']);

		$none = $calc->splitTransferAllocations(['purchaseCost' => 50.0], -0.2);
		self::assertSame(50.0, $none['original']['purchaseCost']);
		self::assertSame(0.0, $none['split']['purchaseCost']);

		$third = $calc->splitTransferAllocations(['acquisitionCost' => 100.0], (1 / 3), 0);
		self::assertSame(33.0, $third['split']['purchaseCost']);
		self::assertSame(67.0, $third['original']['purchaseCost']);

	}//end testSplitClampsFallsBackAndRounds()

	/**
	 * A non-depreciating asset is carried at its cost.
	 *
	 * @return void
	 */
	public function testNoneMethodBookValueIsCost(): void {
		self::assertSame(
			1234.56,
			(new DepreciationCalculator())->currentBookValue(['depreciationMethod' => 'none', 'acquisitionCost' => 1234.56], '2030-01-01')
		);

	}//end testNoneMethodBookValueIsCost()

	/**
	 * Without a reference date a stream book value is taken as of today: an
	 * asset acquired today is at full cost, one acquired a year ago at a 20%
	 * rate has lost a fifth.
	 *
	 * @return void
	 */
	public function testStreamBookValueDefaultsToToday(): void {
		$calc = new DepreciationCalculator();

		self::assertSame(
			1000.0,
			$calc->fiscalBookValue(['fiscalRate' => 0.2, 'acquisitionCost' => 1000.0, 'acquisitionDate' => date('Y-m-d')])
		);
		self::assertSame(
			800.0,
			$calc->commercialBookValue(['commercialRate' => 0.2, 'acquisitionCost' => 1000.0, 'acquisitionDate' => date('Y-m-d', strtotime('-12 months'))])
		);

	}//end testStreamBookValueDefaultsToToday()

	/**
	 * Without a reference date a depreciating asset acquired today is still
	 * at full cost.
	 *
	 * @return void
	 */
	public function testCurrentBookValueDefaultsToToday(): void {
		self::assertSame(
			6000.0,
			(new DepreciationCalculator())->currentBookValue(
				['depreciationMethod' => 'linear', 'acquisitionCost' => 6000.0, 'usefulLifeYears' => 5, 'acquisitionDate' => date('Y-m-d')]
			)
		);

	}//end testCurrentBookValueDefaultsToToday()
}//end class
