<?php

/**
 * CostRateRunTest — a cost-rate run defaults to empty state.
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

use OCA\Shillinq\Service\CostRateRun;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Service\CostRateRun.
 */
#[CoversClass(CostRateRun::class)]
final class CostRateRunTest extends TestCase {

	/**
	 * A fresh run holds no service, period, additions, person or employee.
	 *
	 * @return void
	 */
	public function testDefaultsAreEmpty(): void {
		$run = new CostRateRun();

		self::assertNull(actual: $run->service);
		self::assertSame(expected: '', actual: $run->period);
		self::assertSame(expected: [], actual: $run->additions);
		self::assertSame(expected: '', actual: $run->personId);
		self::assertSame(expected: [], actual: $run->employee);
	}//end testDefaultsAreEmpty()

	/**
	 * Assigned values are kept.
	 *
	 * @return void
	 */
	public function testKeepsAssignedValues(): void {
		$run = new CostRateRun();
		$run->period = '2026-03';
		$run->personId = 'p-1';
		$run->employee = ['id' => 'e-1'];

		self::assertSame(expected: '2026-03', actual: $run->period);
		self::assertSame(expected: 'p-1', actual: $run->personId);
		self::assertSame(expected: ['id' => 'e-1'], actual: $run->employee);
	}//end testKeepsAssignedValues()
}//end class
