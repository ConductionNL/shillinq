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
use PHPUnit\Framework\TestCase;

/**
 * The periodic rate prorates the annual IBR and never divides by zero periods.
 *
 * @covers \OCA\Shillinq\Service\LeaseAmortizationCalculator
 */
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
}//end class
