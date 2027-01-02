<?php

/**
 * Parity test for the IV3 statement report template.
 *
 * The template `statement-iv3-statement` hands the IV3 statement to
 * OpenRegister's report engine. This test reads the shipped template, applies
 * its data source filters and its cross table (the account's task field by
 * side, sum of amount) to a fixture the way the engine aggregates, and checks
 * that every expenses and revenue figure equals what Iv3ReportGenerator wrote
 * for the same fixture.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/iv3-statement-report-template/specs/bookkeeping-iv3-reporting/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * The template's figures equal the generator's.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
final class Iv3StatementReportTemplateTest extends TestCase {

	private const FRAGMENT = __DIR__ . '/../../../lib/Settings/register.d/reporting-statement-iv3-statement.json';

	/**
	 * The generator's CSV for LINES and ACCOUNTS, worked out by hand from its
	 * rules (debit is expenses, credit is revenue, saldo is revenue minus
	 * expenses, a missing task field is 0.0, elimination lines are skipped).
	 */
	private const OLD_CSV = "taskField,expenses,revenue,saldo\n"
		. "0.0,10.00,0.00,-10.00\n"
		. "4.2,125.65,50.00,-75.65\n"
		. "8.1,300.00,375.65,75.65\n";

	/**
	 * The accounts of the fixture, by id; one has no task field.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function accounts(): array {
		return [
			'a-1000' => ['accountNumber' => '1000', 'taskField' => '8.1'],
			'a-4000' => ['accountNumber' => '4000', 'taskField' => '4.2'],
			'a-8000' => ['accountNumber' => '8000', 'taskField' => '8.1'],
			'a-9000' => ['accountNumber' => '9000'],
		];

	}//end accounts()

	/**
	 * Well-formed ledger lines of one administration and period.
	 *
	 * @return list<array<string, mixed>>
	 */
	private static function lines(): array {
		return [
			['accountRef' => 'a-4000', 'amount' => 100.10, 'side' => 'debit', 'eliminationFlag' => false],
			['accountRef' => 'a-4000', 'amount' => 50, 'side' => 'credit', 'eliminationFlag' => false],
			['accountRef' => 'a-4000', 'amount' => 25.55, 'side' => 'debit', 'eliminationFlag' => false],
			['accountRef' => 'a-1000', 'amount' => 300, 'side' => 'debit', 'eliminationFlag' => false],
			['accountRef' => 'a-8000', 'amount' => 300, 'side' => 'credit', 'eliminationFlag' => false],
			['accountRef' => 'a-8000', 'amount' => 75.65, 'side' => 'credit', 'eliminationFlag' => false],
			['accountRef' => 'a-8000', 'amount' => 40, 'side' => 'credit', 'eliminationFlag' => true],
			['accountRef' => 'a-9000', 'amount' => 10, 'side' => 'debit', 'eliminationFlag' => false],
		];

	}//end lines()

	/**
	 * The shipped template object.
	 *
	 * @return array<string, mixed>
	 */
	private static function template(): array {
		$fragment = json_decode((string)file_get_contents(self::FRAGMENT), true, 512, JSON_THROW_ON_ERROR);

		return $fragment['components']['objects'][0];

	}//end template()

	/**
	 * The template is a report-templates seed object owned by shillinq.
	 *
	 * @return void
	 */
	public function testTheTemplateIsShippedForTheEngine(): void {
		$template = self::template();

		self::assertSame('report-templates', $template['@self']['register']);
		self::assertSame('report-templates', $template['@self']['schema']);
		self::assertSame('statement-iv3-statement', $template['slug']);
		self::assertSame('statement-iv3-statement', $template['@self']['slug']);
		self::assertSame('shillinq', $template['app']);
		self::assertSame('GLLine', $template['dataSource']['schema']);
		self::assertSame('none', $template['dateField']);
		self::assertSame(['administrationId', 'periodId'], array_column($template['parameters'], 'name'));
		self::assertSame(['$param' => 'administrationId'], $template['dataSource']['filters']['administrationId']);
		self::assertSame(['$param' => 'periodId'], $template['dataSource']['filters']['periodId']);
		self::assertFalse($template['dataSource']['filters']['eliminationFlag']);
		self::assertContains('csv', $template['formats']);
		self::assertContains('json', $template['formats']);

	}//end testTheTemplateIsShippedForTheEngine()

	/**
	 * Every expenses and revenue figure of the template equals the generator's.
	 *
	 * @return void
	 */
	public function testTheTemplateGivesTheSameFigures(): void {
		$template = self::template();
		$sections = array_column($template['sections'], null, 'key');
		$selected = array_values(
			array_filter(
				self::lines(),
				static fn (array $line): bool => $line['eliminationFlag'] === $template['dataSource']['filters']['eliminationFlag']
			)
		);

		$cells = self::crossTable(lines: $selected, section: $sections['taskFields']);
		$old = self::generatorRows();

		self::assertSame('accountRef.taskField', $sections['taskFields']['groupBy']);
		self::assertSame(['0.0', '4.2', '8.1'], array_keys($old));
		foreach ($old as $taskField => $row) {
			$key = $taskField;
			if ($taskField === '0.0') {
				$key = 'unknown';
			}

			self::assertSame($row['expenses'], self::money(value: ($cells[$key]['debit'] ?? 0.0)), 'expenses of ' . $taskField);
			self::assertSame($row['revenue'], self::money(value: ($cells[$key]['credit'] ?? 0.0)), 'revenue of ' . $taskField);
		}

		self::assertSame(['4.2', '8.1', 'unknown'], array_keys($cells));

	}//end testTheTemplateGivesTheSameFigures()

	/**
	 * The side totals are the sum of the generator's expenses and of its revenue.
	 *
	 * @return void
	 */
	public function testTheSideTotalsAddUpToTheGeneratorsRows(): void {
		$sections = array_column(self::template()['sections'], null, 'key');
		$selected = array_values(array_filter(self::lines(), static fn (array $line): bool => $line['eliminationFlag'] === false));
		$sides = self::crossTable(lines: $selected, section: $sections['sides']);
		$old = self::generatorRows();

		self::assertSame(['debit', 'credit'], $sections['sides']['rows']);
		self::assertSame(
			self::money(value: array_sum(array_map(static fn (array $row): float => (float)$row['expenses'], $old))),
			self::money(value: $sides['debit']['']),
		);
		self::assertSame(
			self::money(value: array_sum(array_map(static fn (array $row): float => (float)$row['revenue'], $old))),
			self::money(value: $sides['credit']['']),
		);

	}//end testTheSideTotalsAddUpToTheGeneratorsRows()

	/**
	 * Sum the section's field per groupBy and columnBy value, as the engine's cross table does.
	 *
	 * A groupBy of the form `relation.field` reads the field from the related account; a
	 * line whose account has none counts under `unknown`.
	 *
	 * @param list<array<string, mixed>> $lines   The selected lines.
	 * @param array<string, mixed>       $section The section.
	 *
	 * @return array<string, array<string, float>>
	 */
	private static function crossTable(array $lines, array $section): array {
		self::assertSame('sum', $section['metric']);
		$cells = [];
		foreach ($lines as $line) {
			$row = self::groupKey(line: $line, path: $section['groupBy']);
			$column = '';
			if (($section['columnBy'] ?? null) !== null) {
				$column = (string)$line[$section['columnBy']];
			}

			$cells[$row][$column] = (($cells[$row][$column] ?? 0.0) + (float)$line[$section['field']]);
		}

		ksort($cells, SORT_STRING);

		return $cells;

	}//end crossTable()

	/**
	 * The group a line counts under.
	 *
	 * @param array<string, mixed> $line The ledger line.
	 * @param string               $path The groupBy, a field or `relation.field`.
	 *
	 * @return string
	 */
	private static function groupKey(array $line, string $path): string {
		if (str_contains($path, '.') === false) {
			return (string)$line[$path];
		}

		[$relation, $field] = explode('.', $path, 2);
		$value = (self::accounts()[(string)$line[$relation]] ?? [])[$field] ?? '';
		if ($value === '') {
			return 'unknown';
		}

		return (string)$value;

	}//end groupKey()

	/**
	 * The old generator's CSV rows, keyed by task field.
	 *
	 * @return array<string, array{expenses: string, revenue: string}>
	 */
	private static function generatorRows(): array {
		$lines = array_values(array_filter(explode("\n", self::OLD_CSV), static fn (string $line): bool => trim($line) !== ''));
		$rows = [];
		foreach (array_slice($lines, 1) as $line) {
			$row = str_getcsv($line, ',', '"', '\\');
			$rows[$row[0]] = ['expenses' => $row[1], 'revenue' => $row[2]];
		}

		return $rows;

	}//end generatorRows()

	/**
	 * Format an amount as the generator does.
	 *
	 * @param float $value The amount.
	 *
	 * @return string
	 */
	private static function money(float $value): string {
		return number_format($value, 2, '.', '');

	}//end money()
}//end class
