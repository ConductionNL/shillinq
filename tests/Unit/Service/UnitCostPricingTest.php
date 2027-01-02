<?php

/**
 * Unit cost pricing tests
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
 * @spec openspec/specs/bookkeeping-market-government-separation/spec.md#req-wmo-002
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\Shillinq\Service\UnitCostPricing;
use PHPUnit\Framework\TestCase;

/**
 * The per-unit pricing fields and the cost-coverage check of an IntegralCostPrice record.
 *
 * These cases took over the compliance-verdict cases of the removed
 * WmoComplianceCalculator::complianceVerdict(), which duplicated this logic.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
final class UnitCostPricingTest extends TestCase {

	/**
	 * A rate above the cost price per unit covers it, with a positive margin.
	 *
	 * @return void
	 */
	public function testRateAboveCostPriceCoversIt(): void {
		$pricing = new UnitCostPricing(['soldUnits' => 312, 'unitLabel' => 'dagdeel', 'appliedRate' => 295.0], 280.10);

		self::assertTrue($pricing->coversCostPrice());
		self::assertSame(14.9, $pricing->margin);
		self::assertSame(5.3195, $pricing->marginPercentage);
		self::assertSame(312.0, $pricing->soldUnits);
		self::assertSame('dagdeel', $pricing->unitLabel);
	}//end testRateAboveCostPriceCoversIt()

	/**
	 * A rate below the cost price per unit does not cover it, with a negative margin.
	 *
	 * @return void
	 */
	public function testRateBelowCostPriceDoesNotCoverIt(): void {
		$pricing = new UnitCostPricing(['appliedRate' => 250.0], 280.10);

		self::assertFalse($pricing->coversCostPrice());
		self::assertSame(-30.1, $pricing->margin);
		self::assertSame(-10.7462, $pricing->marginPercentage);
	}//end testRateBelowCostPriceDoesNotCoverIt()

	/**
	 * A rate equal to the cost price covers it with a zero margin.
	 *
	 * @return void
	 */
	public function testRateEqualToCostPriceCoversIt(): void {
		$pricing = new UnitCostPricing(['appliedRate' => 1.0], 1.0);

		self::assertTrue($pricing->coversCostPrice());
		self::assertSame(0.0, $pricing->margin);
		self::assertSame(0.0, $pricing->marginPercentage);
	}//end testRateEqualToCostPriceCoversIt()

	/**
	 * Without a recorded rate the record cannot prove coverage, and the margin is unknown.
	 *
	 * @return void
	 */
	public function testNoRateIsNotCoveredAndHasNoMargin(): void {
		$pricing = new UnitCostPricing(['soldUnits' => 0], 280.10);

		self::assertFalse($pricing->coversCostPrice());
		self::assertNull($pricing->appliedRate);
		self::assertNull($pricing->margin);
		self::assertNull($pricing->marginPercentage);
		self::assertNull($pricing->soldUnits);
	}//end testNoRateIsNotCoveredAndHasNoMargin()

	/**
	 * Without a cost price per unit the margin is unknown and coverage is not proven.
	 *
	 * @return void
	 */
	public function testNoCostPriceHasNoMargin(): void {
		$pricing = new UnitCostPricing(['appliedRate' => 10.0, 'omzetEur' => 1200], null);

		self::assertFalse($pricing->coversCostPrice());
		self::assertNull($pricing->margin);
		self::assertSame(1200.0, $pricing->revenueEur);
	}//end testNoCostPriceHasNoMargin()

	/**
	 * A zero cost price takes 1 as the percentage base, so the percentage stays finite.
	 *
	 * @return void
	 */
	public function testZeroCostPriceUsesOneAsPercentageBase(): void {
		$pricing = new UnitCostPricing(['appliedRate' => 5.0], 0.0);

		self::assertTrue($pricing->coversCostPrice());
		self::assertSame(5.0, $pricing->margin);
		self::assertSame(500.0, $pricing->marginPercentage);
	}//end testZeroCostPriceUsesOneAsPercentageBase()

	/**
	 * The record fields use the English names, in record order.
	 *
	 * @return void
	 */
	public function testFieldsUseEnglishNamesInRecordOrder(): void {
		$pricing = new UnitCostPricing(['soldUnits' => 4, 'unitLabel' => 'uur', 'appliedRate' => 12.5], 10.0);

		self::assertSame(
			[
				'soldUnits' => 4.0,
				'unitLabel' => 'uur',
				'costPricePerUnit' => 10.0,
				'appliedRate' => 12.5,
				'margin' => 2.5,
				'marginPercentage' => 25.0,
			],
			$pricing->fields()
		);
	}//end testFieldsUseEnglishNamesInRecordOrder()
}//end class
