<?php

/**
 * Profit and loss and balance sheet figures from posted ledger lines.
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
 * @spec openspec/changes/archive/2026-11-24-reporting-financial-statements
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
use OCA\Shillinq\Service\FiscalYearContextService;
use OCA\Shillinq\Service\RegisterLocation;
use OCA\Shillinq\Util\ObjectIdentifier;
use Throwable;

/**
 * The one source of statement figures for the pages and the documents.
 *
 * It reads the `GLLine` records whose `countsInResult` stamp is true (posted,
 * not reversed), dates each by its transaction's `postingDate`, and sums
 * `signedAmount` (credit positive) per account. Stored account balances are
 * never read. `resultsBetween` covers the profit and loss accounts of a date
 * range; `balancesAsOf` covers the balance accounts up to a date and adds the
 * running result of the fiscal year to equity, so the sheet balances.
 *
 * Reads are cached per administration for the life of the request, so a
 * comparison column or a second statement does not read the ledger again.
 *
 * @spec openspec/changes/archive/2026-11-24-reporting-financial-statements
 *
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) Profit and loss, balance sheet and cash flow movements share one ledger read.
 */
class StatementCalculator {

	/**
	 * Rows read per page.
	 */
	private const PAGE_SIZE = 500;

	/**
	 * A statement figure's lines key: account~from~to.
	 */
	private const ACCOUNT_LINES_KEY = '/^([A-Za-z0-9._-]{1,64})~(\d{4}-\d{2}-\d{2})~(\d{4}-\d{2}-\d{2})$/';

	/**
	 * A trial balance line's object id, the key its row route carries.
	 */
	private const OBJECT_ID_KEY = '/^[A-Za-z0-9-]{1,64}$/';

	/**
	 * The equity line carrying the result of the fiscal year so far.
	 */
	public const RUNNING_RESULT_LABEL = 'Resultaat lopend boekjaar';

	/**
	 * The equity line carrying results of earlier years not yet closed.
	 */
	public const EARLIER_RESULT_LABEL = 'Onverdeeld resultaat voorgaande boekjaren';

	/**
	 * Account types read as revenue or expense (Dutch accepted on read).
	 */
	private const PNL_TYPES = [
		'revenue' => 'revenue',
		'income' => 'revenue',
		'opbrengsten' => 'revenue',
		'baten' => 'revenue',
		'expenses' => 'expense',
		'expense' => 'expense',
		'kosten' => 'expense',
		'lasten' => 'expense',
	];

	/**
	 * Account types read as assets, liabilities or equity (Dutch accepted on read).
	 */
	private const BALANCE_TYPES = [
		'assets' => 'assets',
		'asset' => 'assets',
		'activa' => 'assets',
		'liabilities' => 'liabilities',
		'liability' => 'liabilities',
		'debts' => 'liabilities',
		'vreemd-vermogen' => 'liabilities',
		'equity' => 'equity',
		'eigen-vermogen' => 'equity',
	];

	/**
	 * Counting lines per administration: accountNumber, class, date, amount,
	 * and whether the line belongs to a year-closing entry.
	 *
	 * @var array<string, array<int, array<string, mixed>>> Each: account, class, date, amount, closing, id, transactionId, description.
	 */
	private array $lines = [];

	/**
	 * Ids of the posted year-closing transactions per administration.
	 *
	 * @var array<string, array<string, true>>
	 */
	private array $closing = [];

	/**
	 * Accounts per administration: accountNumber => row.
	 *
	 * @var array<string, array<string, array<string, mixed>>>
	 */
	private array $accounts = [];

	/**
	 * Constructor.
	 *
	 * @param ObjectServiceInterface   $objectService    OpenRegister object service.
	 * @param RegisterLocation         $registerLocation Where the register lives.
	 * @param FiscalYearContextService $fiscalYears      Fiscal year windows of an administration.
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
		private readonly RegisterLocation $registerLocation,
		private readonly FiscalYearContextService $fiscalYears,
	) {
	}//end __construct()

	/**
	 * The profit and loss over a date range, both dates inclusive.
	 *
	 * Revenue is shown credit positive, expenses debit positive, and the
	 * result is revenue minus expenses. An account whose type is neither
	 * revenue nor expense goes where its balance puts it.
	 *
	 * @param string $administrationId The administration, already checked for access.
	 * @param string $from             First posting date, YYYY-MM-DD.
	 * @param string $to               Last posting date, YYYY-MM-DD.
	 *
	 * @return array<string, mixed> from, to, revenue, expense (rows of accountNumber, label, amount, from, to) and totals.
	 *
	 * @spec openspec/changes/archive/2026-11-24-reporting-financial-statements
	 */
	public function resultsBetween(string $administrationId, string $from, string $to): array {
		$sums = $this->sumPerAccount(administrationId: $administrationId, window: ['class' => 'pnl', 'from' => $from, 'to' => $to]);

		$sections = ['revenue' => [], 'expense' => []];
		foreach ($sums as $number => $signed) {
			// Numeric account numbers come back from array keys as int.
			$account = (string)$number;
			$type = $this->accountType(administrationId: $administrationId, account: $account);
			$section = $this->section(
				layout: ['types' => self::PNL_TYPES, 'bySign' => ['revenue', 'expense']],
				account: ['type' => $type, 'signed' => $signed]
			);
			$amount = $signed;
			if ($section === 'expense') {
				$amount = -$signed;
			}

			$sections[$section][] = $this->row(administrationId: $administrationId, account: $account, amount: $amount, range: ['from' => $from, 'to' => $to]);
		}

		$revenue = $this->total(rows: $sections['revenue']);
		$expense = $this->total(rows: $sections['expense']);

		return [
			'administrationId' => $administrationId,
			'from' => $from,
			'to' => $to,
			'revenue' => $sections['revenue'],
			'expense' => $sections['expense'],
			'totals' => [
				'revenue' => $revenue,
				'expense' => $expense,
				'result' => self::round(value: ($revenue - $expense)),
			],
		];
	}//end resultsBetween()

	/**
	 * The balance sheet at the end of a date.
	 *
	 * Balance accounts carry every counting line up to and including the
	 * date. Equity gains a "Resultaat lopend boekjaar" line with the profit
	 * and loss from the start of the fiscal year to the date; it is left out
	 * only when that year is closed and its closing entries have already
	 * brought the result to zero. Profit and loss left over from earlier
	 * years that were never closed shows as its own equity line, so assets
	 * always equal liabilities plus equity.
	 *
	 * @param string $administrationId The administration, already checked for access.
	 * @param string $asOf             The date, YYYY-MM-DD.
	 *
	 * @return array<string, mixed> asOf, fiscalYearStart, yearClosed, assets, liabilities, equity and totals.
	 *
	 * @spec openspec/changes/archive/2026-11-24-reporting-financial-statements
	 */
	public function balancesAsOf(string $administrationId, string $asOf): array {
		$yearStart = $this->fiscalYearStart(administrationId: $administrationId, asOf: $asOf);
		$sections = $this->balanceSheetSections(administrationId: $administrationId, range: ['from' => $yearStart, 'to' => $asOf]);

		$yearClosed = $this->yearClosed(administrationId: $administrationId, asOf: $asOf);
		$earlier = $this->resultTotal(administrationId: $administrationId, from: '', to: self::dayBefore(date: $yearStart));
		if (abs($earlier) >= 0.005) {
			$sections['equity'][] = ['accountNumber' => null, 'label' => self::EARLIER_RESULT_LABEL, 'amount' => $earlier, 'from' => null, 'to' => null];
		}

		$running = $this->resultTotal(administrationId: $administrationId, from: $yearStart, to: $asOf);
		if ($yearClosed === false || abs($running) >= 0.005) {
			$sections['equity'][] = [
				'accountNumber' => null,
				'label' => self::RUNNING_RESULT_LABEL,
				'amount' => $running,
				'from' => $yearStart,
				'to' => $asOf,
			];
		}

		$assets = $this->total(rows: $sections['assets']);
		$liabilities = $this->total(rows: $sections['liabilities']);
		$equity = $this->total(rows: $sections['equity']);

		return [
			'administrationId' => $administrationId,
			'asOf' => $asOf,
			'fiscalYearStart' => $yearStart,
			'yearClosed' => $yearClosed,
			'assets' => $sections['assets'],
			'liabilities' => $sections['liabilities'],
			'equity' => $sections['equity'],
			'totals' => [
				'assets' => $assets,
				'liabilities' => $liabilities,
				'equity' => $equity,
				'liabilitiesAndEquity' => self::round(value: ($liabilities + $equity)),
				'difference' => self::round(value: ($assets - $liabilities - $equity)),
			],
		];
	}//end balancesAsOf()

	/**
	 * The balance accounts placed in the assets, liabilities and equity
	 * sections, each with its counting lines up to and including the date.
	 *
	 * @param string                $administrationId The administration, already checked for access.
	 * @param array<string, string> $range            from (the fiscal year start) and to (the date).
	 *
	 * @return array<string, list<array<string, mixed>>> assets, liabilities and equity rows.
	 *
	 * @spec openspec/changes/archive/2026-11-24-reporting-financial-statements
	 */
	private function balanceSheetSections(string $administrationId, array $range): array {
		$sums = $this->sumPerAccount(administrationId: $administrationId, window: ['class' => 'balance', 'from' => '', 'to' => $range['to']]);

		$sections = ['assets' => [], 'liabilities' => [], 'equity' => []];
		foreach ($sums as $number => $signed) {
			// Numeric account numbers come back from array keys as int.
			$account = (string)$number;
			$type = $this->accountType(administrationId: $administrationId, account: $account);
			$section = $this->section(
				layout: ['types' => self::BALANCE_TYPES, 'bySign' => ['liabilities', 'assets']],
				account: ['type' => $type, 'signed' => $signed]
			);
			$amount = $signed;
			if ($section === 'assets') {
				$amount = -$signed;
			}

			$sections[$section][] = $this->row(
				administrationId: $administrationId,
				account: $account,
				amount: $amount,
				range: $range
			);
		}

		return $sections;
	}//end balanceSheetSections()

	/**
	 * The first day of the fiscal year the date falls in.
	 *
	 * Read from the administration's fiscal year start; 1 January of the
	 * date's year when the administration cannot be read.
	 *
	 * @param string $administrationId The administration.
	 * @param string $asOf             The date, YYYY-MM-DD.
	 *
	 * @return string YYYY-MM-DD.
	 *
	 * @spec openspec/changes/archive/2026-11-24-reporting-financial-statements
	 */
	public function fiscalYearStart(string $administrationId, string $asOf): string {
		$fallback = substr($asOf, 0, 4) . '-01-01';
		$administration = $this->administration(administrationId: $administrationId);
		if ($administration === null) {
			return $fallback;
		}

		try {
			$reference = new DateTimeImmutable($asOf, new DateTimeZone('UTC'));
			$year = $this->fiscalYears->fiscalYearFor(administration: $administration, now: $reference);
			$window = $this->fiscalYears->windowForFiscalYear(administration: $administration, fiscalYear: $year);
		} catch (Throwable $e) {
			return $fallback;
		}

		return (string)($window['startDate'] ?? $fallback);
	}//end fiscalYearStart()

	/**
	 * The movements behind a cash flow statement over a date range, both
	 * dates inclusive, without year-closing entries.
	 *
	 * A closing entry only moves the result from the profit and loss accounts
	 * to equity, so it is no cash flow; leaving it out on both sides keeps the
	 * period result and the equity movement as they were before the close.
	 * Each balance account carries its net movement (credit positive) and its
	 * credit and debit totals, which the cash flow needs to tell depreciation
	 * from investment on the same account.
	 *
	 * @param string $administrationId The administration, already checked for access.
	 * @param string $from             First posting date, YYYY-MM-DD; empty for no lower bound.
	 * @param string $to               Last posting date, YYYY-MM-DD.
	 *
	 * @return array{result: float, accounts: array<string, array{net: float, credit: float, debit: float}>}
	 *
	 * @spec openspec/changes/archive/2026-11-24-reporting-cash-flow-statement/tasks.md#task-2.1
	 */
	public function cashFlowMovements(string $administrationId, string $from, string $to): array {
		$result = 0.0;
		$accounts = [];
		foreach ($this->countingLines(administrationId: $administrationId) as $line) {
			if (self::outsideMovementWindow(line: $line, from: $from, to: $to) === true) {
				continue;
			}

			if ($line['class'] === 'pnl') {
				$result += $line['amount'];
				continue;
			}

			$accounts[$line['account']] = self::withMovement(movement: ($accounts[$line['account']] ?? null), amount: $line['amount']);
		}

		ksort($accounts, SORT_STRING);
		$rounded = [];
		foreach ($accounts as $number => $movement) {
			$rounded[(string)$number] = [
				'net' => self::round(value: $movement['net']),
				'credit' => self::round(value: $movement['credit']),
				'debit' => self::round(value: $movement['debit']),
			];
		}

		return ['result' => self::round(value: $result), 'accounts' => $rounded];
	}//end cashFlowMovements()

	/**
	 * Whether a ledger line is a closing entry or falls outside the from/to window.
	 *
	 * @param array{closing: bool, date: string} $line The ledger line.
	 * @param string                             $from First posting date; empty for no lower bound.
	 * @param string                             $to   Last posting date.
	 *
	 * @return bool True when the line is left out of a cash flow movement.
	 */
	private static function outsideMovementWindow(array $line, string $from, string $to): bool {
		return $line['closing'] === true || $line['date'] > $to || ($from !== '' && $line['date'] < $from);
	}//end outsideMovementWindow()

	/**
	 * An account's movement with one more line added: net, and credit or debit by sign.
	 *
	 * @param array{net: float, credit: float, debit: float}|null $movement The movement so far, null for a first line.
	 * @param float                                               $amount   The line amount, credit positive.
	 *
	 * @return array{net: float, credit: float, debit: float}
	 */
	private static function withMovement(?array $movement, float $amount): array {
		$movement ??= ['net' => 0.0, 'credit' => 0.0, 'debit' => 0.0];
		$movement['net'] += $amount;
		$side = 'debit';
		if ($amount >= 0.0) {
			$side = 'credit';
		}

		$movement[$side] += abs($amount);
		return $movement;
	}//end withMovement()

	/**
	 * The posted ledger lines behind one statement figure.
	 *
	 * The same lines the figures are summed from: posted, counting, not part
	 * of a year-closing entry, dated by their transaction. A figure names its
	 * accounts, or a line class (`pnl` for the result) when it has no single
	 * account. Each line carries its transaction, so it opens its posting.
	 *
	 * @param string       $administrationId The administration, already checked for access.
	 * @param list<string> $accounts         Account numbers; empty for every account of the class.
	 * @param string       $class            `pnl`, `balance`, or empty for both.
	 * @param array{from: string, to: string} $period First posting date, YYYY-MM-DD (empty for no lower bound),
	 *                                               and last posting date, YYYY-MM-DD.
	 *
	 * @return array{lines: list<array<string, mixed>>, total: float} Lines in date and account order, and their credit-positive sum.
	 *
	 * @spec openspec/changes/archive/2026-11-24-reporting-cash-flow-statement/tasks.md#task-3.1
	 */
	public function linesBetween(string $administrationId, array $accounts, string $class, array $period): array {
		$wanted = array_fill_keys(array_map('strval', $accounts), true);
		$names = $this->accountRows(administrationId: $administrationId);
		$lines = [];
		$total = 0.0;
		foreach ($this->countingLines(administrationId: $administrationId) as $line) {
			$scope = ['wanted' => $wanted, 'class' => $class];
			if (self::inPeriod(line: $line, period: $period) === false || self::inScope(line: $line, scope: $scope) === false) {
				continue;
			}

			$total += $line['amount'];
			$lines[] = self::lineRow(line: $line, names: $names, sign: 1.0);
		}

		usort(
			$lines,
			static function (array $left, array $right): int {
				return [$left['date'], $left['accountNumber'], $left['id']] <=> [$right['date'], $right['accountNumber'], $right['id']];
			}
		);

		return ['lines' => $lines, 'total' => self::round(value: $total)];
	}//end linesBetween()

	/**
	 * Whether a counting line falls inside the period and is not a closing line.
	 *
	 * @param array<string, mixed> $line   The counting line.
	 * @param array<string, mixed> $period Keys from, to (YYYY-MM-DD; an empty from is open).
	 *
	 * @return bool
	 */
	private static function inPeriod(array $line, array $period): bool {
		$from = (string)$period['from'];
		return $line['closing'] !== true && $line['date'] <= (string)$period['to'] && ($from === '' || $line['date'] >= $from);
	}//end inPeriod()

	/**
	 * Whether a counting line is on a wanted account (none given: any) and of the wanted class (empty: any).
	 *
	 * @param array<string, mixed> $line  The counting line.
	 * @param array<string, mixed> $scope Keys wanted (account numbers as keys) and class.
	 *
	 * @return bool
	 */
	private static function inScope(array $line, array $scope): bool {
		if ($scope['wanted'] !== [] && isset($scope['wanted'][$line['account']]) === false) {
			return false;
		}

		return $scope['class'] === '' || $line['class'] === $scope['class'];
	}//end inScope()

	/**
	 * The key that opens the posted lines behind one account figure.
	 *
	 * @param string $account The account number.
	 * @param string $from    First posting date, YYYY-MM-DD.
	 * @param string $to      Last posting date, YYYY-MM-DD.
	 *
	 * @return string account~from~to.
	 *
	 * @spec openspec/changes/archive/2026-11-24-reporting-financial-statements/tasks.md#task-2.3
	 */
	public static function accountLinesKey(string $account, string $from, string $to): string {
		return $account.'~'.$from.'~'.$to;
	}//end accountLinesKey()

	/**
	 * The posted lines behind one account figure (REQ-RFS-003).
	 *
	 * The key is a statement row's `linesKey` (account~from~to), or the id
	 * of one of the administration's trial balance lines, whose account and
	 * period then name the lines. Together the lines add up to the figure.
	 *
	 * @param string $administrationId The administration, already checked for access.
	 * @param string $key              account~from~to, or a trial balance line id.
	 *
	 * @return array<string, mixed> administrationId, accountNumber, from, to, periodId, lines and total.
	 *
	 * @throws StatementRefusedException When the key is malformed, its range is, or no such trial balance line exists.
	 *
	 * @spec openspec/changes/archive/2026-11-24-reporting-financial-statements/tasks.md#task-2.3
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) StatementPeriods is pure period arithmetic; it holds no state.
	 */
	public function accountLines(string $administrationId, string $key): array {
		if (preg_match(self::ACCOUNT_LINES_KEY, $key, $match) === 1) {
			[, $account, $from, $to] = $match;
			StatementPeriods::assertRange(from: $from, to: $to);
			$found = $this->linesBetween(administrationId: $administrationId, accounts: [$account], class: '', period: ['from' => $from, 'to' => $to]);
			$lines = $found['lines'];
			if ($this->shownDebitPositive(administrationId: $administrationId, account: $account, signed: $found['total']) === true) {
				$lines = self::flipped(lines: $lines);
			}

			return [
				'administrationId' => $administrationId,
				'accountNumber' => $account,
				'from' => $from,
				'to' => $to,
				'periodId' => null,
				'lines' => $lines,
				'total' => self::round(value: array_sum(array_column($lines, 'amount'))),
			];
		}

		if (preg_match(self::OBJECT_ID_KEY, $key) !== 1) {
			throw new StatementRefusedException(slug: 'statement-key-malformed', message: 'key must be account~from~to or a trial balance line id.');
		}

		return $this->trialBalanceLineLines(administrationId: $administrationId, lineId: $key);
	}//end accountLines()

	/**
	 * The posted lines of a trial balance line's account in its period.
	 *
	 * @param string $administrationId The administration, already checked for access.
	 * @param string $lineId           The trial balance line's id.
	 *
	 * @return array<string, mixed> administrationId, accountNumber, from, to, periodId, lines and total.
	 *
	 * @throws StatementRefusedException When the administration has no such trial balance line.
	 *
	 * @spec openspec/changes/archive/2026-11-24-reporting-financial-statements/tasks.md#task-2.3
	 */
	private function trialBalanceLineLines(string $administrationId, string $lineId): array {
		$target = $this->trialBalanceLineTarget(administrationId: $administrationId, lineId: $lineId);
		$lines  = $this->periodAccountLines(administrationId: $administrationId, target: $target);

		return [
			'administrationId' => $administrationId,
			'accountNumber' => $target['account'],
			'from' => null,
			'to' => null,
			'periodId' => $target['period'],
			'lines' => $lines,
			'total' => self::round(value: array_sum(array_column($lines, 'amount'))),
		];
	}//end trialBalanceLineLines()

	/**
	 * The account and period of one of the administration's trial balance lines.
	 *
	 * @param string $administrationId The administration, already checked for access.
	 * @param string $lineId           The trial balance line's id.
	 *
	 * @return array{account: string, period: string} The line's account number and period id.
	 *
	 * @throws StatementRefusedException When the administration has no such trial balance line.
	 *
	 * @spec openspec/changes/archive/2026-11-24-reporting-financial-statements/tasks.md#task-2.3
	 */
	private function trialBalanceLineTarget(string $administrationId, string $lineId): array {
		$account = '';
		$period = '';
		foreach ($this->read(schema: 'TrialBalanceLine', filters: ['administrationId' => $administrationId]) as $row) {
			if ((string)($row['@self']['id'] ?? $row['id'] ?? '') === $lineId) {
				$account = trim((string)($row['accountNumber'] ?? ''));
				$period = trim((string)($row['periodId'] ?? ''));
				break;
			}
		}

		if ($account === '' || $period === '') {
			throw new StatementRefusedException(slug: 'statement-line-not-found', message: 'No such trial balance line.');
		}

		return ['account' => $account, 'period' => $period];
	}//end trialBalanceLineTarget()

	/**
	 * The listed counting lines of one account in one period, debit positive, by date.
	 *
	 * @param string                                  $administrationId The administration, already checked for access.
	 * @param array{account: string, period: string} $target           The account number and period id.
	 *
	 * @return list<array<string, mixed>> The listed lines.
	 *
	 * @spec openspec/changes/archive/2026-11-24-reporting-financial-statements/tasks.md#task-2.3
	 */
	private function periodAccountLines(string $administrationId, array $target): array {
		$names = $this->accountRows(administrationId: $administrationId);
		$lines = [];
		foreach ($this->countingLines(administrationId: $administrationId) as $line) {
			if ($line['account'] !== $target['account'] || $line['period'] !== $target['period']) {
				continue;
			}

			$lines[] = self::lineRow(line: $line, names: $names, sign: -1.0);
		}

		usort(
			$lines,
			static function (array $left, array $right): int {
				return [$left['date'], $left['id']] <=> [$right['date'], $right['id']];
			}
		);

		return $lines;
	}//end periodAccountLines()

	/**
	 * One listed ledger line.
	 *
	 * @param array<string, mixed>                $line  A counting line.
	 * @param array<string, array<string, mixed>> $names The administration's accounts by number.
	 * @param float                               $sign  1.0 for credit positive, -1.0 for debit positive.
	 *
	 * @return array<string, mixed> id, transactionId, date, accountNumber, account, description, amount.
	 *
	 * @spec openspec/changes/archive/2026-11-24-reporting-financial-statements/tasks.md#task-2.3
	 */
	private static function lineRow(array $line, array $names, float $sign): array {
		return [
			'id' => $line['id'],
			'transactionId' => $line['transactionId'],
			'date' => $line['date'],
			'accountNumber' => $line['account'],
			'account' => trim($line['account'].' '.trim((string)($names[$line['account']]['name'] ?? ''))),
			'description' => $line['description'],
			'amount' => self::round(value: ($sign * $line['amount'])),
		];
	}//end lineRow()

	/**
	 * Whether a statement shows the account debit positive: an expense or
	 * asset account, or an account of no known type whose balance is a debit,
	 * as the statement sections place it.
	 *
	 * @param string $administrationId The administration.
	 * @param string $account          The account number.
	 * @param float  $signed           The credit-positive sum of its lines.
	 *
	 * @return bool True for debit positive.
	 *
	 * @spec openspec/changes/archive/2026-11-24-reporting-financial-statements/tasks.md#task-2.3
	 */
	private function shownDebitPositive(string $administrationId, string $account, float $signed): bool {
		$type = $this->accountType(administrationId: $administrationId, account: $account);
		$section = (self::PNL_TYPES[$type] ?? self::BALANCE_TYPES[$type] ?? null);
		if ($section !== null) {
			return $section === 'expense' || $section === 'assets';
		}

		return $signed < 0.0;
	}//end shownDebitPositive()

	/**
	 * The lines with their amounts debit positive.
	 *
	 * @param list<array<string, mixed>> $lines Lines with credit-positive amounts.
	 *
	 * @return list<array<string, mixed>> The same lines, amounts negated.
	 *
	 * @spec openspec/changes/archive/2026-11-24-reporting-financial-statements/tasks.md#task-2.3
	 */
	private static function flipped(array $lines): array {
		return array_map(
			static function (array $line): array {
				$line['amount'] = self::round(value: -(float)$line['amount']);
				return $line;
			},
			$lines
		);
	}//end flipped()

	/**
	 * The administration's account records by account number.
	 *
	 * @param string $administrationId The administration, already checked for access.
	 *
	 * @return array<string, array<string, mixed>>
	 *
	 * @spec openspec/changes/archive/2026-11-24-reporting-cash-flow-statement/tasks.md#task-2.1
	 */
	public function accountsByNumber(string $administrationId): array {
		return $this->accountRows(administrationId: $administrationId);
	}//end accountsByNumber()

	/**
	 * The signed sum per account of one class within a range.
	 *
	 * @param string               $administrationId The administration.
	 * @param array<string, string> $window           Keys: class (pnl or balance), from (first date, inclusive; empty: no lower bound), to (last date).
	 *
	 * @return array<string, float> accountNumber => signed sum, sorted by account number.
	 */
	private function sumPerAccount(string $administrationId, array $window): array {
		$class = (string)$window['class'];
		$from  = (string)$window['from'];
		$to    = (string)$window['to'];
		$sums  = [];
		foreach ($this->countingLines(administrationId: $administrationId) as $line) {
			if ($line['class'] !== $class || $line['date'] > $to || ($from !== '' && $line['date'] < $from)) {
				continue;
			}

			$sums[$line['account']] = (($sums[$line['account']] ?? 0.0) + $line['amount']);
		}

		ksort($sums, SORT_STRING);

		return array_filter($sums, static fn (float $sum): bool => abs($sum) >= 0.005);
	}//end sumPerAccount()

	/**
	 * The result (credit positive) of the profit and loss lines in a range.
	 *
	 * @param string $administrationId The administration.
	 * @param string $from             First date, inclusive; empty for no lower bound.
	 * @param string $to               Last date, inclusive.
	 *
	 * @return float The result.
	 */
	private function resultTotal(string $administrationId, string $from, string $to): float {
		$window = ['class' => 'pnl', 'from' => $from, 'to' => $to];

		return self::round(value: array_sum($this->sumPerAccount(administrationId: $administrationId, window: $window)));
	}//end resultTotal()

	/**
	 * Whether a closed fiscal year of the administration contains the date.
	 *
	 * @param string $administrationId The administration.
	 * @param string $asOf             The date.
	 *
	 * @return bool True when that year is closed.
	 */
	private function yearClosed(string $administrationId, string $asOf): bool {
		foreach ($this->read(schema: 'FiscalYear', filters: ['administrationId' => $administrationId]) as $year) {
			$start = substr((string)($year['startDate'] ?? ''), 0, 10);
			$end = substr((string)($year['endDate'] ?? ''), 0, 10);
			if ($start !== '' && $end !== '' && $start <= $asOf && $asOf <= $end) {
				return ($year['state'] ?? '') === 'closed';
			}
		}

		return false;
	}//end yearClosed()

	/**
	 * The lines that count, dated by their posted transaction (cached).
	 *
	 * @param string $administrationId The administration.
	 *
	 * @return array<int, array<string, mixed>> Each: account, class, date, amount, closing, id, transactionId, description.
	 */
	private function countingLines(string $administrationId): array {
		if (isset($this->lines[$administrationId]) === true) {
			return $this->lines[$administrationId];
		}

		$dates = $this->postingDates(administrationId: $administrationId);
		$lines = [];
		foreach ($this->read(schema: 'GLLine', filters: ['administrationId' => $administrationId]) as $line) {
			$date = ($dates[(string)($line['transactionId'] ?? '')] ?? null);
			$account = trim((string)($line['accountNumber'] ?? ''));
			if (($line['countsInResult'] ?? null) !== true || $date === null || $account === '') {
				continue;
			}

			$lines[] = [
				'account' => $account,
				'class' => $this->lineClass(administrationId: $administrationId, line: $line, account: $account),
				'date' => $date,
				'amount' => self::signedAmount(line: $line),
				'closing' => isset($this->closing[$administrationId][(string)($line['transactionId'] ?? '')]),
				'id' => (string)($line['@self']['id'] ?? $line['id'] ?? ''),
				'transactionId' => (string)($line['transactionId'] ?? ''),
				'description' => trim((string)($line['description'] ?? '')),
				'period' => trim((string)($line['periodId'] ?? '')),
			];
		}

		$this->lines[$administrationId] = $lines;

		return $lines;
	}//end countingLines()

	/**
	 * Posting date per posted transaction of the administration; notes the
	 * year-closing ones (`journalType` closing) on the way.
	 *
	 * @param string $administrationId The administration.
	 *
	 * @return array<string, string> Transaction id => YYYY-MM-DD.
	 */
	private function postingDates(string $administrationId): array {
		$dates = [];
		$this->closing[$administrationId] = [];
		foreach ($this->read(schema: 'GLTransaction', filters: ['administrationId' => $administrationId, 'state' => 'posted']) as $transaction) {
			$id = (string)($transaction['@self']['id'] ?? $transaction['id'] ?? '');
			$date = substr((string)($transaction['postingDate'] ?? ''), 0, 10);
			if ($id !== '' && $date !== '') {
				$dates[$id] = $date;
				if (($transaction['journalType'] ?? '') === 'closing') {
					$this->closing[$administrationId][$id] = true;
				}
			}
		}

		return $dates;
	}//end postingDates()

	/**
	 * The line's class as stamped; from its account's type when unstamped.
	 *
	 * @param string               $administrationId The administration.
	 * @param array<string, mixed> $line             The line.
	 * @param string               $account          Its account number.
	 *
	 * @return string pnl or balance.
	 */
	private function lineClass(string $administrationId, array $line, string $account): string {
		$stamped = ($line['accountClass'] ?? null);
		if ($stamped === 'pnl' || $stamped === 'balance') {
			return $stamped;
		}

		if (isset(self::PNL_TYPES[$this->accountType(administrationId: $administrationId, account: $account)]) === true) {
			return 'pnl';
		}

		return 'balance';
	}//end lineClass()

	/**
	 * The statement section of an account: by its type, else by its sign.
	 *
	 * @param array<string, mixed> $layout  Keys: types (account type => section), bySign (section for a credit balance, for a debit balance).
	 * @param array<string, mixed> $account Keys: type (the account's type), signed (the account's signed sum).
	 *
	 * @return string The section.
	 */
	private function section(array $layout, array $account): string {
		$types  = $layout['types'];
		$bySign = $layout['bySign'];
		$type   = (string)$account['type'];
		$signed = (float)$account['signed'];
		if (isset($types[$type]) === true) {
			return $types[$type];
		}

		if ($signed >= 0.0) {
			return $bySign[0];
		}

		return $bySign[1];
	}//end section()

	/**
	 * The line's amount, credit positive; from side and amount when not materialised.
	 *
	 * @param array<string, mixed> $line The line.
	 *
	 * @return float The signed amount.
	 */
	private static function signedAmount(array $line): float {
		if (is_numeric($line['signedAmount'] ?? null) === true) {
			return (float)$line['signedAmount'];
		}

		$amount = 0.0;
		if (is_numeric($line['amount'] ?? null) === true) {
			$amount = (float)$line['amount'];
		}

		if (($line['side'] ?? '') === 'credit') {
			return $amount;
		}

		return -$amount;
	}//end signedAmount()

	/**
	 * One statement row.
	 *
	 * @param string $administrationId The administration.
	 * @param string $account          The account number.
	 * @param float  $amount           The amount as shown.
	 * @param array{from: string, to: string} $range Start and end of the range behind the figure.
	 *
	 * @return array<string, mixed> accountNumber, label, amount, from, to.
	 */
	private function row(string $administrationId, string $account, float $amount, array $range): array {
		$from = $range['from'];
		$to   = $range['to'];
		$name = trim((string)($this->accountRows(administrationId: $administrationId)[$account]['name'] ?? ''));

		return [
			'accountNumber' => $account,
			'label' => trim($account . ' ' . $name),
			'amount' => self::round(value: $amount),
			'from' => $from,
			'to' => $to,
			'linesKey' => self::accountLinesKey(account: $account, from: $from, to: $to),
		];
	}//end row()

	/**
	 * The lower-cased type of an account, or an empty string.
	 *
	 * @param string $administrationId The administration.
	 * @param string $account          The account number.
	 *
	 * @return string The type.
	 */
	private function accountType(string $administrationId, string $account): string {
		$row = ($this->accountRows(administrationId: $administrationId)[$account] ?? []);

		return strtolower(trim((string)($row['accountType'] ?? $row['type'] ?? '')));
	}//end accountType()

	/**
	 * The administration's accounts by number (cached).
	 *
	 * @param string $administrationId The administration.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function accountRows(string $administrationId): array {
		if (isset($this->accounts[$administrationId]) === false) {
			$byNumber = [];
			foreach ($this->read(schema: 'Account', filters: ['administrationId' => $administrationId]) as $account) {
				$number = trim((string)($account['accountNumber'] ?? ''));
				if ($number !== '' && isset($byNumber[$number]) === false) {
					$byNumber[$number] = $account;
				}
			}

			$this->accounts[$administrationId] = $byNumber;
		}

		return $this->accounts[$administrationId];
	}//end accountRows()

	/**
	 * The administration record, by id or administration code.
	 *
	 * @param string $administrationId The administration.
	 *
	 * @return array<string, mixed>|null The record, or null when it cannot be read.
	 */
	private function administration(string $administrationId): ?array {
		try {
			$scoped = $this->objectService
				->setRegister($this->registerLocation->getRegisterSlug())
				->setSchema('Administration');

			return ObjectIdentifier::findOne(scoped: $scoped, id: $administrationId, fallbackProperty: 'administrationCode');
		} catch (Throwable $e) {
			return null;
		}
	}//end administration()

	/**
	 * Every row of a schema matching the filters, as payload arrays, read in
	 * pages under the caller's own access rights.
	 *
	 * @param string               $schema  The schema slug.
	 * @param array<string, mixed> $filters Equality filters.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function read(string $schema, array $filters): array {
		$rows = [];
		$offset = 0;
		do {
			$page = $this->objectService
				->setRegister($this->registerLocation->getRegisterSlug())
				->setSchema($schema)
				->findAll(['limit' => self::PAGE_SIZE, 'offset' => $offset, 'filters' => $filters]);
			foreach ($page as $row) {
				if ($row instanceof JsonSerializable) {
					$row = $row->jsonSerialize();
				}

				if (is_array($row) === true) {
					$rows[] = $row;
				}
			}

			$offset += self::PAGE_SIZE;
			$fetched = count($page);
		} while ($fetched >= self::PAGE_SIZE);

		return $rows;
	}//end read()

	/**
	 * The rounded sum of the rows' amounts.
	 *
	 * @param array<int, array<string, mixed>> $rows The rows.
	 *
	 * @return float The total.
	 */
	private function total(array $rows): float {
		return self::round(value: array_sum(array_column($rows, 'amount')));
	}//end total()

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
