<?php

/**
 * CycleCountAdjustmentRunTest — a cycle count adjustment run starts at zero and keeps its scope.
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

use OCA\Shillinq\Service\CycleCountAdjustmentRun;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Service\CycleCountAdjustmentRun.
 */
#[CoversClass(CycleCountAdjustmentRun::class)]
final class CycleCountAdjustmentRunTest extends TestCase {

	/**
	 * A new run keeps its count and administration and starts at zero.
	 *
	 * @return void
	 */
	public function testStartsAtZeroWithItsScope(): void {
		$run = new CycleCountAdjustmentRun(countId: 'cc-1', administrationId: 'adm-1');

		self::assertSame(expected: 'cc-1', actual: $run->countId);
		self::assertSame(expected: 'adm-1', actual: $run->administrationId);
		self::assertSame(expected: 0, actual: $run->sequence);
		self::assertSame(expected: 0, actual: $run->varianceCents);
	}//end testStartsAtZeroWithItsScope()
}//end class
