<?php

/**
 * Unit tests for LeaseAmortizationCalculator::periodicRate.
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

use OCA\Shillinq\Service\LeaseAmortizationCalculator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The periodic rate prorates the annual IBR and never divides by zero periods.
 */
#[CoversClass(\OCA\Shillinq\Service\LeaseAmortizationCalculator::class)]
#[UsesClass(\OCA\Shillinq\Support\Cents::class)]
final class LeaseAmortizationCalculatorTest extends TestCase {

	/**
	 * A 4% annual IBR is 1% per quarter; an unknown frequency prorates monthly.
	 *
	 * @return void
	 */
	public function testPeriodicRateProratesTheAnnualRate(): void {
		$calculator = new LeaseAmortizationCalculator();

		self::assertEqualsWithDelta(0.01, $calculator->periodicRate(annualIbrPercent: 4.0, paymentFrequency: 'quarterly'), 1e-12);
		self::assertEqualsWithDelta(0.04 / 12, $calculator->periodicRate(annualIbrPercent: 4.0, paymentFrequency: 'irregular'), 1e-12);

	}//end testPeriodicRateProratesTheAnnualRate()

	/**
	 * A frequency resolving to zero periods per year yields a zero rate instead of dividing by zero.
	 *
	 * @return void
	 */
	public function testZeroPeriodsPerYearYieldsZeroRate(): void {
		$calculator = $this->createPartialMock(LeaseAmortizationCalculator::class, ['periodsPerYear']);
		$calculator->expects($this->once())->method('periodsPerYear')->with('never')->willReturn(0);

		self::assertSame(0.0, $calculator->periodicRate(annualIbrPercent: 4.0, paymentFrequency: 'never'));

	}//end testZeroPeriodsPerYearYieldsZeroRate()
	/**
	 * Zero periods or a zero payment have no present value.
	 *
	 * @return void
	 */
	public function testPresentValueOfNothingIsZero(): void {
		$calculator = new LeaseAmortizationCalculator();

		self::assertSame(0.0, $calculator->presentValue(paymentAmount: 100.0, periods: 0, periodicRate: 0.01));
		self::assertSame(0.0, $calculator->presentValue(paymentAmount: 0.0, periods: 12, periodicRate: 0.01));

	}//end testPresentValueOfNothingIsZero()

	/**
	 * A zero amount discounts to zero; no rate or no time leaves the amount undiscounted.
	 *
	 * @return void
	 */
	public function testDiscountToPresentEdges(): void {
		$calculator = new LeaseAmortizationCalculator();

		self::assertSame(0.0, $calculator->discountToPresent(amount: 0.0, annualRate: 5.0, years: 3.0));
		self::assertSame(1234.57, $calculator->discountToPresent(amount: 1234.567, annualRate: 0.0, years: 3.0));
		self::assertSame(1234.57, $calculator->discountToPresent(amount: 1234.567, annualRate: 5.0, years: 0.0));

	}//end testDiscountToPresentEdges()

	/**
	 * A lease without a term has no schedule; reasonably-certain extensions lengthen it.
	 *
	 * @return void
	 */
	public function testScheduleLengthAndEmptySchedule(): void {
		$calculator = new LeaseAmortizationCalculator();

		self::assertSame(0, $calculator->scheduleLength(['nonCancellableTermMonths' => 0]));
		self::assertSame([], $calculator->buildSchedule(['nonCancellableTermMonths' => 0, 'basePaymentAmount' => 100]));
		self::assertSame(
			8,
			$calculator->scheduleLength(
				[
					'nonCancellableTermMonths' => 12,
					'paymentFrequency' => 'quarterly',
					'extensionOptions' => [
						['exerciseLikelihood' => 'reasonably-certain', 'months' => 12],
						['exerciseLikelihood' => 'unlikely', 'months' => 24],
					],
				]
			)
		);

	}//end testScheduleLengthAndEmptySchedule()

	/**
	 * Straight-line over no periods charges nothing.
	 *
	 * @return void
	 */
	public function testStraightLineOverNoPeriodsIsZero(): void {
		$calculator = new LeaseAmortizationCalculator();

		self::assertSame(0, $calculator->straightLinePerPeriodCents(totalCents: 1000, periods: 0));
		self::assertSame(333, $calculator->straightLinePerPeriodCents(totalCents: 1000, periods: 3));

	}//end testStraightLineOverNoPeriodsIsZero()

	/**
	 * Each period applies the level payment split into interest and principal; the final period clears the liability.
	 *
	 * @return void
	 */
	public function testEachPeriodAppliesTheLevelPaymentAndTheFinalPeriodClearsTheLiability(): void {
		$calculator = new LeaseAmortizationCalculator();

		$rows = $calculator->buildSchedule(
			[
				'nonCancellableTermMonths' => 3,
				'basePaymentAmount' => 100,
				'ibrPercent' => 12.0,
				'paymentFrequency' => 'monthly',
			]
		);

		self::assertCount(3, $rows);
		foreach ([0, 1] as $index) {
			self::assertSame(100.0, (float)$rows[$index]['paymentAppliedTotal']);
			self::assertEqualsWithDelta(
				100.0,
				($rows[$index]['paymentInterestPortion'] + $rows[$index]['paymentPrincipalPortion']),
				0.001
			);
			self::assertGreaterThan(0.0, (float)$rows[$index]['closingLeaseLiability']);
		}

		self::assertEqualsWithDelta(
			($rows[2]['paymentInterestPortion'] + $rows[2]['paymentPrincipalPortion']),
			$rows[2]['paymentAppliedTotal'],
			0.001
		);
		self::assertEqualsWithDelta($rows[2]['openingLeaseLiability'], $rows[2]['paymentPrincipalPortion'], 0.001);
		self::assertSame(0.0, (float)$rows[2]['closingLeaseLiability']);

	}//end testEachPeriodAppliesTheLevelPaymentAndTheFinalPeriodClearsTheLiability()

	/**
	 * The final payment absorbs the accumulated rounding so the liability ends at exactly zero.
	 *
	 * @return void
	 */
	public function testTheFinalPaymentAbsorbsTheRounding(): void {
		$calculator = new LeaseAmortizationCalculator();

		$rows = $calculator->buildSchedule(
			[
				'nonCancellableTermMonths' => 5,
				'basePaymentAmount' => 333.33,
				'ibrPercent' => 7.0,
				'paymentFrequency' => 'monthly',
			]
		);

		self::assertSame(333.33, (float)$rows[3]['paymentAppliedTotal']);
		self::assertSame(333.34, (float)$rows[4]['paymentAppliedTotal']);
		self::assertSame(0.0, (float)$rows[4]['closingLeaseLiability']);

	}//end testTheFinalPaymentAbsorbsTheRounding()
}//end class
