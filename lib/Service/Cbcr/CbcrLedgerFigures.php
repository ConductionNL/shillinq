<?php

/**
 * Shillinq CbcrLedgerFigures trait.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * How one ledger line becomes country-by-country figures: the line entry, the
 * tax transactions, the running totals, the figure a line feeds, the revenue
 * split into related and unrelated parties, and the employee service check.
 * No storage; the using class supplies cached(). The figure tables live here,
 * beside the rules that read them.
 *
 * @category Service
 * @package  OCA\Shillinq\Service\Cbcr
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/tax-cbcr-and-pillar2-returns/tasks.md#task-3.3
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service\Cbcr;

use OCA\Shillinq\Util\ObjectIdentifier;

/**
 * Ledger line to figure rules of the country-by-country report.
 */
trait CbcrLedgerFigures {

	/**
	 * The income tax categories a payment must not share a transaction with.
	 *
	 * @var array<int,string>
	 */
	private const TAX_EXPENSE = ['income-tax-current', 'income-tax-deferred'];

	/**
	 * Per account category: the figure it adds to, the sign it adds with, and whether only
	 * lines posted in the year count (those add the negated amount).
	 */
	private const LEDGER_FIGURES = [
		'income-tax-current' => ['incomeTaxAccrued', -1.0, true],
		'income-tax-deferred' => ['deferredTaxExpense', -1.0, true],
		'eligible-payroll' => ['eligiblePayroll', -1.0, true],
		'stated-capital' => ['statedCapital', 1.0, false],
		'accumulated-earnings' => ['accumulatedEarnings', 1.0, false],
		'tangible-asset' => ['tangibleAssetsOtherThanCash', -1.0, false],
	];

	/**
	 * One counted ledger line with what the figures need of it.
	 *
	 * @param array<string,mixed>               $line        The ledger line.
	 * @param array<string,mixed>|null          $transaction Its transaction.
	 * @param bool                              $inYear      Whether it is posted in the year.
	 * @param array<string,array<string,mixed>> $accounts    The account index.
	 *
	 * @return array<string,mixed>
	 */
	private static function ledgerEntry(array $line, ?array $transaction, bool $inYear, array $accounts): array {
		$account = ($accounts[(string)($line['accountRef'] ?? '')] ?? ($accounts['#' . (string)($line['accountNumber'] ?? '')] ?? []));
		return [
			'line' => $line,
			'transaction' => $transaction,
			'inYear' => $inYear,
			'category' => self::categoryOf(account: $account),
			'number' => (string)($line['accountNumber'] ?? ($account['accountNumber'] ?? '')),
			'signed' => self::signed(line: $line),
			'pnl' => self::isResultLine(line: $line, account: $account),
		];
	}//end ledgerEntry()

	/**
	 * The transactions that book an income tax expense in the year, keyed by id.
	 *
	 * @param array<int,array<string,mixed>> $lines The counted ledger lines.
	 *
	 * @return array<string,bool>
	 */
	private static function taxTransactions(array $lines): array {
		$taxTransactions = [];
		foreach ($lines as $entry) {
			if ($entry['inYear'] === true && in_array($entry['category'], self::TAX_EXPENSE, true) === true) {
				$taxTransactions[(string)($entry['line']['transactionId'] ?? '')] = true;
			}
		}

		return $taxTransactions;
	}//end taxTransactions()

	/**
	 * Add one ledger line to the totals.
	 *
	 * @param array<string,mixed>              $entry   The line with its transaction, category and sign.
	 * @param array<string,mixed>              $totals  The figures, the year's result, the unmapped accounts
	 *                                                  and the revenue per counterparty so far.
	 * @param array<string,array<string,bool>> $context Related refs, intercompany journals, tax transactions.
	 *
	 * @return void
	 */
	private function apply(array $entry, array &$totals, array $context): void {
		self::track(entry: $entry, totals: $totals);
		if ($entry['category'] === 'revenue') {
			if ($entry['inYear'] === true) {
				$this->addRevenue(entry: $entry, totals: $totals, context: $context);
			}

			return;
		}

		$figure = self::figureOf(entry: $entry, context: $context);
		if ($figure !== null) {
			$totals['figures'][$figure[0]] += $figure[1];
		}
	}//end apply()

	/**
	 * Track an unmapped account and the year's result for one ledger line.
	 *
	 * @param array<string,mixed> $entry  The line.
	 * @param array<string,mixed> $totals The totals so far.
	 *
	 * @return void
	 */
	private static function track(array $entry, array &$totals): void {
		$category = $entry['category'];
		$signed   = $entry['signed'];
		if ($category === null && self::countsTowardsUnmapped(entry: $entry) === true) {
			$totals['unmapped'][$entry['number']] = true;
		}

		if ($entry['inYear'] === false || $entry['pnl'] === false) {
			return;
		}

		$totals['result'] += $signed;
		if (in_array($category, self::TAX_EXPENSE, true) === false) {
			$totals['figures']['profitBeforeTax'] += $signed;
		}
	}//end track()

	/**
	 * Whether a line with no category is a non-zero in-year or balance-sheet line.
	 *
	 * @param array<string,mixed> $entry The line.
	 *
	 * @return bool True when the line counts as unmapped.
	 */
	private static function countsTowardsUnmapped(array $entry): bool {
		if ($entry['signed'] === 0.0) {
			return false;
		}

		return $entry['inYear'] === true || $entry['pnl'] === false;
	}//end countsTowardsUnmapped()

	/**
	 * The figure a non-revenue ledger line adds to, and the amount, or null when it adds to none.
	 *
	 * @param array<string,mixed>              $entry   The line.
	 * @param array<string,array<string,bool>> $context The tax transactions.
	 *
	 * @return array{0:string,1:float}|null
	 */
	private static function figureOf(array $entry, array $context): ?array {
		$category = (string)$entry['category'];
		$signed   = $entry['signed'];
		if ($category === 'income-tax-payable') {
			$paid = ($entry['inYear'] === true && $signed < 0.0
				&& isset($context['taxTransactions'][(string)($entry['line']['transactionId'] ?? '')]) === false);
			return ['incomeTaxPaidCash', self::when(applies: $paid, amount: -$signed)];
		}

		$target = (self::LEDGER_FIGURES[$category] ?? null);
		if ($target === null) {
			return null;
		}

		[$figure, $sign, $inYearOnly] = $target;
		if ($inYearOnly === true) {
			return [$figure, self::when(applies: $entry['inYear'], amount: -$signed)];
		}

		return [$figure, ($sign * $signed)];
	}//end figureOf()

	/**
	 * Add a revenue line, split into related and unrelated.
	 *
	 * @param array<string,mixed>              $entry   The line.
	 * @param array<string,mixed>              $totals  The totals so far.
	 * @param array<string,array<string,bool>> $context Related refs and intercompany journals.
	 *
	 * @return void
	 */
	private function addRevenue(array $entry, array &$totals, array $context): void {
		$refs    = $this->counterpartyRefsOf(line: $entry['line']);
		$related = self::isRelated(entry: $entry, refs: $refs, context: $context);

		$figure = 'unrelatedPartyRevenue';
		if ($related === true) {
			$figure = 'relatedPartyRevenue';
		}

		$totals['figures'][$figure] += $entry['signed'];
		if ($refs === []) {
			return;
		}

		$key = $refs[(count($refs) - 1)];

		$totals['counterparties'][$key] ??= ['ref' => $key, 'amount' => 0.0, 'related' => $related];
		$totals['counterparties'][$key]['amount'] += $entry['signed'];
	}//end addRevenue()

	/**
	 * Whether a revenue line is with a related party: an intercompany entry, or a counterparty of the group.
	 *
	 * @param array<string,mixed>              $entry   The line.
	 * @param array<int,string>                $refs    Its counterparty refs.
	 * @param array<string,array<string,bool>> $context Related refs and intercompany journals.
	 *
	 * @return bool
	 */
	private static function isRelated(array $entry, array $refs, array $context): bool {
		$related = (($entry['transaction']['journalType'] ?? '') === 'intercompany'
			|| isset($context['intercompany'][(string)($entry['transaction']['journalEntryId'] ?? '')]) === true);
		foreach ($refs as $ref) {
			$related = ($related || isset($context['related'][$ref]) === true);
		}

		return $related;
	}//end isRelated()

	/**
	 * Whether an employee row is in service on a day.
	 *
	 * @param mixed  $row The employee row.
	 * @param string $day The day, Y-m-d.
	 *
	 * @return bool
	 */
	private static function inServiceOn(mixed $row, string $day): bool {
		$employee = ObjectIdentifier::recordWithId(candidate: $row);
		if ($employee === null) {
			return false;
		}

		$from  = substr((string)($employee['startDate'] ?? ''), 0, 10);
		$until = substr((string)($employee['endDate'] ?? ''), 0, 10);
		return ($from !== '' && $from <= $day && ($until === '' || $until >= $day));
	}//end inServiceOn()

	/**
	 * The counterparty refs of a line: the sub-ledger document and the customer or payee it names.
	 *
	 * @param array<string,mixed> $line The ledger line.
	 *
	 * @return array<int,string>
	 */
	private function counterpartyRefsOf(array $line): array {
		$ref = trim((string)($line['subLedgerRef'] ?? ''));
		if ($ref === '') {
			return [];
		}

		$refs   = [$ref];
		$schema = ['ar' => ['ARInvoice', 'customerId'], 'ap' => ['APInvoice', 'vendorId']][(string)($line['subLedgerType'] ?? '')] ?? null;
		if ($schema !== null) {
			$document = $this->cached(schema: $schema[0], id: $ref);
			$party    = trim((string)($document[$schema[1]] ?? ''));
			if ($party !== '') {
				$refs[] = $party;
			}
		}

		return $refs;
	}//end counterpartyRefsOf()
}//end trait
