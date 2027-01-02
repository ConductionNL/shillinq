<?php

/**
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Reporting;

use OCA\Shillinq\Reporting\CashFlowCalculator;
use OCA\Shillinq\Reporting\CashFlowEngineRows;
use OCA\Shillinq\Reporting\EngineReportDocument;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The section rows come from the template's sections, with the keys the old calculator wrote.
 */
#[CoversClass(CashFlowEngineRows::class)]
#[UsesClass(EngineReportDocument::class)]
#[UsesClass(CashFlowCalculator::class)]
final class CashFlowEngineRowsTest extends TestCase {

	private const RANGE = ['from' => '2026-01-01', 'to' => '2026-09-30'];

	/**
	 * An engine document with the given metrics and grouped sections.
	 *
	 * @param array<string, float> $metrics The metric values by key.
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
	 * The operating block starts with the result and the depreciation, then one row per account.
	 *
	 * @return void
	 */
	public function testTheOperatingBlockStartsWithTheResultAndTheDepreciation(): void {
		$document = self::document(
			metrics: ['result' => 900.0, 'depreciation' => 6000.0],
			groups: ['operating' => [['key' => '1300', 'value' => -100.0]], 'investing' => [], 'financing' => [], 'unclassified' => []]
		);
		$accounts = ['1300' => ['@self' => ['id' => 'acc-1'], 'name' => 'Debiteuren']];

		$blocks = (new CashFlowEngineRows())->blocks(document: $document, range: self::RANGE, accounts: $accounts);

		$rows = $blocks['operating']['rows'];
		self::assertSame(expected: ['Resultaat', 'Afschrijvingen', '1300 Debiteuren'], actual: array_column($rows, 'label'));
		self::assertSame(expected: 'result~2026-01-01~2026-09-30', actual: $rows[0]['linesKey']);
		self::assertSame(expected: 'depreciation~2026-01-01~2026-09-30', actual: $rows[1]['linesKey']);
		self::assertSame(expected: ['accountNumber' => '1300', 'accountId' => 'acc-1', 'label' => '1300 Debiteuren', 'amount' => -100.0, 'from' => '2026-01-01', 'to' => '2026-09-30', 'linesKey' => '1300~2026-01-01~2026-09-30'], actual: $rows[2]);
		self::assertNull(actual: $rows[0]['accountNumber']);
		self::assertSame(expected: 6800.0, actual: $blocks['operating']['total']);
	}//end testTheOperatingBlockStartsWithTheResultAndTheDepreciation()

	/**
	 * No depreciation adds no depreciation row, and an account that nets to nothing adds no row.
	 *
	 * @return void
	 */
	public function testNothingToShowAddsNoRow(): void {
		$document = self::document(
			metrics: ['result' => 0.0, 'depreciation' => 0.0],
			groups: ['operating' => [['key' => '1300', 'value' => 0.001]], 'investing' => [['key' => '0100', 'value' => -300.0]], 'financing' => [], 'unclassified' => [['key' => '9999', 'value' => 10.0]]]
		);

		$blocks = (new CashFlowEngineRows())->blocks(document: $document, range: self::RANGE, accounts: []);

		self::assertSame(expected: ['Resultaat'], actual: array_column($blocks['operating']['rows'], 'label'));
		self::assertSame(expected: ['0100'], actual: array_column($blocks['investing']['rows'], 'label'));
		self::assertSame(expected: -300.0, actual: $blocks['investing']['total']);
		self::assertSame(expected: [], actual: $blocks['financing']['rows']);
		self::assertSame(expected: 10.0, actual: $blocks['unclassified']['total']);
	}//end testNothingToShowAddsNoRow()
}//end class
