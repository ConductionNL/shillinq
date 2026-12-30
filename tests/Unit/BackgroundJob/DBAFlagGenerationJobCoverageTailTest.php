<?php

/**
 * Coverage tail tests for DBAFlagGenerationJob.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\BackgroundJob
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

namespace OCA\Shillinq\Tests\Unit\BackgroundJob;

use OCA\Shillinq\BackgroundJob\DBAFlagGenerationJob;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * Amounts with a non-positive mean are never a stable amount.
 */
#[CoversClass(\OCA\Shillinq\BackgroundJob\DBAFlagGenerationJob::class)]
final class DBAFlagGenerationJobCoverageTailTest extends TestCase {

	/**
	 * Amounts with a non-positive mean are never a stable amount.
	 *
	 * @return void
	 */
	public function testNonPositiveMeanIsNotStable(): void {
		$subject = (new ReflectionClass(DBAFlagGenerationJob::class))->newInstanceWithoutConstructor();
		$method  = new ReflectionMethod($subject, 'hasStableAmount');
		$this->assertFalse($method->invoke($subject, [0, 0, 0]));
		$this->assertFalse($method->invoke($subject, [-500, -500]));
		$this->assertTrue($method->invoke($subject, [1000, 1000, 1000]));
	}

	/**
	 * Fewer than two dates have no interval, so no monthly cadence.
	 *
	 * @return void
	 */
	public function testNoIntervalIsNoMonthlyCadence(): void {
		$subject = (new ReflectionClass(DBAFlagGenerationJob::class))->newInstanceWithoutConstructor();
		$method  = new ReflectionMethod($subject, 'hasMonthlyCadence');
		$this->assertFalse($method->invoke($subject, []));
		$this->assertFalse($method->invoke($subject, [new \DateTimeImmutable('2026-01-01')]));
		$this->assertTrue($method->invoke($subject, [new \DateTimeImmutable('2026-01-01'), new \DateTimeImmutable('2026-01-31')]));
	}
}
