<?php

/**
 * Coverage tail tests for KnownCostScheduleExpander.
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

use OCA\Shillinq\Service\KnownCostScheduleExpander;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * Out-of-range month numbers fall back to the first month key.
 */
#[CoversClass(\OCA\Shillinq\Service\KnownCostScheduleExpander::class)]
final class KnownCostScheduleExpanderCoverageTailTest extends TestCase {

	/**
	 * Month 0 and 13 both resolve to "01"; 12 resolves to "12".
	 *
	 * @return void
	 */
	public function testMonthKeyOutOfRangeFallsBackToFirstMonth(): void {
		$expander = new KnownCostScheduleExpander();
		$method   = new ReflectionMethod($expander, 'monthKey');
		$this->assertSame('01', $method->invoke($expander, 0));
		$this->assertSame('01', $method->invoke($expander, 13));
		$this->assertSame('12', $method->invoke($expander, 12));
	}
}
