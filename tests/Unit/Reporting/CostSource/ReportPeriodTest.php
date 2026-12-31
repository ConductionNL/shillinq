<?php

/**
 * Report Period Test
 *
 * Unit tests for the report period parser of the case cost source.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Reporting\CostSource
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://shillinq.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Reporting\CostSource;

use OCA\Shillinq\Reporting\CostSource\ReportPeriod;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A period is read as an inclusive date range, and a date is placed in it.
 *
 * @spec openspec/changes/archive/2026-11-24-iv3-report-takes-case-costs-by-case-type/specs/bookkeeping-iv3-reporting/spec.md#requirement-the-same-case-cost-source-is-grouped-per-case-type-per-period-req-iv3-012
 */
#[CoversClass(ReportPeriod::class)]
class ReportPeriodTest extends TestCase {

	/**
	 * Periods that read, with their first and last day.
	 *
	 * @return array<string, array{0: string, 1: array{0: string, 1: string}}>
	 */
	public static function readablePeriods(): array {
		return [
			'a year'                 => ['2026', ['2026-01-01', '2026-12-31']],
			'the first quarter'      => ['2026-Q1', ['2026-01-01', '2026-03-31']],
			'the fourth quarter'     => ['2026-Q4', ['2026-10-01', '2026-12-31']],
			'a lower case quarter'   => ['2026-q3', ['2026-07-01', '2026-09-30']],
			'a padded month'         => ['  2026-09 ', ['2026-09-01', '2026-09-30']],
			'a 31 day month'         => ['2026-12', ['2026-12-01', '2026-12-31']],
			'february in a leap year' => ['2028-02', ['2028-02-01', '2028-02-29']],
			'february otherwise'     => ['2026-02', ['2026-02-01', '2026-02-28']],
		];
	}//end readablePeriods()

	/**
	 * A readable period gives its inclusive range.
	 *
	 * @param string                      $period   The period as written.
	 * @param array{0: string, 1: string} $expected The first and last day.
	 *
	 * @return void
	 */
	#[DataProvider('readablePeriods')]
	public function testReadablePeriodGivesItsRange(string $period, array $expected): void {
		self::assertSame(expected: $expected, actual: ReportPeriod::range(period: $period));
	}//end testReadablePeriodGivesItsRange()

	/**
	 * A period that does not read gives no range.
	 *
	 * @param string $period The period as written.
	 *
	 * @return void
	 */
	#[DataProvider('unreadablePeriods')]
	public function testUnreadablePeriodGivesNoRange(string $period): void {
		self::assertNull(actual: ReportPeriod::range(period: $period));
	}//end testUnreadablePeriodGivesNoRange()

	/**
	 * Periods that do not read.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function unreadablePeriods(): array {
		return [
			'empty'          => [''],
			'a word'         => ['last year'],
			'month 13'       => ['2026-13'],
			'month 00'       => ['2026-00'],
			'quarter 5'      => ['2026-Q5'],
			'a short year'   => ['26'],
			'a date'         => ['2026-09-01'],
		];
	}//end unreadablePeriods()

	/**
	 * A date on either end of the range is inside it, one day beyond is not.
	 *
	 * @return void
	 */
	public function testContainsIsInclusiveOnBothEnds(): void {
		$range = ['2026-07-01', '2026-09-30'];

		self::assertTrue(condition: ReportPeriod::contains(date: '2026-07-01', range: $range));
		self::assertTrue(condition: ReportPeriod::contains(date: '2026-09-30', range: $range));
		self::assertFalse(condition: ReportPeriod::contains(date: '2026-06-30', range: $range));
		self::assertFalse(condition: ReportPeriod::contains(date: '2026-10-01', range: $range));
	}//end testContainsIsInclusiveOnBothEnds()

	/**
	 * A longer ISO 8601 string counts by its day.
	 *
	 * @return void
	 */
	public function testContainsReadsTheDayOfALongerTimestamp(): void {
		self::assertTrue(condition: ReportPeriod::contains(date: ' 2026-09-30T23:59:59+02:00', range: ['2026-07-01', '2026-09-30']));
		self::assertFalse(condition: ReportPeriod::contains(date: '2026-10-01T00:00:00Z', range: ['2026-07-01', '2026-09-30']));
	}//end testContainsReadsTheDayOfALongerTimestamp()

	/**
	 * Anything that is not a date string is outside every range.
	 *
	 * @return void
	 */
	public function testContainsRefusesWhatIsNotADate(): void {
		$range = ['2026-01-01', '2026-12-31'];

		self::assertFalse(condition: ReportPeriod::contains(date: null, range: $range));
		self::assertFalse(condition: ReportPeriod::contains(date: 20260901, range: $range));
		self::assertFalse(condition: ReportPeriod::contains(date: '1 September 2026', range: $range));
		self::assertFalse(condition: ReportPeriod::contains(date: '', range: $range));
	}//end testContainsRefusesWhatIsNotADate()
}//end class
