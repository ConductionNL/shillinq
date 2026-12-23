<?php

/**
 * DateComparisonTest — the order of two dates given as strings.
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
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Support;

use OCA\Shillinq\Support\DateComparison;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Support\DateComparison.
 */
#[CoversClass(DateComparison::class)]
final class DateComparisonTest extends TestCase {

	/**
	 * An earlier date precedes a later one.
	 *
	 * @return void
	 */
	public function testEarlierDatePrecedesLater(): void {
		self::assertTrue(condition: (new DateComparison())->precedes(earlierRaw: '2026-01-01', laterRaw: '2026-01-02'));
	}//end testEarlierDatePrecedesLater()

	/**
	 * A later or equal date does not precede.
	 *
	 * @return void
	 */
	public function testLaterOrEqualDateDoesNotPrecede(): void {
		$comparison = new DateComparison();

		self::assertFalse(condition: $comparison->precedes(earlierRaw: '2026-01-02', laterRaw: '2026-01-01'));
		self::assertFalse(condition: $comparison->precedes(earlierRaw: '2026-01-01', laterRaw: '2026-01-01'));
	}//end testLaterOrEqualDateDoesNotPrecede()

	/**
	 * A date that does not parse yields false on either side.
	 *
	 * @return void
	 */
	public function testUnparseableDateIsFalse(): void {
		$comparison = new DateComparison();

		self::assertFalse(condition: $comparison->precedes(earlierRaw: 'not-a-date', laterRaw: '2026-01-01'));
		self::assertFalse(condition: $comparison->precedes(earlierRaw: '2026-01-01', laterRaw: 'garbage'));
	}//end testUnparseableDateIsFalse()
}//end class
