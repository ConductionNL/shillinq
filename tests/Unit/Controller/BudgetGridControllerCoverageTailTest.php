<?php

/**
 * Coverage tail tests for BudgetGridController.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Controller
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

namespace OCA\Shillinq\Tests\Unit\Controller;

use OCA\Shillinq\Controller\BudgetGridController;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * A ledger group key absent from the BvA context has no account leaf rows.
 */
#[CoversClass(\OCA\Shillinq\Controller\BudgetGridController::class)]
#[UsesClass(\OCA\Shillinq\Controller\BudgetGridRun::class)]
final class BudgetGridControllerCoverageTailTest extends TestCase {

	/**
	 * A ledger group key absent from the BvA context has no account leaf rows.
	 *
	 * @return void
	 */
	public function testUnknownLedgerGroupHasNoLeafRows(): void {
		$subject = (new ReflectionClass(BudgetGridController::class))->newInstanceWithoutConstructor();
		$method  = new ReflectionMethod($subject, 'buildAccountLeafRows');
		$run = new \OCA\Shillinq\Controller\BudgetGridRun([
			'columns' => [],
			'rowTree' => [],
			'bvaContext' => ['ledgerGroupKeyToIndex' => ['known' => 0]],
			'budgetLinesByFiscalYear' => [],
			'accountTypeByNumber' => [],
			'accountByNumber' => [],
		]);
		$this->assertSame([], $method->invoke($subject, $run, 'unknown'));
	}
}
