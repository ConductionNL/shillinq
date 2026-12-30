<?php

/**
 * Cash flow statement by the indirect method, from posted ledger lines.
 *
 * @category Reporting
 * @package  OCA\Shillinq\Reporting
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-24-reporting-cash-flow-statement
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Reporting;

use DateTimeImmutable;
use DateTimeZone;
use JsonSerializable;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Shillinq\Kernel\Exception\StatementRefusedException;
use OCA\Shillinq\Service\RegisterLocation;
use Throwable;

/**
 * The one source of cash flow figures for the page and the annual accounts.
 *
 * Every balance account carries a `cashFlowCategory` (design D1). Over a
 * period, each account's movement (credit positive, so a credit adds cash)
 * goes to the section of its category:
 *
 * - operating: the period result, plus depreciation, plus the movement of the
 *   working capital accounts;
 * - investing: the movement of the fixed asset accounts, without depreciation;
 * - financing: the movement of the financing and equity accounts;
 * - unclassified ("Niet ingedeeld"): the movement of every balance account
 *   without a category, each named, so the statement still reconciles.
 *
 * Depreciation is the credit movement, in the period, on the accumulated
 * depreciation accounts the fixed assets name, when those accounts are
 * classified as fixed assets. Year-closing entries are left out (they move no
 * cash). The sections add up to the change of the cash accounts; any rounding
 * difference left over is reported, never hidden (REQ-RCF-002).
 *
 * @spec openspec/changes/archive/2026-11-24-reporting-cash-flow-statement/tasks.md#task-2.1
 */
class CashFlowCalculator {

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
	 * The heading of each section, as the page and the annual accounts show it.
	 */
	public const SECTION_LABELS = [
		'operating' => 'Kasstroom uit operationele activiteiten',
		'investing' => 'Kasstroom uit investeringsactiviteiten',
		'financing' => 'Kasstroom uit financieringsactiviteiten',
		'unclassified' => self::UNCLASSIFIED_LABEL,
	];

	/**
	 * The line carrying the change in cash the sections explain.
	 */
	public const CASH_CHANGE_LABEL = 'Mutatie liquide middelen';

	/**
	 * The categories a balance account can carry (design D1).
	 */
	public const CATEGORIES = ['cash', 'working-capital', 'fixed-assets', 'financing', 'equity'];

	/**
	 * Section per category; cash is the change the statement explains.
	 */
	private const SECTION_OF = [
		'working-capital' => 'operating',
		'fixed-assets' => 'investing',
		'financing' => 'financing',
		'equity' => 'financing',
	];

	/**
	 * Rows read per page.
	 */
	private const PAGE_SIZE = 500;

	/**
	 * The lines key scope of the result row: every profit and loss line.
	 *
	 * @var string
	 */
	public const SCOPE_RESULT = 'result';

	/**
	 * The lines key scope of the depreciation row: the credits on accumulated depreciation accounts.
	 *
	 * @var string
	 */
	public const SCOPE_DEPRECIATION = 'depreciation';

	/**
	 * A lines key: scope, first and last date, joined by a tilde.
	 *
	 * @var string
	 */
	private const LINES_KEY = '/^([A-Za-z0-9._-]{1,64})~(\d{4}-\d{2}-\d{2})~(\d{4}-\d{2}-\d{2})$/';

	/**
	 * Constructor.
	 *
	 * @param StatementCalculator    $statements       The posted-line figures.
	 * @param ObjectServiceInterface $objectService    OpenRegister object service, for the fixed assets.
	 * @param RegisterLocation       $registerLocation Where the register lives.
	 */
	public function __construct(
		private readonly StatementCalculator $statements,
		private readonly ObjectServiceInterface $objectService,
		private readonly RegisterLocation $registerLocation,
	) {
	}//end __construct()

	/**
	 * The cash flow statement of a period, both dates inclusive.
	 *
	 * @param string $administrationId The administration, already checked for access.
	 * @param string $from             First posting date, YYYY-MM-DD.
	 * @param string $to               Last posting date, YYYY-MM-DD.
	 *
	 * @return array<string, mixed> administrationId, from, to, method, operating, investing, financing and
	 *                              unclassified (each rows and total), summary (one row per section and the
	 *                              change in cash), cash (opening, closing, change) and totals.
	 *
	 * @spec openspec/changes/archive/2026-11-24-reporting-cash-flow-statement/tasks.md#task-2.1
	 */
	public function between(string $administrationId, string $from, string $to): array {
		$range    = ['from' => $from, 'to' => $to];
		$period   = $this->statements->cashFlowMovements(administrationId: $administrationId, from: $from, to: $to);
		$opening  = $this->statements->cashFlowMovements(administrationId: $administrationId, from: '', to: self::dayBefore(date: $from));
		$accounts = $this->statements->accountsByNumber(administrationId: $administrationId);
		$split    = $this->splitMovements(
			movements: $period['accounts'],
			context: ['accounts' => $accounts, 'depreciationAccounts' => $this->depreciationAccounts(administrationId: $administrationId), 'range' => $range]
		);

		$figures = ['result' => $period['result'], 'depreciation' => $split['depreciation']];
		$sections = $split['sections'];
		$sections['operating'] = array_merge($this->operatingRows(figures: $figures, range: $range), $sections['operating']);

		$totals      = $this->sectionTotals(sections: $sections);
		$cashChange  = $split['cashChange'];
		$openingCash = self::round(value: -$this->cashBalance(accounts: $accounts, movements: $opening['accounts']));
		$explained   = ($totals['operating'] + $totals['investing'] + $totals['financing'] + $totals['unclassified']);
		$difference  = self::round(value: ($cashChange - $explained));
		$cash        = ['opening' => $openingCash, 'change' => $cashChange, 'difference' => $difference, 'explained' => $explained];

		return [
			'administrationId' => $administrationId,
			'from' => $from,
			'to' => $to,
			'method' => 'indirect',
		] + $this->sectionBlocks(sections: $sections, totals: $totals) + [
			'summary' => $this->summaryRows(totals: $totals, cash: $cash + ['hasUnclassified' => $sections['unclassified'] !== []]),
			'cash' => $this->cashBlock(cash: $cash),
			'totals' => $this->totalsBlock(totals: $totals, cash: $cash),
		];
	}//end between()

	/**
	 * Sort the period's account movements into the statement's sections, and add up
	 * the cash change and the depreciation.
	 *
	 * @param array<string, array<string, float>> $movements The movements by account number.
	 * @param array<string, mixed>                $context   The `accounts`, the `depreciationAccounts` and the `range`.
	 *
	 * @return array{sections: array<string, list<array<string, mixed>>>, depreciation: float, cashChange: float}
	 */
	private function splitMovements(array $movements, array $context): array {
		$sections = ['operating' => [], 'investing' => [], 'financing' => [], 'unclassified' => []];
		$split    = ['sections' => $sections, 'depreciation' => 0.0, 'cashChange' => 0.0];
		foreach ($movements as $number => $movement) {
			$split = $this->place(split: $split, line: $context + ['account' => (string)$number, 'movement' => $movement]);
		}

		return $split;
	}//end splitMovements()

	/**
	 * Place one account's movement: a cash account changes the cash, any other
	 * becomes a row of its section, less the depreciation booked on it.
	 *
	 * @param array<string, mixed> $split The sections, depreciation and cash change so far.
	 * @param array<string, mixed> $line  The `account`, its `movement`, the `accounts`, the `depreciationAccounts` and the `range`.
	 *
	 * @return array<string, mixed> The split.
	 */
	private function place(array $split, array $line): array {
		$record   = ($line['accounts'][$line['account']] ?? []);
		$category = self::category(account: $record);
		if ($category === 'cash') {
			// A debit on a cash account is cash coming in.
			$split['cashChange'] -= $line['movement']['net'];
			return $split;
		}

		return $this->addRow(split: $split, line: $line + ['record' => $record, 'category' => $category]);
	}//end place()

	/**
	 * Add a non-cash account's movement to its section as a row, less the depreciation
	 * booked on it; an account that nets to nothing adds no row.
	 *
	 * @param array<string, mixed> $split The sections, depreciation and cash change so far.
	 * @param array<string, mixed> $line  The place line with the account `record` and `category`.
	 *
	 * @return array<string, mixed> The split.
	 */
	private function addRow(array $split, array $line): array {
		$credit                 = $this->depreciationCredit(category: $line['category'], line: $line);
		$amount                 = ($line['movement']['net'] - $credit);
		$split['depreciation'] += $credit;
		if (abs($amount) < 0.005) {
			return $split;
		}

		$section = (self::SECTION_OF[$line['category']] ?? 'unclassified');
		$split['sections'][$section][] = $this->row(account: $line['account'], record: $line['record'], amount: $amount, range: $line['range']);
		return $split;
	}//end addRow()

	/**
	 * The credit booked on a fixed asset's depreciation account, zero on any other account.
	 *
	 * @param string               $category The account's category.
	 * @param array<string, mixed> $line     The `account`, its `movement` and the `depreciationAccounts`.
	 *
	 * @return float
	 */
	private function depreciationCredit(string $category, array $line): float {
		if ($category === 'fixed-assets' && isset($line['depreciationAccounts'][$line['account']]) === true) {
			return $line['movement']['credit'];
		}

		return 0.0;
	}//end depreciationCredit()

	/**
	 * The operating section's own rows: the result, and the depreciation when there is any.
	 *
	 * @param array<string, float>  $figures The period `result` and the `depreciation`.
	 * @param array<string, string> $range   The `from` and `to` days.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function operatingRows(array $figures, array $range): array {
		$head = ['label' => self::RESULT_LABEL, 'amount' => $figures['result'], 'scope' => self::SCOPE_RESULT];
		$rows = [$this->movementRow(head: $head, range: $range)];
		if (abs($figures['depreciation']) >= 0.005) {
			$head   = ['label' => self::DEPRECIATION_LABEL, 'amount' => $figures['depreciation'], 'scope' => self::SCOPE_DEPRECIATION];
			$rows[] = $this->movementRow(head: $head, range: $range);
		}

		return $rows;
	}//end operatingRows()

	/**
	 * A row that is not one account but a whole movement: the result or the depreciation.
	 *
	 * @param array<string, mixed>  $head  The `label`, the `amount` and the lines `scope`.
	 * @param array<string, string> $range The `from` and `to` days.
	 *
	 * @return array<string, mixed>
	 */
	private function movementRow(array $head, array $range): array {
		return [
			'accountNumber' => null,
			'label' => $head['label'],
			'amount' => self::round(value: $head['amount']),
			'from' => $range['from'],
			'to' => $range['to'],
			'linesKey' => self::linesKey(scope: $head['scope'], from: $range['from'], to: $range['to']),
		];
	}//end movementRow()

	/**
	 * The total of each section.
	 *
	 * @param array<string, list<array<string, mixed>>> $sections The rows by section.
	 *
	 * @return array<string, float>
	 */
	private function sectionTotals(array $sections): array {
		$totals = [];
		foreach ($sections as $name => $rows) {
			$totals[$name] = self::round(value: array_sum(array_column($rows, 'amount')));
		}

		return $totals;
	}//end sectionTotals()

	/**
	 * Each section's rows with its total.
	 *
	 * @param array<string, list<array<string, mixed>>> $sections The rows by section.
	 * @param array<string, float>                      $totals   The total of each section.
	 *
	 * @return array<string, array{rows: list<array<string, mixed>>, total: float}>
	 */
	private function sectionBlocks(array $sections, array $totals): array {
		$blocks = [];
		foreach (['operating', 'investing', 'financing', 'unclassified'] as $name) {
			$blocks[$name] = ['rows' => $sections[$name], 'total' => $totals[$name]];
		}

		return $blocks;
	}//end sectionBlocks()

	/**
	 * One summary row per section (the unclassified one only when it has rows), the cash change
	 * and, when the sections do not explain it, the difference.
	 *
	 * @param array<string, float> $totals The total of each section.
	 * @param array<string, mixed> $cash   The `change`, the `difference` and whether there are unclassified rows.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function summaryRows(array $totals, array $cash): array {
		$summary = [];
		foreach (self::SECTION_LABELS as $name => $label) {
			if ($name !== 'unclassified' || $cash['hasUnclassified'] === true) {
				$summary[] = ['label' => $label, 'amount' => $totals[$name]];
			}
		}

		$summary[] = ['label' => self::CASH_CHANGE_LABEL, 'amount' => self::round(value: $cash['change'])];
		if ($cash['difference'] !== 0.0) {
			$summary[] = ['label' => 'Verschil', 'amount' => $cash['difference']];
		}

		return $summary;
	}//end summaryRows()

	/**
	 * The opening, change and closing cash.
	 *
	 * @param array<string, float> $cash The `opening` and the `change`.
	 *
	 * @return array<string, float>
	 */
	private function cashBlock(array $cash): array {
		return [
			'opening' => $cash['opening'],
			'change' => self::round(value: $cash['change']),
			'closing' => self::round(value: ($cash['opening'] + $cash['change'])),
		];
	}//end cashBlock()

	/**
	 * The totals of the sections, the net cash flow, the cash change and the difference.
	 *
	 * @param array<string, float> $totals The total of each section.
	 * @param array<string, float> $cash   The `explained` cash flow, the `change` and the `difference`.
	 *
	 * @return array<string, float>
	 */
	private function totalsBlock(array $totals, array $cash): array {
		return $totals + [
			'netCashFlow' => self::round(value: $cash['explained']),
			'cashChange' => self::round(value: $cash['change']),
			'difference' => $cash['difference'],
		];
	}//end totalsBlock()

	/**
	 * The account's cash flow category, or an empty string.
	 *
	 * @param array<string, mixed> $account The account record.
	 *
	 * @return string One of CATEGORIES, or ''.
	 */
	private static function category(array $account): string {
		$category = strtolower(trim((string)($account['cashFlowCategory'] ?? '')));
		if (in_array($category, self::CATEGORIES, true) === true) {
			return $category;
		}

		return '';
	}//end category()

	/**
	 * The signed balance (credit positive) of the cash accounts in a set of movements.
	 *
	 * @param array<string, array<string, mixed>>                          $accounts  Account records by number.
	 * @param array<string, array{net: float, credit: float, debit: float}> $movements Movements by account number.
	 *
	 * @return float The credit-positive balance.
	 */
	private function cashBalance(array $accounts, array $movements): float {
		$balance = 0.0;
		foreach ($movements as $number => $movement) {
			if (self::category(account: ($accounts[(string)$number] ?? [])) === 'cash') {
				$balance += $movement['net'];
			}
		}

		return $balance;
	}//end cashBalance()

	/**
	 * The accumulated depreciation accounts the administration's fixed assets name.
	 *
	 * @param string $administrationId The administration.
	 *
	 * @return array<string, true> Account number => true.
	 */
	private function depreciationAccounts(string $administrationId): array {
		$numbers = [];
		foreach ($this->read(schema: 'FixedAsset', filters: ['administrationId' => $administrationId]) as $asset) {
			foreach (['accumulatedDepreciationAccountNumber', 'accumulatedDepAccountNumber'] as $field) {
				$number = trim((string)($asset[$field] ?? ''));
				if ($number !== '') {
					$numbers[$number] = true;
				}
			}
		}

		return $numbers;
	}//end depreciationAccounts()

	/**
	 * One statement row for an account.
	 *
	 * @param string               $account The account number.
	 * @param array<string, mixed> $record  The account record, or [].
	 * @param float                $amount  The cash effect.
	 * @param array{from: string, to: string} $range Start and end of the range behind the figure.
	 *
	 * @return array<string, mixed> accountNumber, accountId, label, amount, from, to.
	 */
	private function row(string $account, array $record, float $amount, array $range): array {
		$from = $range['from'];
		$to   = $range['to'];

		return [
			'accountNumber' => $account,
			'accountId' => (string)($record['@self']['id'] ?? $record['id'] ?? ''),
			'label' => trim($account . ' ' . trim((string)($record['name'] ?? ''))),
			'amount' => self::round(value: $amount),
			'from' => $from,
			'to' => $to,
			'linesKey' => self::linesKey(scope: $account, from: $from, to: $to),
		];
	}//end row()

	/**
	 * Every row of a schema matching the filters, read in pages under the
	 * caller's own access rights; empty when the register cannot be read.
	 *
	 * @param string               $schema  The schema slug.
	 * @param array<string, mixed> $filters Equality filters.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function read(string $schema, array $filters): array {
		$rows = [];
		$offset = 0;
		try {
			do {
				$page = $this->objectService
					->setRegister($this->registerLocation->getRegisterSlug())
					->setSchema($schema)
					->findAll(['limit' => self::PAGE_SIZE, 'offset' => $offset, 'filters' => $filters]);
				$rows = array_merge($rows, self::pageRows(page: $page));
				$offset += self::PAGE_SIZE;
				$fetched = count($page);
			} while ($fetched >= self::PAGE_SIZE);
		} catch (Throwable $e) {
			return [];
		}

		return $rows;
	}//end read()

	/**
	 * The rows of one page as arrays, serialising objects and skipping anything else.
	 *
	 * @param array<int|string, mixed> $page The page as found.
	 *
	 * @return list<array<string, mixed>>
	 */
	private static function pageRows(array $page): array {
		$rows = [];
		foreach ($page as $row) {
			if ($row instanceof JsonSerializable) {
				$row = $row->jsonSerialize();
			}

			if (is_array($row) === true) {
				$rows[] = $row;
			}
		}

		return $rows;
	}//end pageRows()

	/**
	 * The posted ledger lines behind one cash flow figure, from its lines key.
	 *
	 * The lines add up to the figure: an account row lists that account's
	 * lines (without the depreciation credits on an accumulated depreciation
	 * account, which the depreciation row carries), the result row every
	 * profit and loss line, the depreciation row those credits.
	 *
	 * @param string $administrationId The administration, already checked for access.
	 * @param string $key              A row's `linesKey`: scope~from~to.
	 *
	 * @return array<string, mixed> scope, from, to, lines and total.
	 *
	 * @throws StatementRefusedException When the key is malformed or its range is.
	 *
	 * @spec openspec/changes/archive/2026-11-24-reporting-cash-flow-statement/tasks.md#task-3.1
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) StatementPeriods is pure period arithmetic; it holds no state.
	 */
	public function lines(string $administrationId, string $key): array {
		if (preg_match(self::LINES_KEY, $key, $match) !== 1) {
			throw new StatementRefusedException(slug: 'statement-key-malformed', message: 'key must be scope~from~to.');
		}

		[, $scope, $from, $to] = $match;
		StatementPeriods::assertRange(from: $from, to: $to);

		$lines = $this->linesOfScope(administrationId: $administrationId, scope: $scope, period: ['from' => $from, 'to' => $to]);

		return [
			'administrationId' => $administrationId,
			'scope' => $scope,
			'from' => $from,
			'to' => $to,
			'lines' => $lines,
			'total' => self::round(value: array_sum(array_column($lines, 'amount'))),
		];
	}//end lines()

	/**
	 * The posted ledger lines of one scope: every profit and loss line for the
	 * result, the depreciation credits for depreciation, else the account's
	 * lines without the depreciation credits on an accumulated depreciation account.
	 *
	 * @param string                          $administrationId The administration.
	 * @param string                          $scope            An account number, or the result or depreciation scope.
	 * @param array{from: string, to: string} $period           The range.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function linesOfScope(string $administrationId, string $scope, array $period): array {
		if ($scope === self::SCOPE_RESULT) {
			return $this->statements->linesBetween(administrationId: $administrationId, accounts: [], class: 'pnl', period: $period)['lines'];
		}

		$depreciationAccounts = $this->depreciationAccounts(administrationId: $administrationId);
		if ($scope === self::SCOPE_DEPRECIATION) {
			return $this->depreciationLines(administrationId: $administrationId, accounts: $depreciationAccounts, period: $period);
		}

		$found = $this->statements->linesBetween(
			administrationId: $administrationId,
			accounts: [$scope],
			class: 'balance',
			period: $period
		);
		$lines = $found['lines'];
		if (isset($depreciationAccounts[$scope]) === true) {
			$lines = array_values(array_filter($lines, static fn (array $line): bool => $line['amount'] < 0.0));
		}

		return $lines;
	}//end linesOfScope()

	/**
	 * The depreciation credits posted on the accumulated depreciation accounts.
	 *
	 * @param string                          $administrationId The administration.
	 * @param array<string, true>             $accounts         The accumulated depreciation accounts, by number.
	 * @param array{from: string, to: string} $period           The range.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function depreciationLines(string $administrationId, array $accounts, array $period): array {
		if ($accounts === []) {
			return [];
		}

		$found = $this->statements->linesBetween(
			administrationId: $administrationId,
			accounts: array_keys($accounts),
			class: 'balance',
			period: $period
		);

		return array_values(array_filter($found['lines'], static fn (array $line): bool => $line['amount'] > 0.0));
	}//end depreciationLines()

	/**
	 * A row's lines key.
	 *
	 * @param string $scope An account number, or the result or depreciation scope.
	 * @param string $from  First date.
	 * @param string $to    Last date.
	 *
	 * @return string scope~from~to.
	 *
	 * @spec openspec/changes/archive/2026-11-24-reporting-cash-flow-statement/tasks.md#task-3.1
	 */
	public static function linesKey(string $scope, string $from, string $to): string {
		return $scope.'~'.$from.'~'.$to;
	}//end linesKey()

	/**
	 * The day before a date.
	 *
	 * @param string $date YYYY-MM-DD.
	 *
	 * @return string YYYY-MM-DD.
	 */
	private static function dayBefore(string $date): string {
		return (new DateTimeImmutable($date, new DateTimeZone('UTC')))->modify('-1 day')->format('Y-m-d');
	}//end dayBefore()

	/**
	 * Round to cents, without negative zero.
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
