<?php

/**
 * Coverage tail tests for ReconciliationResolutionService.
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

use OCA\Shillinq\Service\ReconciliationResolutionService;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * An array passes through; an object serialising to a non-array is null.
 *
 * @covers \OCA\Shillinq\Service\ReconciliationResolutionService
 */
final class ReconciliationResolutionServiceCoverageTailTest extends TestCase {

	/**
	 * An array passes through; an object serialising to a non-array is null.
	 *
	 * @return void
	 */
	public function testArrayAndScalarSerialisedResults(): void {
		$subject = (new ReflectionClass(ReconciliationResolutionService::class))->newInstanceWithoutConstructor();
		$method  = new ReflectionMethod($subject, 'toArray');
		$this->assertSame(['id' => 'x'], $method->invoke($subject, ['id' => 'x']));
		$scalar = new class implements \JsonSerializable {
			public function jsonSerialize(): mixed {
				return 'scalar';
			}
		};
		$this->assertNull($method->invoke($subject, $scalar));
	}
}
