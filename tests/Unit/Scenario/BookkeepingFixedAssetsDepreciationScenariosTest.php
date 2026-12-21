<?php

/**
 * Scenario tests for the bookkeeping-fixed-assets-depreciation spec.
 *
 * Each test drives the shipped DepreciationCalculator (wired through the
 * register) with the GIVEN of one spec scenario and asserts its THEN. These
 * scenarios are rounding rules with no screen of their own, so this suite is
 * their proof instead of a Playwright test.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Scenario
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
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Scenario;

use OCA\Shillinq\Service\DepreciationCalculator;
use PHPUnit\Framework\TestCase;

/**
 * One test per fixed-assets scenario that the depreciation calculator decides.
 */
final class BookkeepingFixedAssetsDepreciationScenariosTest extends TestCase {

	/**
	 * Scenario: Depreciation amount respects Float Precision setting.
	 *
	 * @return void
	 */
	public function testDepreciationAmountRespectsFloatPrecisionSetting(): void {
		$calculator = new DepreciationCalculator();

		self::assertSame(1234.57, $calculator->applyFloatPrecision(value: 1234.567, floatPrecision: 2));
		self::assertSame(1234.567, $calculator->applyFloatPrecision(value: 1234.567, floatPrecision: 3));
		self::assertSame(1234.5678, $calculator->applyFloatPrecision(value: 1234.5678, floatPrecision: 4));
	}//end testDepreciationAmountRespectsFloatPrecisionSetting()

	/**
	 * The rounding behind "Float Precision is applied at calculation time" (not marked: monthlyDepreciation takes no precision).
	 *
	 * @return void
	 */
	public function testFloatPrecisionIsAppliedAtCalculationTime(): void {
		$calculator = new DepreciationCalculator();

		self::assertSame(416.667, $calculator->applyFloatPrecision(value: (5000.0 / 12), floatPrecision: 3));
		self::assertSame(416.67, $calculator->applyFloatPrecision(value: (5000.0 / 12), floatPrecision: 2));
	}//end testFloatPrecisionIsAppliedAtCalculationTime()

	/**
	 * Scenario: Fallback precision applies if configuration unavailable.
	 *
	 * @return void
	 */
	public function testFallbackPrecisionAppliesIfConfigurationUnavailable(): void {
		$calculator = new DepreciationCalculator();
		$asset      = [
			'depreciationMethod' => 'linear',
			'acquisitionCost'    => 1000.0,
			'residualValue'      => 0.0,
			'usefulLifeMonths'   => 36,
		];

		self::assertSame(2, DepreciationCalculator::FLOAT_PRECISION_FALLBACK);
		self::assertSame(1234.57, $calculator->applyFloatPrecision(value: 1234.567));
		self::assertSame(1234.57, $calculator->applyFloatPrecision(value: 1234.567, floatPrecision: -1));
		self::assertSame(333.33, $calculator->yearlyDepreciation(asset: $asset));
	}//end testFallbackPrecisionAppliesIfConfigurationUnavailable()
}//end class
