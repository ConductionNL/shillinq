<?php

/**
 * Legacy-backed stand-in for the engine render in the service tests
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Support;

use DateTimeImmutable;
use OCA\Shillinq\Service\FinancialDashboardTemplateRender;
use OCA\Shillinq\Service\FinancialSeriesCalculator;
use OCA\Shillinq\Service\SupplierInvoicePayables;

/**
 * Answers the monthly series and the point-in-time figures from a fixture with
 * the calculator the templates replace; FinancialDashboardTemplateParityTest
 * proves the two agree.
 */
final class LegacySeriesRender extends FinancialDashboardTemplateRender {

	/**
	 * The fixture the series is computed from.
	 *
	 * @param array<int,array<string,mixed>> $accounts     The chart of accounts.
	 * @param array<int,array<string,mixed>> $transactions The ledger transactions.
	 * @param array<int,array<string,mixed>> $lines        The ledger lines.
	 * @param bool                           $unavailable  Whether OpenRegister's engine is down, so the render throws.
	 * @param array<string,array<int,array<string,mixed>>> $openItems The ARInvoice, APTransaction and SupplierInvoice rows, by schema.
	 */
	public function __construct(
		private readonly array $accounts=[],
		private readonly array $transactions=[],
		private readonly array $lines=[],
		private readonly bool $unavailable=false,
		private readonly array $openItems=[],
	) {
	}//end __construct()

	/**
	 * The point-in-time figures, from the fixture with the calculator the templates replace.
	 *
	 * @param DateTimeImmutable $now The day the figures are for.
	 *
	 * @return array{openDebtors: array{count: int, amount: float}, openCreditors: array{count: int, amount: float}, cashPosition: float}
	 */
	public function pointInTime(DateTimeImmutable $now): array {
		if ($this->unavailable === true) {
			throw new \RuntimeException('OpenRegister is not available to render the financial dashboard');
		}

		$payables = (new SupplierInvoicePayables())->rows(invoices: ($this->openItems['SupplierInvoice'] ?? []));
		$kpis = (new FinancialSeriesCalculator())->computeKpis(
			data: [
				'accounts' => $this->accounts,
				'transactions' => $this->transactions,
				'lines' => $this->lines,
				'arInvoices' => ($this->openItems['ARInvoice'] ?? []),
				'apTransactions' => array_merge(($this->openItems['APTransaction'] ?? []), $payables),
			],
			now: $now
		);

		return [
			'openDebtors' => ['count' => $kpis['openArCount'], 'amount' => $kpis['openArAmount']],
			'openCreditors' => ['count' => $kpis['openApCount'], 'amount' => $kpis['openApAmount']],
			'cashPosition' => $kpis['cashPosition'],
		];
	}//end pointInTime()

	/**
	 * The widget receivables as the old calculator counted them, over this
	 * render's ARInvoice open items of one administration.
	 *
	 * @param string            $administrationId The administration.
	 * @param DateTimeImmutable $now              The reference date.
	 *
	 * @return array{count:int,amount:float,overdueCount:int,overdueAmount:float}
	 */
	public function widgetReceivables(string $administrationId, DateTimeImmutable $now): array {
		if ($this->unavailable === true) {
			throw new \RuntimeException('OpenRegister is not available to render the financial dashboard');
		}

		$invoices = array_values(
			array_filter(($this->openItems['ARInvoice'] ?? []), static fn (array $row): bool => (string)($row['administrationId'] ?? '') === $administrationId)
		);
		$open    = (new FinancialSeriesCalculator())->openArRows(invoices: $invoices, customers: [], now: $now);
		$overdue = array_values(array_filter($open, static fn (array $row): bool => $row['overdue'] === true));

		return [
			'count' => count($open),
			'amount' => round(array_sum(array_column($open, 'amount')), 2),
			'overdueCount' => count($overdue),
			'overdueAmount' => round(array_sum(array_column($overdue, 'amount')), 2),
		];
	}//end widgetReceivables()

	/**
	 * One administration's monthly series as the old calculator computed it, over this render's ledger rows of that administration.
	 *
	 * @param string            $administrationId The administration.
	 * @param array<int,string> $months           Month keys.
	 *
	 * @return array<string,mixed>
	 */
	public function widgetSeries(string $administrationId, array $months): array {
		if ($this->unavailable === true) {
			throw new \RuntimeException('OpenRegister is not available to render the financial dashboard');
		}

		$own = static fn (array $rows): array => array_values(
			array_filter($rows, static fn (array $row): bool => (string)($row['administrationId'] ?? '') === $administrationId)
		);

		return (new FinancialSeriesCalculator())->monthlyFinancialSeries(
			input: ['accounts' => $own($this->accounts), 'transactions' => $own($this->transactions), 'lines' => $own($this->lines), 'months' => $months]
		);
	}//end widgetSeries()

	/**
	 * One administration's cash position as the old calculator computed it, over this render's ledger rows of that administration.
	 *
	 * @param string            $administrationId The administration.
	 * @param DateTimeImmutable $now              The reference date.
	 *
	 * @return float
	 */
	public function widgetCashPosition(string $administrationId, DateTimeImmutable $now): float {
		if ($this->unavailable === true) {
			throw new \RuntimeException('OpenRegister is not available to render the financial dashboard');
		}

		$own = static fn (array $rows): array => array_values(
			array_filter($rows, static fn (array $row): bool => (string)($row['administrationId'] ?? '') === $administrationId)
		);
		$kpis = (new FinancialSeriesCalculator())->computeKpis(
			data: ['accounts' => $own($this->accounts), 'transactions' => $own($this->transactions), 'lines' => $own($this->lines)],
			now: $now
		);

		return $kpis['cashPosition'];
	}//end widgetCashPosition()

	/**
	 * The monthly series for the given months.
	 *
	 * @param list<string> $months The months, `YYYY-MM`.
	 *
	 * @return array<string, list<mixed>>
	 */
	public function seriesForMonths(array $months): array {
		if ($this->unavailable === true) {
			throw new \RuntimeException('OpenRegister is not available to render the financial dashboard');
		}

		return (new FinancialSeriesCalculator())->monthlyFinancialSeries(
			input: ['accounts' => $this->accounts, 'transactions' => $this->transactions, 'lines' => $this->lines, 'months' => $months]
		);
	}//end seriesForMonths()
}//end class
