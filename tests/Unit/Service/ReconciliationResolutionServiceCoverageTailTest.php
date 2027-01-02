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
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use OCA\Shillinq\Util\ObjectRows;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * An array passes through; an object serialising to a non-array is null.
 */
#[CoversClass(\OCA\Shillinq\Service\ReconciliationResolutionService::class)]
#[UsesClass(ObjectRows::class)]
final class ReconciliationResolutionServiceCoverageTailTest extends TestCase {

	/**
	 * An array passes through; an object serialising to a non-array is null.
	 *
	 * @return void
	 */
	public function testArrayAndScalarSerialisedResults(): void {
		$this->assertSame(expected: ['id' => 'x'], actual: \OCA\Shillinq\Util\ObjectRows::serialised(record: ['id' => 'x']));
		$scalar = new class implements \JsonSerializable {
			/**
			 * @return string
			 */
			public function jsonSerialize(): mixed {
				return 'scalar';
			}
		};
		$this->assertNull(actual: \OCA\Shillinq\Util\ObjectRows::serialised(record: $scalar));
	}
}
