<?php

/**
 * Unit tests for FinancialDashboardTemplateFigures.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/financial-dashboard-report-template/specs/financial-dashboard-graphs/spec.md
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\Shillinq\Service\FinancialDashboardTemplateFigures;
use PHPUnit\Framework\TestCase;

/**
 * Reads turnover, costs, margin and cash from renders shaped as the engine answers them.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
final class FinancialDashboardTemplateFiguresTest extends TestCase {

	/**
	 * A render of the template, shaped as the engine's json output.
	 *
	 * @param list<list<mixed>> $ledgerRows The ledgerByClass table rows: type, credit, debit, total.
	 * @param float             $cashIn     The cashMovements debit group.
	 * @param float             $cashOut    The cashMovements credit group.
	 *
	 * @return array<string, mixed>
	 */
	private static function render(array $ledgerRows, float $cashIn, float $cashOut): array {
		return [
			'sections' => [
				[
					'key'   => 'ledgerByClass',
					'type'  => 'grouped',
					'table' => ['columns' => ['accountRef.accountType', 'credit', 'debit', 'Total'], 'rows' => $ledgerRows],
				],
				[
					'key'    => 'cashMovements',
					'type'   => 'grouped',
					'groups' => [['key' => 'debit', 'value' => $cashIn], ['key' => 'credit', 'value' => $cashOut]],
				],
			],
		];
	}//end render()

	/**
	 * Turnover is credit minus debit on revenue, costs debit minus credit on expenses.
	 *
	 * @return void
	 */
	public function testFiguresComeFromTheLedgerAndCashSections(): void {
		$render = self::render(
			[['revenue', 1000, 40, 1040], ['expenses', 10, 310.005, 320.005], ['assets', 0, 500, 500], ['Total', 1010, 850.005, null]],
			500,
			120.5
		);

		$figures = (new FinancialDashboardTemplateFigures())->figures($render);

		self::assertSame(960.0, $figures['revenue']);
		self::assertSame(300.01, $figures['costs']);
		self::assertSame(659.99, $figures['margin']);
		self::assertSame(68.75, $figures['marginPct']);
		self::assertSame(500.0, $figures['cashIn']);
		self::assertSame(120.5, $figures['cashOut']);
		self::assertSame(379.5, $figures['cashNet']);
	}//end testFiguresComeFromTheLedgerAndCashSections()

	/**
	 * A render without rows or sections gives zeros, not an error.
	 *
	 * @return void
	 */
	public function testAnEmptyRenderGivesZeros(): void {
		$figures = (new FinancialDashboardTemplateFigures())->figures(['sections' => []]);

		$zeros = ['revenue' => 0.0, 'costs' => 0.0, 'margin' => 0.0, 'marginPct' => null, 'cashIn' => 0.0, 'cashOut' => 0.0, 'cashNet' => 0.0];
		self::assertSame($zeros, $figures);
	}//end testAnEmptyRenderGivesZeros()

	/**
	 * One render per month becomes the dashboard's monthly series, in order.
	 *
	 * @return void
	 */
	public function testSeriesListsEveryMonthInOrder(): void {
		$series = (new FinancialDashboardTemplateFigures())->series(
			[
				'2026-03' => self::render([['expenses', 0, 750, 750]], 0, 750),
				'2026-04' => self::render([['revenue', 360, 0, 360]], 3060, 0),
			]
		);

		self::assertSame(['2026-03', '2026-04'], $series['months']);
		self::assertSame([0.0, 360.0], $series['revenue']);
		self::assertSame([750.0, 0.0], $series['costs']);
		self::assertSame([-750.0, 360.0], $series['margin']);
		self::assertSame([null, 100.0], $series['marginPct']);
		self::assertSame([0.0, 3060.0], $series['cashIn']);
		self::assertSame([750.0, 0.0], $series['cashOut']);
		self::assertSame([-750.0, 3060.0], $series['cashNet']);
	}//end testSeriesListsEveryMonthInOrder()
	/**
	 * Open debtors and creditors add their groups up, and the cash position is debit minus credit.
	 *
	 * @return void
	 */
	public function testPointInTimeFiguresAddUpTheOpenItemsAndTheCash(): void {
		$open = static fn (array $counts, array $amounts): array => [
			'sections' => [
				['key' => 'openCount', 'groups' => array_map(static fn ($k, $v): array => ['key' => $k, 'value' => $v], array_keys($counts), $counts)],
				['key' => 'openAmount', 'groups' => array_map(static fn ($k, $v): array => ['key' => $k, 'value' => $v], array_keys($amounts), $amounts)],
			],
		];
		$cash = [['key' => 'debit', 'value' => 2500.004], ['key' => 'credit', 'value' => 190]];
		$dashboard = ['sections' => [['key' => 'cashPosition', 'groups' => $cash]]];

		$figures = (new FinancialDashboardTemplateFigures())->pointInTime(
			dashboard: $dashboard,
			receivables: $open(['issued' => 8, 'overdue' => 2], ['issued' => 1905, 'overdue' => 3630]),
			payables: $open(['received' => 2], ['received' => 1452]),
			invoices: $open(['approved' => 1], ['approved' => 4840]),
		);

		self::assertSame(['count' => 10, 'amount' => 5535.0], $figures['openDebtors']);
		self::assertSame(['count' => 3, 'amount' => 1500.4], $figures['openCreditors'], 'the invoice total is in euro cents');
		self::assertSame(2310.0, $figures['cashPosition']);
	}//end testPointInTimeFiguresAddUpTheOpenItemsAndTheCash()

	/**
	 * Renders without the sections give zeros, not errors.
	 *
	 * @return void
	 */
	public function testPointInTimeFromEmptyRendersGivesZeros(): void {
		$figures = (new FinancialDashboardTemplateFigures())->pointInTime(dashboard: [], receivables: [], payables: []);

		self::assertSame(['count' => 0, 'amount' => 0.0], $figures['openDebtors']);
		self::assertSame(0.0, $figures['cashPosition']);
	}//end testPointInTimeFromEmptyRendersGivesZeros()

	/**
	 * The widget receivables add up the open and the overdue groups of one render.
	 *
	 * @return void
	 */
	public function testWidgetReceivablesAddUpTheOpenAndTheOverdueGroups(): void {
		$groups = static fn (array $values): array => array_map(static fn ($k, $v): array => ['key' => $k, 'value' => $v], array_keys($values), $values);
		$render = [
			'sections' => [
				['key' => 'openCount', 'groups' => $groups(['issued' => 8, 'overdue' => 2])],
				['key' => 'openAmount', 'groups' => $groups(['issued' => 1905.004, 'overdue' => 3630])],
				['key' => 'overdueCount', 'groups' => $groups(['issued' => 1, 'overdue' => 2])],
				['key' => 'overdueAmount', 'groups' => $groups(['issued' => 120.5, 'overdue' => 3630])],
			],
		];

		$figures = (new FinancialDashboardTemplateFigures())->receivables($render);

		self::assertSame(['count' => 10, 'amount' => 5535.0, 'overdueCount' => 3, 'overdueAmount' => 3750.5], $figures);
	}//end testWidgetReceivablesAddUpTheOpenAndTheOverdueGroups()

	/**
	 * A render without the sections gives zero receivables.
	 *
	 * @return void
	 */
	public function testWidgetReceivablesFromAnEmptyRenderAreZero(): void {
		$figures = (new FinancialDashboardTemplateFigures())->receivables(['sections' => []]);

		self::assertSame(['count' => 0, 'amount' => 0.0, 'overdueCount' => 0, 'overdueAmount' => 0.0], $figures);
	}//end testWidgetReceivablesFromAnEmptyRenderAreZero()
}//end class
