<?php

/**
 * ArchiveTallyTest — the counters start at zero and count independently.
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

use OCA\Shillinq\BackgroundJob\ArchiveTally;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\BackgroundJob\ArchiveTally.
 */
#[CoversClass(ArchiveTally::class)]
final class ArchiveTallyTest extends TestCase {

	/**
	 * A new tally has every counter at zero.
	 *
	 * @return void
	 */
	public function testStartsAtZero(): void {
		$tally = new ArchiveTally();

		self::assertSame(expected: 0, actual: $tally->archived);
		self::assertSame(expected: 0, actual: $tally->skipped);
		self::assertSame(expected: 0, actual: $tally->failed);
	}//end testStartsAtZero()

	/**
	 * Each counter keeps its own increments.
	 *
	 * @return void
	 */
	public function testCountersAreIndependent(): void {
		$tally = new ArchiveTally();
		$tally->archived += 3;
		$tally->failed++;

		self::assertSame(expected: 3, actual: $tally->archived);
		self::assertSame(expected: 0, actual: $tally->skipped);
		self::assertSame(expected: 1, actual: $tally->failed);
	}//end testCountersAreIndependent()
}//end class
