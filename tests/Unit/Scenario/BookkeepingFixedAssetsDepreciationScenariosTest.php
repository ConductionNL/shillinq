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
use OCA\Shillinq\Service\DisposalJournalEmitter;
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

	/**
	 * Scenario: Residual value defaults to zero.
	 *
	 * @return void
	 */
	public function testResidualValueDefaultsToZero(): void {
		$calculator = new DepreciationCalculator();
		$asset      = [
			'depreciationMethod' => 'linear',
			'acquisitionCost'    => 25000.0,
			'usefulLifeMonths'   => 60,
			'acquisitionDate'    => '2026-01-01',
		];

		self::assertSame(5000.0, $calculator->yearlyDepreciation(asset: $asset));
		self::assertSame(0.0, $calculator->currentBookValue(asset: $asset, referenceDate: '2031-01-01'));
	}//end testResidualValueDefaultsToZero()

	/**
	 * Scenario: Book value is automatically calculated (cost less accumulated).
	 *
	 * Cost 24,000 keeps the monthly charge exact; 25,000 over 60 months rounds to 19,999.96.
	 *
	 * @return void
	 */
	public function testBookValueIsAutomaticallyCalculated(): void {
		$calculator = new DepreciationCalculator();
		$asset      = [
			'depreciationMethod' => 'linear',
			'acquisitionCost'    => 24000.0,
			'residualValue'      => 0.0,
			'usefulLifeMonths'   => 60,
			'acquisitionDate'    => '2026-01-01',
		];

		self::assertSame(19200.0, $calculator->currentBookValue(asset: $asset, referenceDate: '2027-01-01'));
	}//end testBookValueIsAutomaticallyCalculated()

	/**
	 * Scenario: Retirement with salvage creates gain/loss posting (7,000 proceeds on 6,000 book value, cost 30,000).
	 *
	 * @return void
	 */
	public function testRetirementWithSalvageCreatesBalancedGainPosting(): void {
		$emitter = new DisposalJournalEmitter(new DepreciationCalculator());
		$asset   = [
			'assetNumber'                 => 'FA-0002',
			'depreciationMethod'          => 'linear',
			'acquisitionCost'             => 30000.0,
			'residualValue'               => 0.0,
			'usefulLifeMonths'            => 60,
			'acquisitionDate'             => '2026-01-01',
			'assetAccountNumber'          => '0220',
			'accumulatedDepAccountNumber' => '0225',
		];

		$payload = $emitter->emit(asset: $asset, disposal: ['disposalDate' => '2030-01-01', 'disposalProceeds' => 7000.0]);

		self::assertSame(6000.0, $payload['bookValue']);
		self::assertSame(1000.0, $payload['gain']);
		self::assertSame(0.0, $payload['loss']);
		$sides = [];
		foreach ($payload['lines'] as $line) {
			$sides[$line['side']][] = $line['amount'];
		}

		self::assertEqualsCanonicalizing([24000.0, 7000.0], $sides['debit']);
		self::assertEqualsCanonicalizing([30000.0, 1000.0], $sides['credit']);
		self::assertTrue($emitter->linesBalance($payload['lines']));
	}//end testRetirementWithSalvageCreatesBalancedGainPosting()

	/**
	 * Scenario: Annual rate is applied per depreciation method.
	 *
	 * The calculator derives the linear rate from the useful life, so a five-year
	 * asset is the 20% rate of the scenario; the yearly amount must equal the
	 * depreciable cost times that rate, a longer life lowers it, and an asset
	 * with no depreciation method depreciates by nothing.
	 *
	 * @return void
	 */
	public function testAnnualRateIsAppliedPerDepreciationMethod(): void {
		$calculator = new DepreciationCalculator();
		$linear     = [
			'depreciationMethod' => 'linear',
			'acquisitionCost'    => 200000.0,
			'residualValue'      => 20000.0,
			'usefulLifeMonths'   => 60,
		];

		self::assertSame(36000.0, $calculator->yearlyDepreciation(asset: $linear));
		self::assertSame(((200000.0 - 20000.0) * 0.20), $calculator->yearlyDepreciation(asset: $linear));

		$longer = ['usefulLifeMonths' => 240] + $linear;
		self::assertSame(9000.0, $calculator->yearlyDepreciation(asset: $longer));

		self::assertSame(0.0, $calculator->yearlyDepreciation(asset: ['depreciationMethod' => 'none'] + $linear));
	}//end testAnnualRateIsAppliedPerDepreciationMethod()

	/**
	 * Scenario: Proportional split creates separate schedule.
	 *
	 * Proves the 70/30 allocation and the original's adjusted depreciation. That
	 * the split creates a new FixedAsset record is not checked here, so the
	 * scenario carries no coverage marker yet.
	 *
	 * @return void
	 */
	public function testProportionalSplitCreatesSeparateSchedule(): void {
		$calculator = new DepreciationCalculator();
		$asset      = [
			'id'                 => 'asset-002',
			'depreciationMethod' => 'linear',
			'acquisitionCost'    => 10000.0,
			'residualValue'      => 1000.0,
			'usefulLifeMonths'   => 60,
		];

		$allocation = $calculator->splitTransferAllocations(asset: $asset, splitPercentage: 0.30);

		self::assertSame(7000.0, $allocation['original']['purchaseCost']);
		self::assertSame(3000.0, $allocation['split']['purchaseCost']);
		self::assertSame(700.0, $allocation['original']['residualValue']);
		self::assertSame(300.0, $allocation['split']['residualValue']);
		self::assertSame('asset-002', $allocation['split']['transferSourceAssetRef']);

		$original = ['acquisitionCost' => $allocation['original']['purchaseCost'], 'residualValue' => $allocation['original']['residualValue']] + $asset;
		$split    = ['acquisitionCost' => $allocation['split']['purchaseCost'], 'residualValue' => $allocation['split']['residualValue']] + $asset;
		self::assertSame(1260.0, $calculator->yearlyDepreciation(asset: $original));
		self::assertSame(540.0, $calculator->yearlyDepreciation(asset: $split));
		self::assertSame(
			$calculator->yearlyDepreciation(asset: $asset),
			round($calculator->yearlyDepreciation(asset: $original) + $calculator->yearlyDepreciation(asset: $split), 2)
		);
	}//end testProportionalSplitCreatesSeparateSchedule()
}//end class
