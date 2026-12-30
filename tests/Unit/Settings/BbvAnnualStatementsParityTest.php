<?php

/**
 * Parity between the old BBV annual statements generator and the engine template.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/bbv-annual-statements-engine-template
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * The template's figures equal the old generator's on the golden layout fixture.
 *
 * The statement below is the `full` statement of BbvJaarstukkenLayoutGoldenTest, and the
 * expected figures are what BbvJaarstukkenReportGenerator rendered for it in
 * tests/Unit/Reporting/fixtures/bbv-jaarstukken-layout.golden.json: the task-field rows
 * and their total, and the fixed-asset amounts and their total. The template's sections
 * are applied the way the engine reads them: a grouped section over list items sums
 * each metric per group key, a rows section over list items lists each item; an entry
 * that is not an object is skipped, as the old generator skipped it.
 */
class BbvAnnualStatementsParityTest extends TestCase {

	/**
	 * The `full` statement of the golden layout test, as far as these sections read it.
	 *
	 * @var array<string, mixed>
	 */
	private const STATEMENT = [
		'programmePlan' => [
			'generalFundingSources' => 1250000.5,
			'overhead'              => 300000,
			'vpbCharge'             => '12.34',
			'unforeseen'            => 0,
		],
		'taskFields'  => [
			['code' => '0.1', 'name' => 'Bestuur', 'estimatedRevenue' => 10.5, 'estimatedExpense' => 2000],
			'skip',
			['code' => '1.1', 'name' => 'Crisisbeheersing', 'estimatedRevenue' => '0', 'estimatedExpense' => 99.99],
		],
		'fixedAssets' => [
			['name' => 'Raadhuis', 'kind' => 'tangible', 'capitalised' => true, 'acquisitionCost' => 5000000],
			['name' => 'Software', 'kind' => 'intangible', 'capitalised' => 1, 'acquisitionCost' => 12000.5],
			'skip',
		],
	];

	/**
	 * The task-field table gives the old rows (revenue and expense per task field) and the old total.
	 *
	 * Old output (golden): 0.1 EUR 10,50 / EUR 2.000,00; 1.1 EUR 0,00 / EUR 99,99; total EUR 10,50 / EUR 2.099,99.
	 *
	 * @return void
	 */
	public function testTheTaskFieldsGiveTheOldFigures(): void {
		$section = self::section(key: 'task-fields');
		$groups  = self::grouped(section: $section, items: self::STATEMENT[$section['items']]);

		$columns = array_column(array: $section['metrics'], column_key: 'as');
		self::assertSame(
			expected: [
				'0.1' => [$columns[0] => 10.5, $columns[1] => 2000.0],
				'1.1' => [$columns[0] => 0.0, $columns[1] => 99.99],
			],
			actual: $groups
		);
		self::assertSame(expected: 10.5, actual: round(array_sum(array_column(array: $groups, column_key: $columns[0])), 2));
		self::assertSame(expected: 2099.99, actual: round(array_sum(array_column(array: $groups, column_key: $columns[1])), 2));

	}//end testTheTaskFieldsGiveTheOldFigures()

	/**
	 * The general items of the programme plan give the old four amounts.
	 *
	 * Old output (golden): Algemene dekkingsmiddelen EUR 1.250.000,50, Overhead EUR 300.000,00,
	 * Heffing vennootschapsbelasting (VPB) EUR 12,34, Onvoorzien EUR 0,00.
	 *
	 * @return void
	 */
	public function testTheGeneralItemsGiveTheOldFigures(): void {
		$section = self::section(key: 'general-items');

		$cells = [];
		foreach ($section['columns'] as $column) {
			$cells[(string) $column['title']] = (float) self::dotted(data: self::STATEMENT, path: (string) $column['field']);
		}

		self::assertSame(
			expected: [
				'Algemene dekkingsmiddelen'            => 1250000.5,
				'Overhead'                             => 300000.0,
				'Heffing vennootschapsbelasting (VPB)' => 12.34,
				'Onvoorzien'                           => 0.0,
			],
			actual: $cells
		);

	}//end testTheGeneralItemsGiveTheOldFigures()

	/**
	 * The annual-accounts part lists the old four parts, in the old order and with the old titles.
	 *
	 * Old output (golden), for the full statement: Overzicht van baten en lasten Ja, Balans Nee,
	 * Rechtmatigheidsverantwoording empty (not given), Accountantsverklaring Ja. The engine shows the
	 * stored value, not Ja or Nee; the spec delta names that difference.
	 *
	 * @return void
	 */
	public function testTheAnnualAccountsListTheOldParts(): void {
		$section = self::section(key: 'annual-accounts');

		self::assertSame(
			expected: ['Overzicht van baten en lasten', 'Balans', 'Rechtmatigheidsverantwoording', 'Accountantsverklaring'],
			actual: array_column(array: $section['columns'], column_key: 'title')
		);

		$annual = ['overviewRevenueExpenses' => true, 'balance' => false, 'auditorsStatement' => 'yes'];
		$values = [];
		foreach ($section['columns'] as $column) {
			$value    = self::dotted(data: ['annualAccounts' => $annual], path: (string) $column['field']);
			$values[] = match (true) {
				$value === null => '',
				(bool) $value === true => 'Ja',
				default => 'Nee',
			};
		}

		self::assertSame(expected: ['Ja', 'Nee', '', 'Ja'], actual: $values);

	}//end testTheAnnualAccountsListTheOldParts()

	/**
	 * The key facts keep the old titles and add the old "Onderdelen" line.
	 *
	 * The engine shows the stored documentType and entityType, not their labels; the spec delta names
	 * that difference.
	 *
	 * @return void
	 */
	public function testTheKeyFactsKeepTheOldTitles(): void {
		$section = self::section(key: 'key-facts');

		self::assertSame(
			expected: ['Documenttype', 'Soort lichaam', 'Jurisdictie', 'Boekjaar', 'Valuta', 'Onderdelen'],
			actual: array_column(array: $section['columns'], column_key: 'title')
		);
		self::assertSame(
			expected: ['documentType', 'entityType', 'jurisdiction', 'fiscalYear', 'currency', 'parts'],
			actual: array_column(array: $section['columns'], column_key: 'field')
		);

	}//end testTheKeyFactsKeepTheOldTitles()

	/**
	 * The fixed-asset rows give the old amounts and the old total.
	 *
	 * Old output (golden): Raadhuis EUR 5.000.000,00, Software EUR 12.000,50, total EUR 5.012.000,50.
	 *
	 * @return void
	 */
	public function testTheFixedAssetsGiveTheOldFigures(): void {
		$section = self::section(key: 'fixed-assets');
		$fields  = array_column(array: $section['columns'], column_key: 'field');
		self::assertContains(needle: 'acquisitionCost', haystack: $fields);

		$amounts = [];
		foreach (self::STATEMENT[$section['items']] as $item) {
			if (is_array($item) === true) {
				$amounts[(string) $item['name']] = (float) $item['acquisitionCost'];
			}
		}

		self::assertSame(expected: ['Raadhuis' => 5000000.0, 'Software' => 12000.5], actual: $amounts);
		self::assertSame(expected: 5012000.5, actual: array_sum($amounts));

	}//end testTheFixedAssetsGiveTheOldFigures()

	/**
	 * A grouped section over list items: each metric summed per group key, in key order.
	 *
	 * @param array<string, mixed> $section The section.
	 * @param array<int, mixed>    $items   The list items.
	 *
	 * @return array<string, array<string, float>>
	 */
	private static function grouped(array $section, array $items): array {
		$groups = [];
		foreach ($items as $item) {
			if (is_array($item) === false) {
				continue;
			}

			$key = (string) $item[$section['groupBy']];
			foreach ($section['metrics'] as $metric) {
				self::assertSame(expected: 'sum', actual: $metric['metric']);
				$groups[$key][$metric['as']] = (($groups[$key][$metric['as']] ?? 0.0) + (float) ($item[$metric['field']] ?? 0));
			}
		}

		ksort($groups);
		return $groups;

	}//end grouped()

	/**
	 * A dotted path into the statement, as a rows column without items reads it.
	 *
	 * @param array<string, mixed> $data The statement.
	 * @param string               $path The path, for example `programmePlan.overhead`.
	 *
	 * @return mixed
	 */
	private static function dotted(array $data, string $path): mixed {
		$value = $data;
		foreach (explode(separator: '.', string: $path) as $part) {
			if (is_array($value) === false) {
				return null;
			}

			$value = ($value[$part] ?? null);
		}

		return $value;

	}//end dotted()

	/**
	 * One section of the shipped template, by key.
	 *
	 * @param string $key The section key.
	 *
	 * @return array<string, mixed>
	 */
	private static function section(string $key): array {
		$path     = dirname(__DIR__, 3) . '/lib/Settings/register.d/30-bbv-annual-statements-template.json';
		$template = json_decode((string) file_get_contents($path), true)['objects'][0];
		foreach ($template['sections'] as $section) {
			if ($section['key'] === $key) {
				return $section;
			}
		}

		self::fail(message: 'The template has no section ' . $key);

	}//end section()
}//end class
