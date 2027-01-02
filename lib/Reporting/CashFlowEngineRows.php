<?php

/**
 * The cash flow statement's section rows, read from the engine's document.
 *
 * @category Reporting
 * @package  OCA\Shillinq\Reporting
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/cash-flow-statement-template/specs/bookkeeping-financial-statements/spec.md#requirement-the-cash-flow-statement-is-a-report-template-on-the-engine-req-rcf-005
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Reporting;

/**
 * Builds the `operating`, `investing`, `financing` and `unclassified` blocks
 * (rows and total) the cash flow route answers today, from the sections of the
 * `statement-cash-flow-statement` template. A grouped section is grouped by account
 * number, so each group is one account row; the result and the depreciation metrics
 * are the first rows of the operating block. The rows keep the keys CashFlowCalculator
 * wrote, including the `linesKey` the drill-down reads.
 *
 * @spec openspec/changes/cash-flow-statement-template/specs/bookkeeping-financial-statements/spec.md#requirement-the-cash-flow-statement-is-a-report-template-on-the-engine-req-rcf-005
 */
final class CashFlowEngineRows {

	private const SECTIONS = ['operating', 'investing', 'financing', 'unclassified'];

	/**
	 * The four section blocks.
	 *
	 * @param EngineReportDocument                 $document The engine's json document.
	 * @param array{from: string, to: string}      $range    The `from` and `to` days of the report.
	 * @param array<string, array<string, mixed>>  $accounts The chart of accounts records by account number.
	 *
	 * @return array<string, array{rows: list<array<string, mixed>>, total: float}> The blocks by section.
	 *
	 * @spec openspec/changes/cash-flow-statement-template/specs/bookkeeping-financial-statements/spec.md#requirement-the-cash-flow-statement-is-a-report-template-on-the-engine-req-rcf-005
	 */
	public function blocks(EngineReportDocument $document, array $range, array $accounts): array {
		$blocks = [];
		foreach (self::SECTIONS as $name) {
			$rows = $this->accountRows(groups: $document->groups(key: $name), range: $range, accounts: $accounts);
			if ($name === 'operating') {
				$rows = array_merge($this->movementRows(document: $document, range: $range), $rows);
			}

			$blocks[$name] = ['rows' => $rows, 'total' => self::round(value: array_sum(array_column($rows, 'amount')))];
		}

		return $blocks;
	}//end blocks()

	/**
	 * The result row, and the depreciation row when there is any.
	 *
	 * @param EngineReportDocument            $document The engine's json document.
	 * @param array{from: string, to: string} $range    The report range.
	 *
	 * @return list<array<string, mixed>> The movement rows.
	 */
	private function movementRows(EngineReportDocument $document, array $range): array {
		$result = (float)$document->metric(key: 'result');
		$rows   = [self::movementRow(label: CashFlowCalculator::RESULT_LABEL, amount: $result, scope: CashFlowCalculator::SCOPE_RESULT, range: $range)];

		$depreciation = (float)$document->metric(key: 'depreciation');
		if (abs($depreciation) >= 0.005) {
			$scope  = CashFlowCalculator::SCOPE_DEPRECIATION;
			$rows[] = self::movementRow(label: CashFlowCalculator::DEPRECIATION_LABEL, amount: $depreciation, scope: $scope, range: $range);
		}

		return $rows;
	}//end movementRows()

	/**
	 * One row per account group; an account that nets to nothing adds no row.
	 *
	 * @param list<array{key: string, value: float}> $groups   The section's groups.
	 * @param array{from: string, to: string}        $range    The report range.
	 * @param array<string, array<string, mixed>>    $accounts The chart of accounts records by account number.
	 *
	 * @return list<array<string, mixed>> The account rows.
	 */
	private function accountRows(array $groups, array $range, array $accounts): array {
		$rows = [];
		foreach ($groups as $group) {
			if (abs($group['value']) < 0.005) {
				continue;
			}

			$record = ($accounts[$group['key']] ?? []);
			$rows[] = [
				'accountNumber' => $group['key'],
				'accountId' => (string)($record['@self']['id'] ?? $record['id'] ?? ''),
				'label' => trim($group['key'] . ' ' . trim((string)($record['name'] ?? ''))),
				'amount' => self::round(value: $group['value']),
				'from' => $range['from'],
				'to' => $range['to'],
				'linesKey' => CashFlowCalculator::linesKey(scope: $group['key'], from: $range['from'], to: $range['to']),
			];
		}

		return $rows;
	}//end accountRows()

	/**
	 * A row that is a whole movement, not one account: the result or the depreciation.
	 *
	 * @param string                          $label  The row label.
	 * @param float                           $amount The amount.
	 * @param string                          $scope  The lines scope.
	 * @param array{from: string, to: string} $range  The report range.
	 *
	 * @return array<string, mixed> The row.
	 */
	private static function movementRow(string $label, float $amount, string $scope, array $range): array {
		return [
			'accountNumber' => null,
			'label' => $label,
			'amount' => self::round(value: $amount),
			'from' => $range['from'],
			'to' => $range['to'],
			'linesKey' => CashFlowCalculator::linesKey(scope: $scope, from: $range['from'], to: $range['to']),
		];
	}//end movementRow()

	/**
	 * Round to the cent; a value that rounds to nothing is zero, never minus zero.
	 *
	 * @param float $value The value.
	 *
	 * @return float The rounded value.
	 */
	private static function round(float $value): float {
		$rounded = round($value, 2);
		if (abs($rounded) < 0.005) {
			return 0.0;
		}

		return $rounded;
	}//end round()
}//end class
