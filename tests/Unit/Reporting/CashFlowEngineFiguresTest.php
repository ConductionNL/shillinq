<?php

/**
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Reporting;

use OCA\Shillinq\Reporting\CashFlowCalculator;
use OCA\Shillinq\Reporting\CashFlowEngineFigures;
use OCA\Shillinq\Reporting\EngineReportDocument;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The summary, cash and totals blocks come from the template's sections.
 */
#[CoversClass(CashFlowEngineFigures::class)]
#[UsesClass(EngineReportDocument::class)]
final class CashFlowEngineFiguresTest extends TestCase {

	/**
	 * An engine document with the template's sections.
	 *
	 * @param array<string, mixed> $metrics The metric values by key.
	 * @param array<string, array> $groups  The groups by section key.
	 *
	 * @return EngineReportDocument
	 */
	private static function document(array $metrics, array $groups): EngineReportDocument {
		$sections = [];
		foreach ($groups as $key => $rows) {
			$sections[] = ['key' => $key, 'type' => 'grouped', 'groups' => $rows];
		}

		foreach ($metrics as $key => $value) {
			$sections[] = ['key' => $key, 'type' => 'metric', 'metric' => ['value' => $value]];
		}

		return EngineReportDocument::fromJson(json: (string)json_encode(['version' => 1, 'sections' => $sections]));
	}//end document()

	/**
	 * Balanced figures: section totals, the cash change and the closing cash, no difference line.
	 *
	 * @return void
	 */
	public function testBalancedFiguresGiveTheThreeBlocks(): void {
		$document = self::document(
			metrics: ['cashChange' => 700.0, 'difference' => 0.0, 'openingCash' => 1000.0],
			groups: [
				'operating' => [['key' => 'result', 'value' => 900.0], ['key' => 'receivables', 'value' => -100.0]],
				'investing' => [['key' => 'equipment', 'value' => -300.0]],
				'financing' => [['key' => 'loan', 'value' => 200.0]],
				'unclassified' => [],
			]
		);

		$blocks = (new CashFlowEngineFigures())->blocks(document: $document);

		$labels = array_column($blocks['summary'], 'label');
		self::assertSame(expected: [800.0, -300.0, 200.0, 700.0], actual: array_column($blocks['summary'], 'amount'));
		self::assertNotContains(needle: 'Verschil', haystack: $labels);
		self::assertNotContains(needle: CashFlowCalculator::UNCLASSIFIED_LABEL, haystack: $labels);
		self::assertSame(expected: ['opening' => 1000.0, 'change' => 700.0, 'closing' => 1700.0], actual: $blocks['cash']);
		self::assertSame(expected: 700.0, actual: $blocks['totals']['netCashFlow']);
		self::assertSame(expected: 0.0, actual: $blocks['totals']['unclassified']);
	}//end testBalancedFiguresGiveTheThreeBlocks()

	/**
	 * The result and the depreciation are metric sections of the template and count as operating.
	 *
	 * @return void
	 */
	public function testTheResultAndTheDepreciationCountAsOperating(): void {
		$document = self::document(
			metrics: ['result' => 900.0, 'depreciation' => 6000.0, 'cashChange' => 6800.0, 'difference' => 0.0, 'openingCash' => 0.0],
			groups: ['operating' => [['key' => 'receivables', 'value' => -100.0]], 'investing' => [], 'financing' => [], 'unclassified' => []]
		);

		$blocks = (new CashFlowEngineFigures())->blocks(document: $document);

		self::assertSame(expected: 6800.0, actual: $blocks['totals']['operating']);
		self::assertSame(expected: 6800.0, actual: $blocks['summary'][0]['amount']);
		self::assertSame(expected: 6800.0, actual: $blocks['totals']['netCashFlow']);
	}//end testTheResultAndTheDepreciationCountAsOperating()

	/**
	 * Unclassified lines and a difference both show in the summary, with the old labels.
	 *
	 * @return void
	 */
	public function testUnclassifiedLinesAndADifferenceAreListed(): void {
		$document = self::document(
			metrics: ['cashChange' => 50.0, 'difference' => 10.0, 'openingCash' => 0.0],
			groups: ['operating' => [['key' => 'result', 'value' => 30.0]], 'unclassified' => [['key' => 'misc', 'value' => 10.0]]]
		);

		$blocks = (new CashFlowEngineFigures())->blocks(document: $document);

		self::assertSame(expected: CashFlowCalculator::SECTION_LABELS, actual: CashFlowEngineFigures::SECTION_LABELS);
		self::assertSame(expected: CashFlowCalculator::CASH_CHANGE_LABEL, actual: CashFlowEngineFigures::CASH_CHANGE_LABEL);
		self::assertContains(needle: ['label' => CashFlowCalculator::UNCLASSIFIED_LABEL, 'amount' => 10.0], haystack: $blocks['summary']);
		self::assertSame(expected: ['label' => 'Verschil', 'amount' => 10.0], actual: end($blocks['summary']));
		self::assertSame(expected: 10.0, actual: $blocks['totals']['difference']);
	}//end testUnclassifiedLinesAndADifferenceAreListed()
}//end class
