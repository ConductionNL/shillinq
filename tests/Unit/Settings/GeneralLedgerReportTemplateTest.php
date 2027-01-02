<?php

/**
 * Parity test: the general ledger report template against the removed generator.
 *
 * The removed GeneralLedgerReportGenerator's CSV for a fixture is recorded
 * below. The test applies the template's data source, rows section and cross
 * table to the same fixture, the way OpenRegister's report engine does, and
 * checks every line, every debit and credit total and each card's closing
 * running balance against that recording.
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
 * @spec openspec/changes/general-ledger-report-template/specs/reporting-report-library/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * The template's lines and figures equal the generator's.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
final class GeneralLedgerReportTemplateTest extends TestCase {

	private const FRAGMENT = __DIR__ . '/../../../lib/Settings/register.d/reporting-statement-general-ledger-report.json';

	/**
	 * The render's parameters.
	 */
	private const PARAMETERS = ['administrationId' => 'adm-1', 'periodId' => 'p1'];

	/**
	 * What the removed GeneralLedgerReportGenerator wrote for lines() with
	 * administration adm-1 and period p1, recorded from it before it was removed.
	 */
	private const OLD_CSV = "accountNumber,accountName,lineNumber,transactionId,date,description,debit,credit,runningBalance\n"
		. "1000,,1,tx-1,,Bank,300.00,0.00,300.00\n"
		. "4000,,1,tx-1,,Office,0.00,50.00,-50.00\n"
		. "4000,,1,tx-3,,Fix,25.55,0.00,-24.45\n"
		. "4000,,2,tx-2,,Rent,100.10,0.00,75.65\n"
		. "8000,,3,tx-2,,Sales,0.00,300.00,-300.00\n"
		. "8000,,4,tx-4,,Sales,0.00,75.65,-375.65\n";

	/**
	 * Ledger lines of two periods; the old generator kept elimination lines.
	 *
	 * @return list<array<string, mixed>>
	 */
	private static function lines(): array {
		$line = static fn (
			string $account,
			int $number,
			string $transaction,
			string $description,
			float $amount,
			string $side,
			string $period = 'p1',
			bool $elimination = false
		): array => [
			'accountNumber'    => $account,
			'lineNumber'       => $number,
			'transactionId'    => $transaction,
			'description'      => $description,
			'amount'           => $amount,
			'side'             => $side,
			'administrationId' => 'adm-1',
			'periodId'         => $period,
			'eliminationFlag'  => $elimination,
		];

		return [
			$line('4000', 2, 'tx-2', 'Rent', 100.10, 'debit'),
			$line('4000', 1, 'tx-1', 'Office', 50, 'credit'),
			$line('4000', 1, 'tx-3', 'Fix', 25.55, 'debit'),
			$line('1000', 1, 'tx-1', 'Bank', 300, 'debit'),
			$line('8000', 3, 'tx-2', 'Sales', 300, 'credit'),
			$line('8000', 4, 'tx-4', 'Sales', 75.65, 'credit', 'p1', true),
			$line('8000', 1, 'tx-9', 'Other period', 999, 'credit', 'p2'),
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
	 * The template's sections keyed by their key.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function sections(): array {
		return array_column(self::template()['sections'], null, 'key');

	}//end sections()

	/**
	 * The template is a report-templates seed object owned by shillinq.
	 *
	 * @return void
	 */
	public function testTheTemplateIsShippedForTheEngine(): void {
		$template = self::template();

		self::assertSame('report-templates', $template['@self']['register']);
		self::assertSame('report-templates', $template['@self']['schema']);
		self::assertSame('statement-general-ledger-report', $template['slug']);
		self::assertSame('statement-general-ledger-report', $template['@self']['slug']);
		self::assertSame('shillinq', $template['app']);
		self::assertSame('GLLine', $template['dataSource']['schema']);
		self::assertSame('none', $template['dateField']);
		self::assertSame(['administrationId', 'periodId'], array_column($template['parameters'], 'name'));
		self::assertSame([true, true], array_column($template['parameters'], 'required'));
		self::assertSame(['csv', 'xlsx', 'ods', 'html', 'pdf'], $template['formats']);
		self::assertSame(['lines', 'accounts'], array_keys(self::sections()));

	}//end testTheTemplateIsShippedForTheEngine()

	/**
	 * Every line of the old report is a row of the template, per account, in account order.
	 *
	 * @return void
	 */
	public function testTheTemplateListsTheSameLines(): void {
		$section = self::sections()['lines'];
		self::assertSame('rows', $section['type']);
		self::assertSame(['field' => 'accountNumber', 'direction' => 'asc'], $section['sort']);
		self::assertSame(50000, $section['limit']);

		$rows = self::rows(lines: self::select(lines: self::lines()), section: $section);
		$old = self::oldRows();

		self::assertSame(array_column($old, 'accountNumber'), array_column($rows, 'Account'), 'the same lines, in account order');

		$new = array_map(
			static fn (array $row): string => implode(
				'|',
				[
					$row['Account'],
					$row['Line'],
					$row['Transaction'],
					$row['Description'],
					...self::debitCredit(side: $row['Side'], amount: $row['Amount']),
				]
			),
			$rows
		);
		$recorded = array_map(
			static fn (array $row): string => implode(
				'|',
				[$row['accountNumber'], $row['lineNumber'], $row['transactionId'], $row['description'], $row['debit'], $row['credit']]
			),
			$old
		);
		sort($new);
		sort($recorded);
		self::assertSame($recorded, $new);

	}//end testTheTemplateListsTheSameLines()

	/**
	 * Each account's debit and credit total equals the old card's, and their
	 * difference equals the card's last running balance.
	 *
	 * @return void
	 */
	public function testTheTemplateGivesTheSameTotalsPerAccount(): void {
		$section = self::sections()['accounts'];
		self::assertSame(
			['grouped', 'accountNumber', 'side', 'sum', 'amount'],
			[$section['type'], $section['groupBy'], $section['columnBy'], $section['metric'], $section['field']]
		);

		$cells = self::crossTable(lines: self::select(lines: self::lines()), section: $section);
		$cards = [];
		foreach (self::oldRows() as $row) {
			$card = ($cards[$row['accountNumber']] ?? ['debit' => 0.0, 'credit' => 0.0, 'closing' => '']);
			$cards[$row['accountNumber']] = [
				'debit'   => ($card['debit'] + (float)$row['debit']),
				'credit'  => ($card['credit'] + (float)$row['credit']),
				'closing' => $row['runningBalance'],
			];
		}

		self::assertSame(array_keys($cards), array_keys($cells));
		foreach ($cards as $account => $card) {
			$debit = ($cells[$account]['debit'] ?? 0.0);
			$credit = ($cells[$account]['credit'] ?? 0.0);
			self::assertSame(self::money(value: $card['debit']), self::money(value: $debit), 'debit of ' . $account);
			self::assertSame(self::money(value: $card['credit']), self::money(value: $credit), 'credit of ' . $account);
			self::assertSame($card['closing'], self::money(value: ($debit - $credit)), 'closing balance of ' . $account);
		}

	}//end testTheTemplateGivesTheSameTotalsPerAccount()

	/**
	 * A line of another period is neither listed nor counted.
	 *
	 * @return void
	 */
	public function testThePeriodParameterNarrowsTheLines(): void {
		$selected = self::select(lines: self::lines());

		self::assertNotContains('tx-9', array_column($selected, 'transactionId'));
		self::assertCount(6, $selected);

	}//end testThePeriodParameterNarrowsTheLines()

	/**
	 * Keep the lines that meet the data source's filters, with the render's parameters filled in.
	 *
	 * @param list<array<string, mixed>> $lines The lines.
	 *
	 * @return list<array<string, mixed>>
	 */
	private static function select(array $lines): array {
		$filters = [];
		foreach (self::template()['dataSource']['filters'] as $field => $value) {
			if (is_array($value) === true && isset($value['$param']) === true) {
				$value = self::PARAMETERS[$value['$param']];
			}

			$filters[$field] = $value;
		}

		return array_values(
			array_filter(
				$lines,
				static function (array $line) use ($filters): bool {
					foreach ($filters as $field => $value) {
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
	 * The rows section as the engine gives it: each line one row of the named
	 * columns, stably sorted on the sort field.
	 *
	 * @param list<array<string, mixed>> $lines   The selected lines.
	 * @param array<string, mixed>       $section The section.
	 *
	 * @return list<array<string, mixed>> Rows keyed by column title.
	 */
	private static function rows(array $lines, array $section): array {
		$field = $section['sort']['field'];
		usort($lines, static fn (array $left, array $right): int => ($left[$field] <=> $right[$field]));

		$rows = [];
		foreach ($lines as $line) {
			$row = [];
			foreach ($section['columns'] as $column) {
				$row[$column['title']] = $line[$column['field']];
			}

			$rows[] = $row;
		}

		return $rows;

	}//end rows()

	/**
	 * Sum the section's field per groupBy and columnBy value, as the engine's cross table does.
	 *
	 * @param list<array<string, mixed>> $lines   The selected lines.
	 * @param array<string, mixed>       $section The section.
	 *
	 * @return array<string, array<string, float>>
	 */
	private static function crossTable(array $lines, array $section): array {
		$cells = [];
		foreach ($lines as $line) {
			$row = (string)$line[$section['groupBy']];
			$column = (string)$line[$section['columnBy']];
			$cells[$row][$column] = (($cells[$row][$column] ?? 0.0) + (float)$line[$section['field']]);
		}

		ksort($cells, SORT_STRING);

		return $cells;

	}//end crossTable()

	/**
	 * The old generator's rows, keyed by its header.
	 *
	 * @return list<array<string, string>>
	 */
	private static function oldRows(): array {
		$lines = array_values(array_filter(explode("\n", self::OLD_CSV), static fn (string $line): bool => trim($line) !== ''));
		$rows = array_map(static fn (string $line): array => str_getcsv($line, ',', '"', '\\'), $lines);
		$header = array_shift($rows);

		return array_map(static fn (array $row): array => array_combine($header, $row), $rows);

	}//end oldRows()

	/**
	 * The old debit and credit columns for an amount and its side.
	 *
	 * @param string $side   The side.
	 * @param float  $amount The amount.
	 *
	 * @return array{0: string, 1: string}
	 */
	private static function debitCredit(string $side, float $amount): array {
		if ($side === 'debit') {
			return [self::money(value: $amount), '0.00'];
		}

		return ['0.00', self::money(value: $amount)];

	}//end debitCredit()

	/**
	 * Format an amount as the generator did.
	 *
	 * @param float $value The amount.
	 *
	 * @return string
	 */
	private static function money(float $value): string {
		return number_format($value, 2, '.', '');

	}//end money()
}//end class
