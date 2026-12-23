<?php

/**
 * RecurrenceRuleTest — the rule defaults to every period, not weekly, without limits.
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
use OCA\Shillinq\Service\RecurrenceRule;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Service\RecurrenceRule.
 */
#[CoversClass(RecurrenceRule::class)]
final class RecurrenceRuleTest extends TestCase {

	/**
	 * A new rule has interval one, is not weekly and has no days, end or cap.
	 *
	 * @return void
	 */
	public function testDefaults(): void {
		$rule = new RecurrenceRule();

		self::assertSame(expected: 1, actual: $rule->interval);
		self::assertFalse(condition: $rule->weekly);
		self::assertSame(expected: [], actual: $rule->byDay);
		self::assertNull(actual: $rule->until);
		self::assertSame(expected: 0, actual: $rule->hardCap);
	}//end testDefaults()

	/**
	 * Assigned start and end dates are kept.
	 *
	 * @return void
	 */
	public function testKeepsAssignedDates(): void {
		$start             = new DateTimeImmutable('2026-01-05');
		$until             = new DateTimeImmutable('2026-03-30');
		$rule              = new RecurrenceRule();
		$rule->seriesStart = $start;
		$rule->until       = $until;

		self::assertSame(expected: $start, actual: $rule->seriesStart);
		self::assertSame(expected: $until, actual: $rule->until);
	}//end testKeepsAssignedDates()
}//end class
