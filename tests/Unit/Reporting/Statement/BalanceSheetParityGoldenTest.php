<?php

/**
 * The balance sheet figures the old code gives for the Van Dijk books.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Reporting\Statement
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/balance-sheet-on-the-engine/tasks.md#task-5
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Reporting\Statement;

use PHPUnit\Framework\TestCase;

/**
 * Pins the old balance sheet's figures as a golden file.
 *
 * The parity test compares the engine render of `statement-balance-sheet` with this file,
 * so the figures stay available after the old code is removed.
 *
 * @spec openspec/changes/balance-sheet-on-the-engine/tasks.md#task-5
 */
class BalanceSheetParityGoldenTest extends TestCase {

	/**
	 * The golden file of the old code's balance sheet.
	 */
	public const GOLDEN = __DIR__ . '/../../golden/balance-sheet-van-dijk-2026-09-30.json';

	/**
	 * The old code's balance sheet as of 30 September 2026 equals the golden file.
	 *
	 * @return void
	 */
	public function testTheOldBalanceSheetMatchesTheGolden(): void {
		$sheet = VanDijkLedger::calculator($this, VanDijkLedger::rows())
			->balancesAsOf(administrationId: VanDijkLedger::ADM, asOf: '2026-09-30');

		if (getenv('UPDATE_GOLDEN') === '1') {
			file_put_contents(self::GOLDEN, json_encode($sheet, (JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION)) . "\n");
		}

		$golden = json_decode((string)file_get_contents(self::GOLDEN), true, 512, JSON_THROW_ON_ERROR);
		self::assertEquals(expected: $golden, actual: $sheet);

	}//end testTheOldBalanceSheetMatchesTheGolden()
}//end class
