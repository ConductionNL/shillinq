<?php

/**
 * The cash flow statement's summary, cash and totals blocks, read from the engine's document.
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
 * Builds the `summary`, `cash` and `totals` blocks the cash flow route answers
 * today from the sections of the `statement-cash-flow-statement` template:
 * the grouped sections operating, investing, financing and unclassified, and
 * the metrics cashChange, difference and openingCash. The blocks keep the
 * keys and labels CashFlowCalculator wrote, so the screen reads them unchanged.
 *
 * @spec openspec/changes/cash-flow-statement-template/specs/bookkeeping-financial-statements/spec.md#requirement-the-cash-flow-statement-is-a-report-template-on-the-engine-req-rcf-005
 */
final class CashFlowEngineFigures {

	/**
	 * The line carrying the period result.
	 */
	public const RESULT_LABEL = 'Resultaat';

	/**
	 * The line carrying the depreciation added back.
	 */
	public const DEPRECIATION_LABEL = 'Afschrijvingen';

	/**
	 * The section of balance accounts without a category.
	 */
	public const UNCLASSIFIED_LABEL = 'Niet ingedeeld';

	/**
	 * The label of each grouped section, in the order the summary lists them.
	 *
	 * @var array<string, string>
	 */
	public const SECTION_LABELS = [
		'operating' => 'Kasstroom uit operationele activiteiten',
		'investing' => 'Kasstroom uit investeringsactiviteiten',
		'financing' => 'Kasstroom uit financieringsactiviteiten',
		'unclassified' => self::UNCLASSIFIED_LABEL,
	];

	/**
	 * The summary line carrying the change in cash.
	 */
	public const CASH_CHANGE_LABEL = 'Mutatie liquide middelen';

	/**
	 * The three blocks.
	 *
	 * @param EngineReportDocument $document The engine's document of the template.
	 *
	 * @return array{summary: array<int, array{label: string, amount: float}>, cash: array<string, float>, totals: array<string, float>}
	 *
	 * @spec openspec/changes/cash-flow-statement-template/specs/bookkeeping-financial-statements/spec.md#requirement-the-cash-flow-statement-is-a-report-template-on-the-engine-req-rcf-005
	 */
	public function blocks(EngineReportDocument $document): array {
		$totals = [];
		foreach (array_keys(self::SECTION_LABELS) as $name) {
			$totals[$name] = self::round(value: array_sum(array_column($document->groups(key: $name), 'value')));
		}

		// The result and the depreciation are metric sections, and both belong to the operating activities.
		$totals['operating'] = self::round(
			value: ($totals['operating'] + (float)$document->metric(key: 'result') + (float)$document->metric(key: 'depreciation'))
		);

		$change     = self::round(value: (float)$document->metric(key: 'cashChange'));
		$difference = self::round(value: (float)$document->metric(key: 'difference'));
		$opening    = self::round(value: (float)$document->metric(key: 'openingCash'));
		$explained  = self::round(value: array_sum($totals));

		$summary = [];
		foreach (self::SECTION_LABELS as $name => $label) {
			if ($name !== 'unclassified' || $document->groups(key: $name) !== []) {
				$summary[] = ['label' => $label, 'amount' => $totals[$name]];
			}
		}

		$summary[] = ['label' => self::CASH_CHANGE_LABEL, 'amount' => $change];
		if ($difference !== 0.0) {
			$summary[] = ['label' => 'Verschil', 'amount' => $difference];
		}

		return [
			'summary' => $summary,
			'cash' => ['opening' => $opening, 'change' => $change, 'closing' => self::round(value: ($opening + $change))],
			'totals' => $totals + ['netCashFlow' => $explained, 'cashChange' => $change, 'difference' => $difference],
		];
	}//end blocks()

	/**
	 * An amount to the cent, with minus zero as zero.
	 *
	 * @param float $value The amount.
	 *
	 * @return float
	 */
	private static function round(float $value): float {
		$rounded = round($value, 2);
		if (abs($rounded) < 0.005) {
			return 0.0;
		}

		return $rounded;
	}//end round()
}//end class
