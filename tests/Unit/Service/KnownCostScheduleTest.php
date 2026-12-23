<?php

/**
 * KnownCostScheduleTest — a known-cost schedule defaults and keeps assigned values.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use DateTimeImmutable;
use OCA\Shillinq\Service\KnownCostSchedule;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Service\KnownCostSchedule.
 */
#[CoversClass(KnownCostSchedule::class)]
final class KnownCostScheduleTest extends TestCase {

	/**
	 * A fresh schedule has no end, year 0 and no amount.
	 *
	 * @return void
	 */
	public function testDefaults(): void {
		$schedule = new KnownCostSchedule();

		self::assertNull(actual: $schedule->validTo);
		self::assertSame(expected: 0, actual: $schedule->fiscalYear);
		self::assertSame(expected: 0.0, actual: $schedule->perOccurrence);
	}//end testDefaults()

	/**
	 * Assigned dates, year and amount are kept.
	 *
	 * @return void
	 */
	public function testKeepsAssignedValues(): void {
		$from = new DateTimeImmutable('2026-01-05');
		$schedule = new KnownCostSchedule();
		$schedule->validFrom = $from;
		$schedule->fiscalYear = 2026;
		$schedule->perOccurrence = 12.5;

		self::assertSame(expected: $from, actual: $schedule->validFrom);
		self::assertSame(expected: 2026, actual: $schedule->fiscalYear);
		self::assertSame(expected: 12.5, actual: $schedule->perOccurrence);
	}//end testKeepsAssignedValues()
}//end class
