<?php

/**
 * The financial dashboard figures read from renders of its report template.
 *
 * @category Service
 * @package  OCA\Shillinq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/financial-dashboard-report-template/specs/financial-dashboard-graphs/spec.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service;

/**
 * Turns json renders of the `financial-dashboard` template into the dashboard's figures.
 *
 * Turnover is the credit cell minus the debit cell of the `ledgerByClass` row
 * `revenue`, costs the debit cell minus the credit cell of the row `expenses`,
 * margin turnover minus costs, margin % the margin over turnover (none without
 * turnover). Cash in is the `debit` group of `cashMovements`,
 * cash out its `credit` group. Amounts are rounded once, to cents.
 *
 * @spec openspec/changes/financial-dashboard-report-template/specs/financial-dashboard-graphs/spec.md
 */
class FinancialDashboardTemplateFigures {

	/**
	 * The figures of one render.
	 *
	 * @param array<string, mixed> $render The engine's json render of the template for one period.
	 *
	 * @return array{revenue: float, costs: float, margin: float, marginPct: float|null, cashIn: float, cashOut: float, cashNet: float}
	 *
	 * @spec openspec/changes/financial-dashboard-report-template/specs/financial-dashboard-graphs/spec.md
	 */
	public function figures(array $render): array {
		$sections = self::sections(render: $render);

		$ledger = self::cells(section: ($sections['ledgerByClass'] ?? []));
		$cash = self::groups(section: ($sections['cashMovements'] ?? []));

		// Margin and net come from the rounded figures, so the shown figures add up.
		$revenue = round((($ledger['revenue']['credit'] ?? 0.0) - ($ledger['revenue']['debit'] ?? 0.0)), 2);
		$costs = round((($ledger['expenses']['debit'] ?? 0.0) - ($ledger['expenses']['credit'] ?? 0.0)), 2);
		$cashIn = round(($cash['debit'] ?? 0.0), 2);
		$cashOut = round(($cash['credit'] ?? 0.0), 2);

		$margin = round(($revenue - $costs), 2);
		$marginPct = null;
		if ($revenue > 0) {
			$marginPct = round((($margin / $revenue) * 100), 2);
		}

		return [
			'revenue'   => $revenue,
			'costs'     => $costs,
			'margin'    => $margin,
			'marginPct' => $marginPct,
			'cashIn'    => $cashIn,
			'cashOut'   => $cashOut,
			'cashNet'   => round(($cashIn - $cashOut), 2),
		];
	}//end figures()

	/**
	 * The monthly series from one render per month.
	 *
	 * @param array<string, array<string, mixed>> $renders The renders, keyed by month (`YYYY-MM`), in order.
	 *
	 * @return array<string, list<mixed>>
	 *
	 * @spec openspec/changes/financial-dashboard-report-template/specs/financial-dashboard-graphs/spec.md
	 */
	public function series(array $renders): array {
		$series = ['months' => [], 'revenue' => [], 'costs' => [], 'margin' => [], 'marginPct' => [], 'cashIn' => [], 'cashOut' => [], 'cashNet' => []];
		foreach ($renders as $month => $render) {
			$series['months'][] = (string)$month;
			foreach ($this->figures(render: $render) as $key => $value) {
				$series[$key][] = $value;
			}
		}

		return $series;
	}//end series()

	/**
	 * The point-in-time figures: open debtors, open creditors and the all-time cash position.
	 *
	 * @param array<string, mixed> $dashboard   A render of the financial-dashboard template (its cashPosition section).
	 * @param array<string, mixed> $receivables A render of the financial-open-receivables template.
	 * @param array<string, mixed> $payables    A render of the financial-open-payables template.
	 * @param array<string, mixed> $invoices    A render of the financial-open-supplier-invoices template (amounts in euro cents).
	 *
	 * @return array{openDebtors: array{count: int, amount: float}, openCreditors: array{count: int, amount: float}, cashPosition: float}
	 *
	 * @spec openspec/changes/financial-dashboard-report-template/specs/financial-dashboard-graphs/spec.md
	 */
	public function pointInTime(array $dashboard, array $receivables, array $payables, array $invoices = []): array {
		$transactions = self::openItems(render: $payables);
		$approved = self::openItems(render: $invoices);

		return [
			'openDebtors'   => self::openItems(render: $receivables),
			'openCreditors' => [
				'count'  => ($transactions['count'] + $approved['count']),
				'amount' => round(($transactions['amount'] + ($approved['amount'] / 100)), 2),
			],
			'cashPosition'  => $this->cashPosition(render: $dashboard),
		];
	}//end pointInTime()

	/**
	 * The all-time cash position of a dashboard render: its cashPosition section's debit minus credit.
	 *
	 * @param array<string, mixed> $render A render of a financial dashboard template.
	 *
	 * @return float
	 *
	 * @spec openspec/changes/financial-dashboard-report-template/specs/financial-dashboard-graphs/spec.md
	 */
	public function cashPosition(array $render): float {
		$cash = self::groups(section: (self::sections(render: $render)['cashPosition'] ?? []));

		return round((($cash['debit'] ?? 0.0) - ($cash['credit'] ?? 0.0)), 2);
	}//end cashPosition()

	/**
	 * The receivables figure of the dashboard widgets, from a render of the
	 * `financial-widget-receivables` template: the open invoices counted and
	 * summed, and the overdue part of them.
	 *
	 * @param array<string, mixed> $render The render.
	 *
	 * @return array{count: int, amount: float, overdueCount: int, overdueAmount: float}
	 *
	 * @spec openspec/changes/financial-dashboard-report-template/specs/financial-dashboard-graphs/spec.md
	 */
	public function receivables(array $render): array {
		$open     = self::openItems(render: $render);
		$sections = self::sections(render: $render);

		return [
			'count'         => $open['count'],
			'amount'        => $open['amount'],
			'overdueCount'  => (int)round(array_sum(self::groups(section: ($sections['overdueCount'] ?? [])))),
			'overdueAmount' => round(array_sum(self::groups(section: ($sections['overdueAmount'] ?? []))), 2),
		];
	}//end receivables()

	/**
	 * The count and amount of an open-items render: the sums of its openCount and openAmount groups.
	 *
	 * @param array<string, mixed> $render The render.
	 *
	 * @return array{count: int, amount: float}
	 */
	private static function openItems(array $render): array {
		$sections = self::sections(render: $render);

		return [
			'count'  => (int)round(array_sum(self::groups(section: ($sections['openCount'] ?? [])))),
			'amount' => round(array_sum(self::groups(section: ($sections['openAmount'] ?? []))), 2),
		];
	}//end openItems()

	/**
	 * The sections of a render, by key.
	 *
	 * @param array<string, mixed> $render The render.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function sections(array $render): array {
		$sections = [];
		foreach (($render['sections'] ?? []) as $section) {
			if (is_array($section) === true && isset($section['key']) === true) {
				$sections[(string)$section['key']] = $section;
			}
		}

		return $sections;
	}//end sections()

	/**
	 * A split grouped section's cells, by row then column, from its table.
	 *
	 * @param array<string, mixed> $section The section.
	 *
	 * @return array<string, array<string, float>>
	 */
	private static function cells(array $section): array {
		$columns = ($section['table']['columns'] ?? []);
		$cells = [];
		foreach (($section['table']['rows'] ?? []) as $row) {
			if (is_array($row) === false || $row === []) {
				continue;
			}

			$key = (string)$row[0];
			foreach (array_slice($columns, 1) as $i => $column) {
				$cells[$key][(string)$column] = (float)($row[($i + 1)] ?? 0);
			}
		}

		return $cells;
	}//end cells()

	/**
	 * A grouped section's values, by group.
	 *
	 * @param array<string, mixed> $section The section.
	 *
	 * @return array<string, float>
	 */
	private static function groups(array $section): array {
		$groups = [];
		foreach (($section['groups'] ?? []) as $group) {
			if (is_array($group) === true && isset($group['key']) === true) {
				$groups[(string)$group['key']] = (float)($group['value'] ?? 0);
			}
		}

		return $groups;
	}//end groups()
}//end class
