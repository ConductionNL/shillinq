<?php

/**
 * BudgetPostCheckTest — the register, budget and task field code are kept as given.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Lifecycle
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Lifecycle;

use OCA\Shillinq\Lifecycle\BudgetPostCheck;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Lifecycle\BudgetPostCheck.
 */
#[CoversClass(BudgetPostCheck::class)]
final class BudgetPostCheckTest extends TestCase {

	/**
	 * The constructed register, budget id and task field code are kept unchanged.
	 *
	 * @return void
	 */
	public function testKeepsTheRegisterBudgetAndTaskFieldCode(): void {
		$check = new BudgetPostCheck(register: 'books', budgetId: 'bud-1', taskFieldCode: '4.1');

		self::assertSame(expected: 'books', actual: $check->register);
		self::assertSame(expected: 'bud-1', actual: $check->budgetId);
		self::assertSame(expected: '4.1', actual: $check->taskFieldCode);
	}//end testKeepsTheRegisterBudgetAndTaskFieldCode()
}//end class
