<?php

/**
 * BudgetProjectionRunTest — the months and context are kept as given.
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

use OCA\Shillinq\Service\BudgetProjectionRun;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Service\BudgetProjectionRun.
 */
#[CoversClass(BudgetProjectionRun::class)]
final class BudgetProjectionRunTest extends TestCase {

	/**
	 * The constructed months and context are kept unchanged.
	 *
	 * @return void
	 */
	public function testKeepsTheMonthsAndContext(): void {
		$run = new BudgetProjectionRun(months: ['2026-01', '2026-02'], context: ['administrationId' => 'adm-1']);

		self::assertSame(expected: ['2026-01', '2026-02'], actual: $run->months);
		self::assertSame(expected: ['administrationId' => 'adm-1'], actual: $run->context);
	}//end testKeepsTheMonthsAndContext()
}//end class
