<?php

/**
 * Parity between the financial dashboard code and its engine report template.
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

use OCA\Shillinq\Service\SupplierInvoicePayables;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * Renders the `financial-dashboard` template's sections over the golden fixture
 * of FinancialDashboardGoldenTest, month by month, and checks revenue, costs,
 * margin, cash in and cash out against the figures the old code produced
 * (`seriesRange`). The sections are read from the shipped fragment and
 * evaluated with the engine's meaning of a grouped section: rows filtered by
 * the data source and section filters, dated by `dateField`, summed per
 * `groupBy` value and split by `columnBy`, reading `relation.field` through the
 * related object.
 *
 * The fixture's accounts gain what the template reads and the old code guessed:
 * an `accountRef` on each line and `cashFlowCategory: cash` on the bank and cash
 * accounts. Billable hours come from humaniq and are out of the template.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
final class FinancialDashboardTemplateParityTest extends TestCase {

	/**
	 * A shipped template object.
	 *
	 * @param string $slug The template's slug.
	 *
	 * @return array<string, mixed>
	 */
	private static function template(string $slug = 'financial-dashboard'): array {
		$file = __DIR__ . '/../../../lib/Settings/register.d/financial-dashboard-report-template.json';
		$fragment = json_decode((string)file_get_contents($file), true);
		foreach ($fragment['components']['objects'] as $object) {
			if ($object['@self']['slug'] === $slug) {
				return $object;
			}
		}

		self::fail('the fragment ships no ' . $slug . ' template');
	}//end template()

	/**
	 * The golden fixture's records, as the old code read them.
	 *
	 * @return array<string, list<mixed>>
	 */
	private static function records(): array {
		$m = new ReflectionMethod(FinancialDashboardGoldenTest::class, 'records');
		$m->setAccessible(true);
		return $m->invoke(null);
	}//end records()

	/**
	 * The GLLine rows with their relations resolved to the related objects.
	 *
	 * @return list<array<string, mixed>>
	 */
	private static function lines(): array {
		$records = self::records();
		$accounts = [];
		foreach ($records['Account'] as $account) {
			if (is_object($account) === true && method_exists($account, 'jsonSerialize') === true) {
				$account = $account->jsonSerialize();
			}

			if (is_array($account) === false || isset($accounts[$account['accountNumber']]) === true) {
				continue;
			}

			$category = 'operating';
			if (in_array(($account['accountSubType'] ?? null), ['bank', 'cash'], true) === true) {
				$category = 'cash';
			}

			$accounts[$account['accountNumber']] = $account + ['cashFlowCategory' => $category];
		}

		$transactions = [];
		foreach ($records['GLTransaction'] as $transaction) {
			$transactions[$transaction['id']] ??= $transaction;
		}

		$lines = [];
		foreach ($records['GLLine'] as $line) {
			$line['accountRef'] = $accounts[$line['accountNumber']];
			$line['transactionId'] = $transactions[$line['transactionId']];
			$lines[] = $line;
		}

		return $lines;
	}//end lines()

	/**
	 * A field of a row, reading `relation.field` through the related object.
	 *
	 * @param array<string, mixed> $row   The row.
	 * @param string               $field The field or relation path.
	 *
	 * @return mixed
	 */
	private static function read(array $row, string $field): mixed {
		$value = $row;
		foreach (explode('.', $field) as $part) {
			if (is_array($value) === false) {
				return null;
			}

			$value = ($value[$part] ?? null);
		}

		return $value;
	}//end read()

	/**
	 * Whether a row matches every filter.
	 *
	 * @param array<string, mixed> $row     The row.
	 * @param array<string, mixed> $filters Field or path to the value it must hold, or to a list of values one of which it must hold.
	 *
	 * @return bool
	 */
	private static function keeps(array $row, array $filters): bool {
		foreach ($filters as $field => $wanted) {
			$value = self::read($row, $field);
			if (is_array($wanted) === true) {
				if (in_array($value, $wanted, true) === false) {
					return false;
				}

				continue;
			}

			if ($value !== $wanted) {
				return false;
			}
		}

		return true;
	}//end keeps()

	/**
	 * Whether a row meets a section condition; only `<field> IS NULL` is read here.
	 *
	 * @param array<string, mixed> $row       The row.
	 * @param string|null          $condition The condition, or null for none.
	 *
	 * @return bool
	 */
	private static function meets(array $row, ?string $condition): bool {
		if ($condition === null) {
			return true;
		}

		self::assertMatchesRegularExpression('/^[A-Za-z.]+ IS NULL$/', $condition);

		return self::read($row, substr($condition, 0, -strlen(' IS NULL'))) === null;
	}//end meets()

	/**
	 * A grouped section's sums (metric `sum`) or counts (no metric) for one month: group, then column when the section splits.
	 *
	 * A section or template with `dateField` `none`, or a null month, reads every row.
	 *
	 * @param array<string, mixed>            $template The template.
	 * @param array<string, mixed>            $section  The section.
	 * @param string|null                     $month    The month, `YYYY-MM`, or null for no date window.
	 * @param list<array<string, mixed>>|null $rows     The rows to read; the GLLine rows when null.
	 *
	 * @return array<string, mixed>
	 */
	private static function render(array $template, array $section, ?string $month, ?array $rows = null): array {
		self::assertSame('grouped', $section['type']);

		$dateField = ($section['dateField'] ?? $template['dateField']);
		$cells = [];
		foreach (($rows ?? self::lines()) as $row) {
			$inMonth = ($month === null || $dateField === 'none' || str_starts_with((string)self::read($row, $dateField), $month));
			if ($inMonth === false
				|| self::keeps($row, $template['dataSource']['filters']) === false
				|| self::keeps($row, ($section['filters'] ?? [])) === false
				|| self::meets($row, ($section['condition'] ?? null)) === false
			) {
				continue;
			}

			$group = (string)self::read($row, $section['groupBy']);
			$amount = 1.0;
			if (($section['metric'] ?? 'count') === 'sum') {
				$amount = (float)self::read($row, $section['field']);
			}
			if (isset($section['columnBy']) === true) {
				$column = (string)self::read($row, $section['columnBy']);
				$cells[$group][$column] = (($cells[$group][$column] ?? 0.0) + $amount);
				continue;
			}

			$cells[$group] = (($cells[$group] ?? 0.0) + $amount);
		}

		return $cells;
	}//end render()

	/**
	 * Revenue, costs, margin, cash in and cash out per month equal the old code's figures.
	 *
	 * @return void
	 */
	public function testTheTemplateGivesTheOldMonthlyFigures(): void {
		$golden = json_decode((string)file_get_contents(__DIR__ . '/fixtures/financial-dashboard-golden.json'), true);
		$old = $golden['seriesRange']['result'];
		$template = self::template();
		$sections = array_column($template['sections'], null, 'key');

		foreach ($old['months'] as $i => $month) {
			$ledger = self::render($template, $sections['ledgerByClass'], $month);
			$cash = self::render($template, $sections['cashMovements'], $month);

			$revenue = (($ledger['revenue']['credit'] ?? 0.0) - ($ledger['revenue']['debit'] ?? 0.0));
			$costs = (($ledger['expenses']['debit'] ?? 0.0) - ($ledger['expenses']['credit'] ?? 0.0));

			self::assertEqualsWithDelta($old['revenue'][$i], $revenue, 0.005, 'revenue ' . $month);
			self::assertEqualsWithDelta($old['costs'][$i], $costs, 0.005, 'costs ' . $month);
			self::assertEqualsWithDelta($old['margin'][$i], ($revenue - $costs), 0.005, 'margin ' . $month);
			self::assertEqualsWithDelta($old['cashIn'][$i], ($cash['debit'] ?? 0.0), 0.005, 'cash in ' . $month);
			self::assertEqualsWithDelta($old['cashOut'][$i], ($cash['credit'] ?? 0.0), 0.005, 'cash out ' . $month);
		}
	}//end testTheTemplateGivesTheOldMonthlyFigures()

	/**
	 * A line on an unposted transaction is not counted.
	 *
	 * @return void
	 */
	public function testAnUnpostedTransactionIsNotCounted(): void {
		$template = self::template();
		$row = ['transactionId' => ['state' => 'draft', 'postingDate' => '2026-04-02'], 'amount' => 5];

		self::assertFalse(self::keeps($row, $template['dataSource']['filters']));
		self::assertTrue(self::keeps(['transactionId' => ['state' => 'posted']] + $row, $template['dataSource']['filters']));
	}//end testAnUnpostedTransactionIsNotCounted()
	/**
	 * The cashPosition section, read without a date window, gives the old all-time cash position.
	 *
	 * @return void
	 */
	public function testTheCashPositionSectionGivesTheOldAllTimeCash(): void {
		$golden = json_decode((string)file_get_contents(__DIR__ . '/fixtures/financial-dashboard-golden.json'), true);
		$template = self::template();
		$sections = array_column($template['sections'], null, 'key');

		$cash = self::render($template, $sections['cashPosition'], '2026-04');

		self::assertSame('none', $sections['cashPosition']['dateField']);
		self::assertEqualsWithDelta(
			$golden['summaryRange']['result']['current']['cashPosition'],
			(($cash['debit'] ?? 0.0) - ($cash['credit'] ?? 0.0)),
			0.005
		);
	}//end testTheCashPositionSectionGivesTheOldAllTimeCash()

	/**
	 * The open receivables and payables templates give the old open debtors and creditors figures.
	 *
	 * @return void
	 */
	public function testTheOpenItemsTemplatesGiveTheOldCountsAndAmounts(): void {
		$golden = json_decode((string)file_get_contents(__DIR__ . '/fixtures/financial-dashboard-golden.json'), true);
		$current = $golden['summaryRange']['result']['current'];
		$records = self::records();

		$templates = [
			'financial-open-receivables' => ['ARInvoice', 'openDebtors'],
			'financial-open-payables' => ['APTransaction', 'openCreditors'],
		];
		foreach ($templates as $slug => [$schema, $figure]) {
			$template = self::template($slug);
			$sections = array_column($template['sections'], null, 'key');
			$rows = array_values(array_filter($records[$schema], 'is_array'));

			$amount = array_sum(self::render($template, $sections['openAmount'], null, $rows));
			$count = array_sum(self::render($template, $sections['openCount'], null, $rows));

			self::assertSame($schema, $template['dataSource']['schema']);
			self::assertEqualsWithDelta($current[$figure]['amount'], $amount, 0.005, $slug . ' amount');
			self::assertSame((float)$current[$figure]['count'], $count, $slug . ' count');
		}
	}//end testTheOpenItemsTemplatesGiveTheOldCountsAndAmounts()

	/**
	 * A paid invoice is not an open receivable.
	 *
	 * @return void
	 */
	public function testAPaidInvoiceIsNoOpenReceivable(): void {
		$filters = self::template('financial-open-receivables')['dataSource']['filters'];

		self::assertFalse(self::keeps(['lifecycleState' => 'paid'], $filters));
		self::assertTrue(self::keeps(['lifecycleState' => 'overdue'], $filters));
	}//end testAPaidInvoiceIsNoOpenReceivable()
	/**
	 * The supplier invoices template counts what the old payables rows counted: approved and not yet in payables.
	 *
	 * @return void
	 */
	public function testTheSupplierInvoicesTemplateGivesTheOldPayables(): void {
		$invoices = [
			['id' => 's1', 'statusCode' => 'approved', 'totalInclVat' => 12100, 'apTransactionId' => null],
			['id' => 's2', 'statusCode' => 'approved', 'totalInclVat' => 4840],
			['id' => 's3', 'statusCode' => 'approved', 'totalInclVat' => 999, 'apTransactionId' => 'ap-7'],
			['id' => 's4', 'statusCode' => 'paid', 'totalInclVat' => 500, 'apTransactionId' => null],
			['id' => 's5', 'statusCode' => 'received', 'totalInclVat' => 700],
		];
		$old = (new SupplierInvoicePayables())->rows(invoices: $invoices);
		$template = self::template('financial-open-supplier-invoices');
		$sections = array_column($template['sections'], null, 'key');

		$cents = array_sum(self::render($template, $sections['openAmount'], null, $invoices));
		$count = array_sum(self::render($template, $sections['openCount'], null, $invoices));

		self::assertSame((float)count($old), $count);
		self::assertEqualsWithDelta(array_sum(array_column($old, 'totalAmount')), ($cents / 100), 0.005);
	}//end testTheSupplierInvoicesTemplateGivesTheOldPayables()
}//end class
