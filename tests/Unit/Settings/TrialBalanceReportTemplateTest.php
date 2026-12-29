<?php

/**
 * Parity test for the trial balance report template.
 *
 * The template `statement-trial-balance` hands the trial balance to
 * OpenRegister's report engine. This test reads the shipped template, applies
 * its data source filters and its cross table (accountNumber by side, sum of
 * amount) to a fixture the way the engine aggregates, and checks that every
 * debit, credit and side total equals what TrialBalanceReportGenerator
 * writes for the same fixture.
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
 * @spec openspec/changes/trial-balance-report-template/specs/bookkeeping-trial-balance/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Settings;

use OCA\Shillinq\Reporting\Generator\TrialBalanceReportGenerator;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * The template's figures equal the generator's.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
final class TrialBalanceReportTemplateTest extends TestCase {

	private const FRAGMENT = __DIR__ . '/../../../lib/Settings/register.d/reporting-statement-trial-balance.json';

	/**
	 * Well-formed ledger lines of one administration and period.
	 *
	 * @return list<array<string, mixed>>
	 */
	private static function lines(): array {
		return [
			['accountNumber' => '4000', 'amount' => 100.10, 'side' => 'debit', 'eliminationFlag' => false],
			['accountNumber' => '4000', 'amount' => 50, 'side' => 'credit', 'eliminationFlag' => false],
			['accountNumber' => '4000', 'amount' => 25.55, 'side' => 'debit', 'eliminationFlag' => false],
			['accountNumber' => '1000', 'amount' => 300, 'side' => 'debit', 'eliminationFlag' => false],
			['accountNumber' => '8000', 'amount' => 300, 'side' => 'credit', 'eliminationFlag' => false],
			['accountNumber' => '8000', 'amount' => 75.65, 'side' => 'credit', 'eliminationFlag' => false],
			['accountNumber' => '8000', 'amount' => 40, 'side' => 'credit', 'eliminationFlag' => true],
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
		self::assertSame('statement-trial-balance', $template['slug']);
		self::assertSame('statement-trial-balance', $template['@self']['slug']);
		self::assertSame('shillinq', $template['app']);
		self::assertSame('GLLine', $template['dataSource']['schema']);
		self::assertSame(['administrationId', 'periodId'], array_column($template['parameters'], 'name'));
		self::assertSame(['$param' => 'administrationId'], $template['dataSource']['filters']['administrationId']);
		self::assertSame(['$param' => 'periodId'], $template['dataSource']['filters']['periodId']);
		self::assertContains('csv', $template['formats']);

	}//end testTheTemplateIsShippedForTheEngine()

	/**
	 * Every debit, credit and side total of the template equals the generator's.
	 *
	 * @return void
	 */
	public function testTheTemplateGivesTheSameFigures(): void {
		$template = self::template();
		$sections = array_column($template['sections'], null, 'key');
		$selected = self::select(lines: self::lines(), filters: $template['dataSource']['filters']);

		$cells = self::crossTable(lines: $selected, section: $sections['accounts']);
		$sides = self::crossTable(lines: $selected, section: $sections['sides'] + ['columnBy' => null]);
		$old = $this->generatorRows();

		self::assertSame(array_keys($old['accounts']), array_keys($cells));
		foreach ($old['accounts'] as $account => $row) {
			self::assertSame($row['debit'], self::money(value: ($cells[$account]['debit'] ?? 0.0)), 'debit of ' . $account);
			self::assertSame($row['credit'], self::money(value: ($cells[$account]['credit'] ?? 0.0)), 'credit of ' . $account);
		}

		self::assertSame($old['total']['debit'], self::money(value: $sides['debit']['']));
		self::assertSame($old['total']['credit'], self::money(value: $sides['credit']['']));
		self::assertSame(['debit', 'credit'], $sections['sides']['rows']);

	}//end testTheTemplateGivesTheSameFigures()

	/**
	 * Keep the lines that meet the data source's literal filters (the
	 * parameter filters are the generator's own query filters).
	 *
	 * @param list<array<string, mixed>> $lines   The lines.
	 * @param array<string, mixed>       $filters The data source filters.
	 *
	 * @return list<array<string, mixed>>
	 */
	private static function select(array $lines, array $filters): array {
		$literal = array_filter($filters, static fn (mixed $value): bool => is_array($value) === false);

		return array_values(
			array_filter(
				$lines,
				static function (array $line) use ($literal): bool {
					foreach ($literal as $field => $value) {
						if (($line[$field] ?? null) !== $value) {
							return false;
						}
					}

					return true;
				}
			)
		);

	}//end select()

	/**
	 * Sum the section's field per groupBy and columnBy value, as the engine's cross table does.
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
			$row = (string)$line[$section['groupBy']];
			$column = '';
			if ($section['columnBy'] !== null) {
				$column = (string)$line[$section['columnBy']];
			}

			$cells[$row][$column] = (($cells[$row][$column] ?? 0.0) + (float)$line[$section['field']]);
		}

		ksort($cells, SORT_STRING);

		return $cells;

	}//end crossTable()

	/**
	 * The generator's CSV rows for the same lines, keyed by account.
	 *
	 * @return array{accounts: array<string, array{debit: string, credit: string}>, total: array{debit: string, credit: string}}
	 */
	private function generatorRows(): array {
		$objectService = new class(self::lines()) {
			/**
			 * @var string The schema asked for.
			 */
			private string $schema = '';

			/**
			 * @param list<array<string, mixed>> $lines The lines.
			 */
			public function __construct(
				private readonly array $lines,
			) {
			}

			/**
			 * @param string $register The register.
			 *
			 * @return self
			 */
			public function setRegister(string $register): self {
				return $this;
			}

			/**
			 * @param string $schema The schema.
			 *
			 * @return self
			 */
			public function setSchema(string $schema): self {
				$this->schema = $schema;
				return $this;
			}

			/**
			 * @param array<string, mixed> $config The query.
			 *
			 * @return list<array<string, mixed>>
			 */
			public function findAll(array $config): array {
				if ($this->schema === 'GLLine') {
					return $this->lines;
				}

				return [];
			}
		};
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($objectService);

		$generator = new TrialBalanceReportGenerator($container, $this->createMock(LoggerInterface::class));
		$csv = $generator->generate(['administrationId' => 'adm-1', 'period' => 'p-1'], 'csv')->content;

		$lines = array_values(array_filter(explode("\n", $csv), static fn (string $line): bool => trim($line) !== ''));
		$rows = array_map(static fn (string $line): array => str_getcsv($line, ',', '"', '\\'), $lines);
		$result = ['accounts' => [], 'total' => []];
		foreach (array_slice($rows, 1) as $row) {
			$figures = ['debit' => $row[2], 'credit' => $row[3]];
			if ($row[0] === 'TOTAL') {
				$result['total'] = $figures;
				continue;
			}

			$result['accounts'][$row[0]] = $figures;
		}

		return $result;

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
