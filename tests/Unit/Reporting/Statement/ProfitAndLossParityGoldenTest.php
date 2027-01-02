<?php

/**
 * Golden output of the old profit and loss code on the Van Dijk books.
 *
 * @category Tests
 * @package  OCA\Shillinq\Tests\Unit\Reporting\Statement
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/profit-and-loss-on-the-engine/specs/bookkeeping-financial-statements/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Reporting\Statement;

use PHPUnit\Framework\TestCase;

/**
 * Pins what StatementCalculator::resultsBetween answers for the Van Dijk books over the first three
 * quarters of 2026, so the engine's render of the template can be compared with it
 * (ProfitAndLossEngineParityTest). Run with UPDATE_GOLDEN=1 to rewrite the golden file.
 *
 * @spec openspec/changes/profit-and-loss-on-the-engine/specs/bookkeeping-financial-statements/spec.md
 */
class ProfitAndLossParityGoldenTest extends TestCase {

	/**
	 * The golden file of the old code's output.
	 */
	public const GOLDEN = __DIR__ . '/../../golden/profit-and-loss-van-dijk-2026-01-01-2026-09-30.json';

	/**
	 * The old profit and loss statement gives the figures in the golden file.
	 *
	 * @return void
	 */
	public function testTheOldProfitAndLossMatchesTheGolden(): void {
		$statement = VanDijkLedger::calculator($this, VanDijkLedger::rows())
			->resultsBetween(administrationId: VanDijkLedger::ADM, from: '2026-01-01', to: '2026-09-30');

		if (getenv('UPDATE_GOLDEN') === '1') {
			file_put_contents(self::GOLDEN, json_encode($statement, (JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION)) . "\n");
		}

		$golden = json_decode((string)file_get_contents(self::GOLDEN), true, 512, JSON_THROW_ON_ERROR);
		self::assertEquals(expected: $golden, actual: $statement);

	}//end testTheOldProfitAndLossMatchesTheGolden()
}//end class
