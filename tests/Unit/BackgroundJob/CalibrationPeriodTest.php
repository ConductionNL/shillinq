<?php

/**
 * CalibrationPeriodTest — the calibration period builds a report envelope for last month.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\BackgroundJob
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\BackgroundJob;

use OCA\Shillinq\BackgroundJob\CalibrationPeriod;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\BackgroundJob\CalibrationPeriod.
 */
#[CoversClass(CalibrationPeriod::class)]
final class CalibrationPeriodTest extends TestCase {

	/**
	 * The period is the previous month and the generation time is ISO 8601.
	 *
	 * @return void
	 */
	public function testPeriodIsLastMonth(): void {
		$period = new CalibrationPeriod();

		self::assertSame(expected: date('Y-m', strtotime('-1 month')), actual: $period->period);
		self::assertNotFalse(condition: \DateTimeImmutable::createFromFormat(\DATE_ATOM, $period->generatedAt));
	}//end testPeriodIsLastMonth()

	/**
	 * A missing horizon or administration gives no report.
	 *
	 * @return void
	 */
	public function testReportIsNullWithoutHorizonOrAdministration(): void {
		$period = new CalibrationPeriod();

		self::assertNull(actual: $period->report(horizonId: null, administrationId: 'adm-1'));
		self::assertNull(actual: $period->report(horizonId: 'h-1', administrationId: null));
	}//end testReportIsNullWithoutHorizonOrAdministration()

	/**
	 * The report names horizon, period and administration with zeroed error rates.
	 *
	 * @return void
	 */
	public function testReportEnvelopeCarriesIdsPeriodAndZeroErrors(): void {
		$period = new CalibrationPeriod();

		self::assertSame(
			expected: [
				'reportId' => 'calib-h-1-' . $period->period,
				'horizonId' => 'h-1',
				'calibrationPeriod' => $period->period,
				'generatedAt' => $period->generatedAt,
				'ar_mape' => 0.0,
				'ap_mape' => 0.0,
				'recurring_mape' => 0.0,
				'tax_mape' => 0.0,
				'administrationId' => 'adm-1',
			],
			actual: $period->report(horizonId: 'h-1', administrationId: 'adm-1')
		);
	}//end testReportEnvelopeCarriesIdsPeriodAndZeroErrors()
}//end class
