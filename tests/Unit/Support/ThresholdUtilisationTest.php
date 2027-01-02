<?php

/**
 * Unit tests for ThresholdUtilisation.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bookkeeping-kor-kleine-ondernemersregeling/spec.md
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Support;

use OCA\Shillinq\Support\ThresholdUtilisation;
use PHPUnit\Framework\TestCase;

/**
 * The shared threshold arithmetic: used fraction, year-end projection, projected status and alert bands.
 */
final class ThresholdUtilisationTest extends TestCase {

	/**
	 * The used fraction is the total over the limit, and zero for a limit of zero.
	 *
	 * @return void
	 */
	public function testFractionIsTotalOverLimit(): void {
		self::assertEqualsWithDelta(0.831, ThresholdUtilisation::fraction(totalCents: 1662000, limitCents: 2000000), 0.0001);
		self::assertSame(0.0, ThresholdUtilisation::fraction(totalCents: 100, limitCents: 0));
		self::assertSame(0.0, ThresholdUtilisation::fraction(totalCents: 100, limitCents: -5));

	}//end testFractionIsTotalOverLimit()

	/**
	 * The projection adds the elapsed-month average for each month still to come, with the month clamped.
	 *
	 * @return void
	 */
	public function testProjectYearEndAddsTheAverageForTheRemainingMonths(): void {
		// 1642000 cents over 8 months: average 205250, four months to go.
		self::assertSame(2463000, ThresholdUtilisation::projectYearEnd(totalCents: 1642000, currentMonth: 8));
		self::assertSame(1200, ThresholdUtilisation::projectYearEnd(totalCents: 100, currentMonth: 1));
		self::assertSame(1200, ThresholdUtilisation::projectYearEnd(totalCents: 100, currentMonth: 0));
		self::assertSame(100, ThresholdUtilisation::projectYearEnd(totalCents: 100, currentMonth: 99));

	}//end testProjectYearEndAddsTheAverageForTheRemainingMonths()

	/**
	 * The projected status escalates at 80 percent and at the limit.
	 *
	 * @return void
	 */
	public function testProjectedStatusEscalatesWithTheProjectedUse(): void {
		self::assertSame('UNDER_THRESHOLD', ThresholdUtilisation::projectedStatus(projectedCents: 1500000, limitCents: 2000000));
		self::assertSame('WARNING', ThresholdUtilisation::projectedStatus(projectedCents: 1600000, limitCents: 2000000));
		self::assertSame('WARNING', ThresholdUtilisation::projectedStatus(projectedCents: 1999999, limitCents: 2000000));
		self::assertSame('OVERRUN_EXPECTED', ThresholdUtilisation::projectedStatus(projectedCents: 2000000, limitCents: 2000000));

	}//end testProjectedStatusEscalatesWithTheProjectedUse()

	/**
	 * Each band fires once on crossing and never while use stays inside it.
	 *
	 * @return void
	 */
	public function testCrossedBandFiresOnceOnCrossing(): void {
		self::assertSame('THRESHOLD_80_PCT', ThresholdUtilisation::crossedBand(previousUsed: 0.79, newUsed: 0.83)['trigger']);
		self::assertSame('THRESHOLD_90_PCT', ThresholdUtilisation::crossedBand(previousUsed: 0.85, newUsed: 0.906)['trigger']);

		$hit = ThresholdUtilisation::crossedBand(previousUsed: 0.95, newUsed: 1.018);
		self::assertSame('THRESHOLD_100_PCT', $hit['trigger']);
		self::assertSame('OVERRUN', $hit['severity']);

		self::assertNull(ThresholdUtilisation::crossedBand(previousUsed: 0.82, newUsed: 0.84));

	}//end testCrossedBandFiresOnceOnCrossing()

	/**
	 * A posting that takes EUR 15.800 to EUR 16.300 of EUR 20.000 fires the early alert, and one past the limit the overrun.
	 *
	 * @return void
	 */
	public function testPostingsCrossTheEarlyAndTheOverrunBand(): void {
		$limit = 2000000;
		$early = ThresholdUtilisation::crossedBand(
			previousUsed: ThresholdUtilisation::fraction(totalCents: 1580000, limitCents: $limit),
			newUsed: ThresholdUtilisation::fraction(totalCents: 1630000, limitCents: $limit)
		);
		self::assertSame('EARLY', $early['severity']);

		$over = ThresholdUtilisation::crossedBand(
			previousUsed: ThresholdUtilisation::fraction(totalCents: 1980000, limitCents: $limit),
			newUsed: ThresholdUtilisation::fraction(totalCents: 2030000, limitCents: $limit)
		);
		self::assertSame('OVERRUN', $over['severity']);

	}//end testPostingsCrossTheEarlyAndTheOverrunBand()
}//end class
