<?php

/**
 * MonthWindow unit tests
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\Shillinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/financial-dashboard-graphs/spec.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use DateTimeImmutable;
use OCA\Shillinq\Service\MonthWindow;
use PHPUnit\Framework\TestCase;

/**
 * The month keys of a trailing window and of a date range.
 */
class MonthWindowTest extends TestCase {
	/**
	 * A trailing window is ascending and crosses a year boundary.
	 *
	 * @return void
	 */
	public function testATrailingWindowIsAscendingAcrossAYearBoundary(): void {
		$window = new MonthWindow();

		$this->assertSame(expected: ['2025-11', '2025-12', '2026-01'], actual: $window->lastMonths(count: 3, now: new DateTimeImmutable('2026-01-15')));
		$this->assertSame(expected: ['2026-06'], actual: $window->lastMonths(count: 1, now: new DateTimeImmutable('2026-06-30T23:59:59Z')));
		$this->assertSame(expected: [], actual: $window->lastMonths(count: 0, now: new DateTimeImmutable('2026-06-15')));

	}//end testATrailingWindowIsAscendingAcrossAYearBoundary()

	/**
	 * A range spans whole months and tolerates a time suffix on its bounds.
	 *
	 * @return void
	 */
	public function testARangeSpansWholeMonths(): void {
		$window = new MonthWindow();

		$this->assertSame(expected: ['2026-02', '2026-03', '2026-04'], actual: $window->monthsInRange(from: '2026-02-15', to: '2026-04-02'));
		$this->assertSame(expected: ['2025-12', '2026-01'], actual: $window->monthsInRange(from: '2025-12-31T23:00:00Z', to: '2026-01-01'));
		$this->assertSame(expected: ['2026-03'], actual: $window->monthsInRange(from: '2026-03-01', to: '2026-03-31'));

	}//end testARangeSpansWholeMonths()

	/**
	 * Empty, malformed, impossible or reversed bounds give no months.
	 *
	 * @return void
	 */
	public function testBadBoundsGiveNoMonths(): void {
		$window = new MonthWindow();

		$this->assertSame(expected: [], actual: $window->monthsInRange(from: '', to: '2026-01-01'));
		$this->assertSame(expected: [], actual: $window->monthsInRange(from: '2026-01-01', to: ''));
		$this->assertSame(expected: [], actual: $window->monthsInRange(from: 'garbage', to: '2026-01-01'));
		$this->assertSame(expected: [], actual: $window->monthsInRange(from: '2026-02-30', to: '2026-03-01'));
		$this->assertSame(expected: [], actual: $window->monthsInRange(from: '2026-05-01', to: '2026-01-01'));

	}//end testBadBoundsGiveNoMonths()

	/**
	 * A long range stops at the cap, starting from its first month.
	 *
	 * @return void
	 */
	public function testALongRangeStopsAtTheCap(): void {
		$months = (new MonthWindow())->monthsInRange(from: '2000-01-01', to: '2026-01-01');

		$this->assertCount(expectedCount: MonthWindow::MAX_RANGE_MONTHS, haystack: $months);
		$this->assertSame(expected: '2000-01', actual: $months[0]);
		$this->assertSame(expected: '2004-12', actual: $months[59]);

	}//end testALongRangeStopsAtTheCap()
}//end class
