<?php

/**
 * Unit tests for FeeCalculation.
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
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use InvalidArgumentException;
use OCA\Shillinq\Service\FeeCalculation;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Pins validation and application of every fee calculation kind.
 */
#[CoversClass(\OCA\Shillinq\Service\FeeCalculation::class)]
final class FeeCalculationTest extends TestCase {

	/**
	 * An unknown calculation kind is refused with the list of known kinds.
	 *
	 * @return void
	 */
	public function testAssertValidRefusesUnknownKind(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('The calculation "bogus" is not one of fixed, percentage, per_unit, refund_percentage.');

		(new FeeCalculation())->assertValid(schedule: ['calculation' => 'bogus']);

	}//end testAssertValidRefusesUnknownKind()

	/**
	 * Missing required fields are all named.
	 *
	 * @return void
	 */
	public function testAssertValidNamesMissingFields(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('A percentage fee needs percentage and baseProperty.');

		(new FeeCalculation())->assertValid(schedule: ['calculation' => 'percentage', 'percentage' => '']);

	}//end testAssertValidNamesMissingFields()

	/**
	 * A complete schedule and a kindless (fixed) schedule pass.
	 *
	 * @return void
	 */
	public function testAssertValidAcceptsComplete(): void {
		$calc = new FeeCalculation();
		$calc->assertValid(schedule: ['calculation' => 'per_unit', 'unitPrice' => 2, 'baseProperty' => 'n']);
		$calc->assertValid(schedule: []);
		$this->addToAssertionCount(1);

	}//end testAssertValidAcceptsComplete()

	/**
	 * Fixed keeps its amount; refund drops it and marks the source.
	 *
	 * @return void
	 */
	public function testApplyToFixedAndRefund(): void {
		$calc = new FeeCalculation();
		self::assertSame(['amount' => 5], $calc->applyTo(schedule: ['amount' => 5], object: []));
		self::assertSame(
			['calculation' => 'refund_percentage', 'percentage' => 10, 'amountSource' => 'refund'],
			$calc->applyTo(schedule: ['calculation' => 'refund_percentage', 'percentage' => 10, 'amount' => 3], object: [])
		);

	}//end testApplyToFixedAndRefund()

	/**
	 * A missing base leaves the amount off; numeric bases are calculated.
	 *
	 * @return void
	 */
	public function testApplyToCalculations(): void {
		$calc = new FeeCalculation();
		$pct  = ['calculation' => 'percentage', 'percentage' => 10, 'baseProperty' => 'total', 'minimumAmount' => 7, 'amount' => 99];

		$noBase = $calc->applyTo(schedule: $pct, object: ['total' => 'x']);
		self::assertSame('needs-base', $noBase['amountSource']);
		self::assertArrayNotHasKey('amount', $noBase);

		self::assertSame(12.35, $calc->applyTo(schedule: $pct, object: ['total' => '123.45'])['amount']);
		self::assertSame(7.0, $calc->applyTo(schedule: $pct, object: ['total' => 20])['amount']);

		$unit = $calc->applyTo(schedule: ['calculation' => 'per_unit', 'unitPrice' => '2.5', 'baseProperty' => 'n'], object: ['n' => 3]);
		self::assertSame(7.5, $unit['amount']);
		self::assertSame('calculation', $unit['amountSource']);

	}//end testApplyToCalculations()

	/**
	 * The building-costs example of the spec: 2.35% of `bouwkosten` with a
	 * minimum of 125.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-payment-requests/spec.md#scenario-building-costs
	 */
	public function testBuildingCostsArePercentagedWithAMinimum(): void {
		$calc     = new FeeCalculation();
		$schedule = ['calculation' => 'percentage', 'percentage' => 2.35, 'baseProperty' => 'bouwkosten', 'minimumAmount' => 125, 'amount' => 0];

		self::assertSame(2350.0, $calc->applyTo(schedule: $schedule, object: ['bouwkosten' => 100000])['amount']);
		self::assertSame(125.0, $calc->applyTo(schedule: $schedule, object: ['bouwkosten' => 1000])['amount']);

	}//end testBuildingCostsArePercentagedWithAMinimum()

	/**
	 * ofKind splits refunds from charges and reindexes.
	 *
	 * @return void
	 */
	public function testOfKindSplits(): void {
		$calc      = new FeeCalculation();
		$schedules = [['calculation' => 'fixed'], ['calculation' => 'refund_percentage'], []];

		self::assertSame([['calculation' => 'refund_percentage']], $calc->ofKind(schedules: $schedules, refund: true));
		self::assertSame([['calculation' => 'fixed'], []], $calc->ofKind(schedules: $schedules, refund: false));

	}//end testOfKindSplits()
}//end class
