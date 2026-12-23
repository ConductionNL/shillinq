<?php

/**
 * SeriesPlanTest — a series plan defaults to an empty, all-day plan.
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

use OCA\Shillinq\Service\SeriesPlan;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Service\SeriesPlan.
 */
#[CoversClass(SeriesPlan::class)]
final class SeriesPlanTest extends TestCase {

	/**
	 * A fresh plan is empty, all-day and refuses overlap.
	 *
	 * @return void
	 */
	public function testDefaults(): void {
		$plan = new SeriesPlan();

		self::assertSame(expected: [], actual: $plan->seriesDef);
		self::assertSame(expected: 0, actual: $plan->durationMinutes);
		self::assertSame(expected: '00:00', actual: $plan->openingTime);
		self::assertSame(expected: '23:59', actual: $plan->closingTime);
		self::assertFalse(condition: $plan->allowOverlap);
		self::assertSame(expected: [], actual: $plan->existing);
		self::assertSame(expected: [], actual: $plan->generated);
		self::assertSame(expected: [], actual: $plan->skipped);
		self::assertSame(expected: 0, actual: $plan->index);
	}//end testDefaults()

	/**
	 * Assigned values are kept.
	 *
	 * @return void
	 */
	public function testKeepsAssignedValues(): void {
		$plan = new SeriesPlan();
		$plan->durationMinutes = 30;
		$plan->openingTime = '09:00';
		$plan->allowOverlap = true;
		$plan->index = 3;

		self::assertSame(expected: 30, actual: $plan->durationMinutes);
		self::assertSame(expected: '09:00', actual: $plan->openingTime);
		self::assertTrue(condition: $plan->allowOverlap);
		self::assertSame(expected: 3, actual: $plan->index);
	}//end testKeepsAssignedValues()
}//end class
