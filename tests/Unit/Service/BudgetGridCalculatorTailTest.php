<?php

/**
 * Unit tests for BudgetGridCalculator's formula and subtree edge cases.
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

use OCA\Shillinq\Service\BudgetGridCalculator;
use OCA\Shillinq\Service\BudgetVsActualsCalculator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * A formula whose first term is empty (a leading form feed survives trim()
 * but counts as whitespace to the operator split) is unresolved; a subtree
 * child index that names no entry is skipped rather than fatal.
 */
#[CoversClass(\OCA\Shillinq\Service\BudgetGridCalculator::class)]
#[UsesClass(\OCA\Shillinq\Service\BudgetVsActualsCalculator::class)]
#[UsesClass(\OCA\Shillinq\Service\BudgetGridCellRun::class)]
#[UsesClass(\OCA\Shillinq\Service\BudgetMonthFields::class)]
#[UsesClass(\OCA\Shillinq\Service\LedgerGroupEntryKey::class)]
final class BudgetGridCalculatorTailTest extends TestCase {

	/**
	 * The calculator.
	 *
	 * @return BudgetGridCalculator
	 */
	private function calculator(): BudgetGridCalculator {
		return new BudgetGridCalculator(new BudgetVsActualsCalculator());
	}//end calculator()

	/**
	 * An empty leading term makes the whole chain null, while the same chain without it resolves.
	 *
	 * @return void
	 */
	public function testAnEmptyLeadingTermIsUnresolved(): void {
		$result = $this->calculator()->evaluateComputedRows(
			[
				['code' => 'bad', 'label' => 'Bad', 'formula' => "\f+ omzet"],
				['code' => 'good', 'label' => 'Good', 'formula' => 'omzet - kosten'],
			],
			['omzet' => 1000, 'kosten' => 400]
		);

		$this->assertSame(['bad' => null, 'good' => 600], $result);
	}//end testAnEmptyLeadingTermIsUnresolved()

	/**
	 * A dangling child index is skipped; the type still resolves from the real child.
	 *
	 * @return void
	 */
	public function testADanglingChildIndexIsSkipped(): void {
		$line = ['ledgerGroupId' => 'lonen', 'month01Amount' => 300000];
		$context = [
			'actualsByAccountMonth' => ['4000' => ['2027-01' => 250000]],
			'ledgerGroupEntries' => [
				0 => ['id' => 'personeel', 'slug' => 'personeel', 'memberAccountNumbers' => []],
				1 => ['id' => 'lonen', 'slug' => 'lonen', 'memberAccountNumbers' => ['4000']],
			],
			'ledgerGroupKeyToIndex' => ['personeel' => 0, 'lonen' => 1],
			'ledgerGroupChildrenByIndex' => [0 => [7, 1]],
			'budgetLines' => [$line],
		];

		$result = $this->calculator()->evaluateColumn(
			'personeel',
			['monthKeys' => ['2027-01'], 'fiscalYears' => [2027]],
			true,
			['bvaContext' => $context, 'budgetLinesByFiscalYear' => [2027 => [$line]], 'accountTypeByNumber' => ['4000' => 'expenses']]
		);

		$this->assertSame(250000, $result['actual']);
		$this->assertSame(50000, $result['deviation']);
		$this->assertTrue($result['favorable']);
	}//end testADanglingChildIndexIsSkipped()
}//end class
