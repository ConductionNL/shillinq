<?php

/**
 * BudgetScenarioRunTest — the budget scenario run keeps its index, recurring map and year.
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

use OCA\Shillinq\Service\BudgetScenarioRun;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Service\BudgetScenarioRun.
 */
#[CoversClass(BudgetScenarioRun::class)]
final class BudgetScenarioRunTest extends TestCase {

	/**
	 * The index, recurring map and fiscal year passed in are kept as given.
	 *
	 * @return void
	 */
	public function testConstructedValuesAreKept(): void {
		$run = new BudgetScenarioRun(
			index: ['4000' => ['amount' => 10]],
			recurringByRecurId: ['r-1' => ['interval' => 'monthly']],
			fiscalYear: 2027
		);

		self::assertSame(expected: ['4000' => ['amount' => 10]], actual: $run->index);
		self::assertSame(expected: ['r-1' => ['interval' => 'monthly']], actual: $run->recurringByRecurId);
		self::assertSame(expected: 2027, actual: $run->fiscalYear);
	}//end testConstructedValuesAreKept()
}//end class
