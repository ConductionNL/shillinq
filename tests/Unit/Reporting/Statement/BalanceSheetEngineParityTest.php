<?php

/**
 * The engine's balance sheet gives the old code's figures for the Van Dijk books.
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
 * Compares the engine render of `statement-balance-sheet` with the old code's golden file.
 *
 * The engine side is the json render of the template over the Van Dijk books on a
 * Nextcloud with OpenRegister, kept in ENGINE. `tests/parity/balance-sheet-engine.py`
 * seeds the books, renders the template and rewrites that file.
 *
 * Both sides are checked-in files, so this test cannot fail when the template
 * changes: only a new run of that script on a live stack shows it. The
 * template's own shape is held by BalanceSheetTemplatePeriodTest.
 *
 * @spec openspec/changes/balance-sheet-on-the-engine/tasks.md#task-5
 */
class BalanceSheetEngineParityTest extends TestCase {

	/**
	 * The engine's json render of the template for the Van Dijk books as of 30 September 2026.
	 */
	public const ENGINE = __DIR__ . '/../../golden/balance-sheet-van-dijk-2026-09-30.engine.json';

	/**
	 * The old code's balance sheet for the same books, pinned before that code was removed.
	 */
	public const GOLDEN = __DIR__ . '/../../golden/balance-sheet-van-dijk-2026-09-30.json';

	/**
	 * Every account row of a part has the same amount in the engine render.
	 *
	 * @return void
	 */
	public function testEveryAccountRowMatches(): void {
		$old    = $this->old();
		$engine = $this->engine();

		foreach (['assets', 'liabilities', 'equity'] as $part) {
			$expected = [];
			foreach ($old[$part] as $row) {
				if ($row['accountNumber'] !== null) {
					$expected[$row['accountNumber']] = (float)$row['amount'];
				}
			}

			self::assertSame(expected: $expected, actual: $this->accountRows(groups: $engine[$part]), message: $part);
		}

	}//end testEveryAccountRowMatches()

	/**
	 * The totals, the result lines and the balance check match the old code.
	 *
	 * @return void
	 */
	public function testTotalsAndResultsMatch(): void {
		$old    = $this->old();
		$engine = $this->engine();

		$assets      = $this->total(groups: $engine['assets']);
		$liabilities = $this->total(groups: $engine['liabilities']);
		$earlier     = (float)$engine['result-earlier'][0]['value'];
		$running     = (float)$engine['result-running'][0]['value'];
		$equity      = ($this->total(groups: $engine['equity']) + $earlier + $running);

		self::assertSame(expected: (float)$old['totals']['assets'], actual: $assets);
		self::assertSame(expected: (float)$old['totals']['liabilities'], actual: $liabilities);
		self::assertSame(expected: (float)$old['totals']['equity'], actual: $equity);
		self::assertSame(expected: (float)$old['totals']['liabilitiesAndEquity'], actual: ($liabilities + $equity));
		self::assertSame(expected: (float)$old['totals']['difference'], actual: ($assets - $liabilities - $equity));
		self::assertSame(expected: $this->resultLine(old: $old, label: 'Resultaat lopend boekjaar'), actual: $running);
		self::assertSame(expected: $this->resultLine(old: $old, label: 'Resultaat voorgaande boekjaren'), actual: $earlier);

	}//end testTotalsAndResultsMatch()

	/**
	 * No account of the fixture lands in the unclassified section: its chart is fully typed.
	 *
	 * @return void
	 */
	public function testATypedChartHasNoUnclassifiedRows(): void {
		self::assertSame(expected: [], actual: $this->engine()['unclassified']);

	}//end testATypedChartHasNoUnclassifiedRows()

	/**
	 * The old code's golden file.
	 *
	 * @return array<string, mixed>
	 */
	private function old(): array {
		return json_decode((string)file_get_contents(self::GOLDEN), true, 512, JSON_THROW_ON_ERROR);

	}//end old()

	/**
	 * The engine render's groups per section key.
	 *
	 * @return array<string, array<int, array<string, mixed>>>
	 */
	private function engine(): array {
		$render   = json_decode((string)file_get_contents(self::ENGINE), true, 512, JSON_THROW_ON_ERROR);
		$sections = [];
		foreach ($render['sections'] as $section) {
			$sections[$section['key']] = $section['groups'];
		}

		return $sections;

	}//end engine()

	/**
	 * The account rows of a rolled-up section: the leaves, by account number.
	 *
	 * @param array<int, array<string, mixed>> $groups The section's groups.
	 *
	 * @return array<string, float>
	 */
	private function accountRows(array $groups): array {
		$rows = [];
		foreach ($groups as $group) {
			if ($group['key'] !== 'Total') {
				$rows[(string)$group['key']] = (float)$group['value'];
			}
		}

		return $rows;

	}//end accountRows()

	/**
	 * The total row of a rolled-up section, 0 when it has none.
	 *
	 * @param array<int, array<string, mixed>> $groups The section's groups.
	 *
	 * @return float
	 */
	private function total(array $groups): float {
		foreach ($groups as $group) {
			if ($group['key'] === 'Total') {
				return (float)$group['value'];
			}
		}

		return 0.0;

	}//end total()

	/**
	 * The amount of an equity result line of the old code, 0 when the old code left it out.
	 *
	 * @param array<string, mixed> $old   The old code's balance sheet.
	 * @param string               $label The line's label.
	 *
	 * @return float
	 */
	private function resultLine(array $old, string $label): float {
		foreach ($old['equity'] as $row) {
			if ($row['label'] === $label) {
				return (float)$row['amount'];
			}
		}

		return 0.0;

	}//end resultLine()
}//end class
