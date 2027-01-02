<?php

/**
 * Financial Dashboard Service
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Server-side data layer for the Wave-4 financial dashboard endpoints
 * (financial-series + financial-summary). Replaces the client-side
 * useFinancialData.js fetch layer: each schema the dashboard consumes
 * (Account, GLTransaction, GLLine, ARInvoice, APTransaction) is read once
 * per request via OpenRegister's ObjectService —
 * WITHOUT a limit, so ALL matching objects contribute (the client's
 * 2000-object `_limit` truncation is the bug this fixes). A failing schema
 * resolves to an empty list (and is logged) so one missing schema cannot
 * blank the whole dashboard, mirroring the client's per-schema resilience.
 *
 * Reads are delegated to OpenRegister's ObjectService, which enforces RBAC
 * and multitenancy (ADR-005, ADR-022) — the endpoints see exactly the
 * objects the authenticated user could already fetch through
 * /apps/openregister/api/objects. All arithmetic lives in the pure
 * FinancialSeriesCalculator so the numbers match the client-side widgets.
 *
 * @category Service
 * @package  OCA\Shillinq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/financial-dashboard-graphs/spec.md
 * @spec openspec/changes/hours-to-humaniq/tasks.md#4-repoint-each-consumer-statutory-ones-last
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service;

use DateTimeImmutable;
use OCA\Shillinq\Kernel\Contracts\FinancialDashboardServiceInterface;
use OCA\Shillinq\Support\ReadsRegisterSlug;
use OCA\Shillinq\Util\ObjectRows;
use OCP\IAppConfig;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Assembles the financial-series and financial-summary endpoint payloads.
 *
 * @spec openspec/specs/financial-dashboard-graphs/spec.md
 */
class FinancialDashboardService implements FinancialDashboardServiceInterface {

	use ReadsRegisterSlug;
	/**
	 * Trailing months used when no explicit from/to range is given
	 * (mirrors the client widgets' FALLBACK_MONTHS).
	 *
	 * @var int
	 */
	private const FALLBACK_MONTHS = 12;

	/**
	 * The invoice states that count as invoiced for the top-customers widget.
	 *
	 * @var array<int,string>
	 */
	private const INVOICED_STATES = ['issued', 'overdue', 'partially-paid', 'paid'];

	/**
	 * Schemas the dashboard widgets consume (reporting-custom-analysis REQ-RCA-001).
	 *
	 * @var array<string,string>
	 */
	private const WIDGET_SCHEMAS = [
		'accounts' => 'Account',
		'transactions' => 'GLTransaction',
		'lines' => 'GLLine',
		'arInvoices' => 'ARInvoice',
		'customers' => 'CustomerMaster',
	];

	/**
	 * Schemas the per-account cash position consumes (REQ-BCON-004).
	 *
	 * @var array<string,string>
	 */
	private const CASH_SCHEMAS = [
		'accounts' => 'Account',
		'transactions' => 'GLTransaction',
		'lines' => 'GLLine',
		'bankAccounts' => 'BankAccount',
		'statements' => 'BankStatement',
	];

	/**
	 * Construct the service with lazy DI of OpenRegister's ObjectService.
	 *
	 * @param ContainerInterface $container DI container — OR's ObjectService is fetched lazily.
	 * @param IAppConfig $appConfig App config for the register slug.
	 * @param FinancialSeriesCalculator $calculator Pure financial-series arithmetic (port of financialSeries.js).
	 * @param LoggerInterface $logger Nextcloud logger.
	 * @param FinancialDashboardTemplateRender $templateRender Renders the financial-dashboard template through OpenRegister's report engine.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly IAppConfig $appConfig,
		private readonly FinancialSeriesCalculator $calculator,
		private readonly LoggerInterface $logger,
		private readonly FinancialDashboardTemplateRender $templateRender,
	) {
	}//end __construct()

	/**
	 * Monthly financial series over the resolved month window: turnover,
	 * costs, margin (EUR + %), billable vs non-billable hours, billable
	 * percentage and realized cashflow, one entry per month key.
	 *
	 * @param string|null $from Optional ISO-8601 lower bound.
	 * @param string|null $to Optional ISO-8601 upper bound.
	 * @param DateTimeImmutable|null $now Reference date (defaults to the current time).
	 *
	 * @return array<string,mixed> The series payload (months + nine parallel arrays).
	 *
	 * @spec openspec/specs/financial-dashboard-graphs/spec.md
	 * @spec openspec/changes/hours-to-humaniq/tasks.md#4-repoint-each-consumer-statutory-ones-last
	 */
	public function series(?string $from, ?string $to, ?DateTimeImmutable $now = null): array {
		$now = ($now ?? new DateTimeImmutable());
		$months = $this->resolveMonths(from: (string)$from, to: (string)$to, now: $now);
		$series = $this->engineSeries(months: $months);
		$hourEntries = $this->hourEntries(months: $months);
		$none = array_fill(0, count($months), null);
		$billable = ['billable' => $none, 'nonBillable' => $none, 'pct' => $none];
		if ($hourEntries !== null) {
			$billable = (new BillableHours())->series(entries: $hourEntries, months: $months);
		}

		return $this->seriesPayload(series: $series, billable: $billable) + ['hoursSource' => $this->hoursSource(entries: $hourEntries)];

	}//end series()

	/**
	 * The series endpoint payload: months plus the parallel arrays.
	 *
	 * @param array<string,mixed> $series   Monthly financial series.
	 * @param array<string,mixed> $billable Billable-hours series.
	 *
	 * @return array<string,mixed>
	 */
	private function seriesPayload(array $series, array $billable): array {
		return [
			'months' => $series['months'],
			'revenue' => $series['revenue'],
			'costs' => $series['costs'],
			'margin' => $series['margin'],
			'marginPct' => $series['marginPct'],
			'billableHours' => $billable['billable'],
			'nonBillableHours' => $billable['nonBillable'],
			'billablePct' => $billable['pct'],
			'cashIn' => $series['cashIn'],
			'cashOut' => $series['cashOut'],
			'cashNet' => $series['cashNet'],
		];

	}//end seriesPayload()

	/**
	 * KPI summary over the resolved month window with previous-period trend
	 * values. The range-driven metrics (turnover, margin + marginPct,
	 * billableHours + billablePct) are computed for the current window AND
	 * for the window of the same length immediately before it. The
	 * point-in-time metrics (openDebtors, openCreditors, cashPosition
	 * all-time) do not vary by range, so they appear under `current` only;
	 * they come from the engine renders of the open-items templates and the
	 * dashboard template's cashPosition section.
	 *
	 * @param string|null $from Optional ISO-8601 lower bound.
	 * @param string|null $to Optional ISO-8601 upper bound.
	 * @param DateTimeImmutable|null $now Reference date (defaults to the current time).
	 *
	 * @return array<string,mixed> The summary payload (months, previousMonths, current, previousPeriod).
	 *
	 * @spec openspec/specs/financial-dashboard-graphs/spec.md
	 * @spec openspec/changes/hours-to-humaniq/tasks.md#4-repoint-each-consumer-statutory-ones-last
	 */
	public function summary(?string $from, ?string $to, ?DateTimeImmutable $now = null): array {
		$now = ($now ?? new DateTimeImmutable());
		$months = $this->resolveMonths(from: (string)$from, to: (string)$to, now: $now);
		$previousMonths = $this->previousMonths(months: $months);
		$hourEntries = $this->hourEntries(months: array_merge($previousMonths, $months));
		$current = $this->rangeKpis(hours: ($hourEntries ?? []), months: $months);
		$previous = $this->rangeKpis(hours: ($hourEntries ?? []), months: $previousMonths);
		if ($hourEntries === null) {
			$current = $this->withoutHours(kpis: $current);
			$previous = $this->withoutHours(kpis: $previous);
		}

		return [
			'months' => $months,
			'previousMonths' => $previousMonths,
			'current' => ($this->rangeFigures(kpis: $current) + $this->enginePointInTime(now: $now)),
			'previousPeriod' => $this->rangeFigures(kpis: $previous),
			'hoursSource' => $this->hoursSource(entries: $hourEntries),
		];

	}//end summary()

	/**
	 * The monthly series from the engine render; flat zeros and an error log
	 * when OpenRegister, the engine or the template is not there, so the
	 * dashboard degrades instead of failing.
	 *
	 * @param array<int,string> $months The month keys, `YYYY-MM`.
	 *
	 * @return array<string,array<int,mixed>> The monthly series.
	 */
	private function engineSeries(array $months): array {
		try {
			return $this->templateRender->seriesForMonths(months: $months);
		} catch (Throwable $exception) {
			$this->logger->error('The financial dashboard template could not be rendered', ['exception' => $exception]);
		}

		$zeros = array_fill(0, count($months), 0.0);

		return [
			'months' => $months,
			'revenue' => $zeros,
			'costs' => $zeros,
			'margin' => $zeros,
			'marginPct' => array_fill(0, count($months), null),
			'cashIn' => $zeros,
			'cashOut' => $zeros,
			'cashNet' => $zeros,
		];

	}//end engineSeries()

	/**
	 * The range KPIs of a month window: turnover and margin summed from the
	 * engine render, billable hours from humaniq's entries.
	 *
	 * @param array<int|string,array<string,mixed>> $hours  Humaniq's hour entries.
	 * @param array<int,string>                 $months The month keys, `YYYY-MM`.
	 *
	 * @return array<string,mixed> Turnover, margin, margin %, billable hours and billable %.
	 */
	private function rangeKpis(array $hours, array $months): array {
		$kpis = $this->calculator->computeRangeKpis(data: ['hourEntries' => $hours], months: $months);
		$series = $this->engineSeries(months: $months);
		$turnover = round(array_sum($series['revenue']), 2);
		$margin = round(array_sum($series['margin']), 2);
		$kpis['turnover'] = $turnover;
		$kpis['margin'] = $margin;
		$kpis['marginPct'] = null;
		if ($turnover > 0) {
			$kpis['marginPct'] = round((($margin / $turnover) * 100), 2);
		}

		return $kpis;

	}//end rangeKpis()

	/**
	 * Humaniq's hours over the month window, as the calculator reads them.
	 *
	 * Rejected entries and entries without a number of hours do not count: a
	 * missing number is not zero hours. Billable is humaniq's own flag.
	 *
	 * @param array<int,string> $months Month keys (`YYYY-MM`), ascending.
	 *
	 * @return array<int,array{date:string,hours:float,billable:bool}>|null The entries, null when humaniq does not answer.
	 *
	 * @spec openspec/changes/hours-to-humaniq/tasks.md#4-repoint-each-consumer-statutory-ones-last
	 */
	private function hourEntries(array $months): ?array {
		if ($months === []) {
			return [];
		}

		$reader = $this->hoursReader();
		if ($reader === null) {
			return null;
		}

		$from = $months[0] . '-01';
		$until = (new DateTimeImmutable(end($months) . '-01'))->format('Y-m-t');
		$entries = $reader->entriesBetween(from: $from, until: $until);
		if ($entries === null) {
			return null;
		}

		$rows = [];
		foreach ($entries as $entry) {
			if ($entry['hours'] === null || $entry['approvalState'] === 'rejected') {
				continue;
			}

			$rows[] = ['date' => $entry['date'], 'hours' => $entry['hours'], 'billable' => $entry['billable']];
		}

		return $rows;
	}//end hourEntries()

	/**
	 * Humaniq's hours reader, resolved lazily like OpenRegister's ObjectService;
	 * null when it cannot be built, which reads as humaniq unavailable.
	 *
	 * @return HumaniqHoursReader|null
	 *
	 * @spec openspec/changes/hours-to-humaniq/tasks.md#4-repoint-each-consumer-statutory-ones-last
	 */
	private function hoursReader(): ?HumaniqHoursReader {
		try {
			$reader = $this->container->get(HumaniqHoursReader::class);
		} catch (\Throwable $e) {
			$this->logger->debug('FinancialDashboardService: hours reader unavailable: ' . $e->getMessage());
			return null;
		}

		if ($reader instanceof HumaniqHoursReader) {
			return $reader;
		}

		return null;
	}//end hoursReader()

	/**
	 * Where the hour figures came from: `humaniq`, or `unavailable` when it did not answer.
	 *
	 * @param array<int,array<string,mixed>>|null $entries The hour entries, null when humaniq did not answer.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/hours-to-humaniq/specs/hours-to-humaniq/spec.md#requirement-req-h2h-002--an-hours-surface-never-reports-zero-for-a-missing-app
	 */
	private function hoursSource(?array $entries): string {
		if ($entries === null) {
			return 'unavailable';
		}

		return 'humaniq';
	}//end hoursSource()

	/**
	 * Range KPIs with the hour figures blanked: humaniq did not answer, so
	 * there is no number to show, and zero would be a lie.
	 *
	 * @param array<string,mixed> $kpis Range KPIs from the calculator.
	 *
	 * @return array<string,mixed>
	 *
	 * @spec openspec/changes/hours-to-humaniq/specs/hours-to-humaniq/spec.md#requirement-req-h2h-002--an-hours-surface-never-reports-zero-for-a-missing-app
	 */
	private function withoutHours(array $kpis): array {
		$kpis['billableHours'] = null;
		$kpis['billablePct'] = null;

		return $kpis;
	}//end withoutHours()

	/**
	 * The range-driven KPIs of one window.
	 *
	 * @param array<string,mixed> $kpis Range KPIs from the calculator.
	 *
	 * @return array<string,mixed> turnover, margin, marginPct, billableHours, billablePct.
	 */
	private function rangeFigures(array $kpis): array {
		return [
			'turnover' => $kpis['turnover'],
			'margin' => $kpis['margin'],
			'marginPct' => $kpis['marginPct'],
			'billableHours' => $kpis['billableHours'],
			'billablePct' => $kpis['billablePct'],
		];

	}//end rangeFigures()

	/**
	 * The point-in-time figures from the engine renders; zeros and an error
	 * log when OpenRegister, the engine or a template is not there, so the
	 * dashboard degrades instead of failing.
	 *
	 * @param DateTimeImmutable $now The day the figures are for.
	 *
	 * @return array<string,mixed> openDebtors, openCreditors, cashPosition.
	 */
	private function enginePointInTime(DateTimeImmutable $now): array {
		try {
			return $this->templateRender->pointInTime(now: $now);
		} catch (Throwable $exception) {
			$this->logger->error('The financial dashboard point-in-time templates could not be rendered', ['exception' => $exception]);
		}

		return [
			'openDebtors' => ['count' => 0, 'amount' => 0.0],
			'openCreditors' => ['count' => 0, 'amount' => 0.0],
			'cashPosition' => 0.0,
		];

	}//end enginePointInTime()

	/**
	 * Month window for a from/to pair: the months spanned by the range when
	 * both bounds parse (capped at 60), otherwise the trailing 12 months
	 * ending at `now` — exactly the client widgets' fallback behaviour.
	 *
	 * @param string $from ISO-8601 lower bound, or '' when absent.
	 * @param string $to ISO-8601 upper bound, or '' when absent.
	 * @param DateTimeImmutable $now Reference date for the fallback window.
	 *
	 * @return array<int,string> Month keys, ascending.
	 */
	private function resolveMonths(string $from, string $to, DateTimeImmutable $now): array {
		if ($from !== '' && $to !== '') {
			$months = $this->calculator->monthsInRange(from: $from, to: $to);
			if ($months !== []) {
				return $months;
			}
		}

		return $this->calculator->lastMonths(count: self::FALLBACK_MONTHS, now: $now);
	}//end resolveMonths()

	/**
	 * The window of the same length immediately before `months`: for
	 * ['2026-03','2026-04'] this is ['2026-01','2026-02'].
	 *
	 * @param array<int,string> $months Current month window, ascending.
	 *
	 * @return array<int,string> Previous month window, ascending.
	 */
	private function previousMonths(array $months): array {
		$count = count($months);
		if ($count === 0 || preg_match('/^(\d{4})-(\d{2})$/', $months[0], $matches) !== 1) {
			return [];
		}

		$firstIndex = ((((int)$matches[1]) * 12) + ((int)$matches[2] - 1));
		$previous = [];
		for ($i = $count; $i >= 1; $i--) {
			$index = ($firstIndex - $i);
			$previous[] = sprintf('%04d-%02d', intdiv($index, 12), (($index % 12) + 1));
		}

		return $previous;
	}//end previousMonths()

	/**
	 * The figures the Nextcloud dashboard widgets show, for one administration
	 * (reporting-custom-analysis REQ-RCA-001). Computed with the same
	 * calculator as the shillinq dashboard, so the numbers match.
	 *
	 * @param string            $administrationId The administration to scope every record to.
	 * @param DateTimeImmutable $now              The reference date.
	 *
	 * @return array<string,mixed> revenue, receivables, cashPosition, resultByMonth, topCustomers.
	 *
	 * @spec openspec/specs/financial-dashboard-graphs/spec.md
	 */
	public function widgetFigures(string $administrationId, DateTimeImmutable $now): array {
		$data = $this->fetchScoped(
			schemas: self::WIDGET_SCHEMAS,
			administrationId: $administrationId
		);
		$revenue = $this->revenueFigure(administrationId: $administrationId, now: $now);
		$resultByMonth = $this->resultByMonth(administrationId: $administrationId, now: $now);

		return [
			'revenue' => $revenue,
			'receivables' => $this->receivablesFigure(administrationId: $administrationId, now: $now),
			'cashPosition' => $this->widgetCashPosition(administrationId: $administrationId, now: $now),
			'resultByMonth' => $resultByMonth,
			'topCustomers' => $this->topCustomers(data: $data, year: $now->format('Y')),
		];

	}//end widgetFigures()

	/**
	 * This month's revenue against the same month last year.
	 *
	 * @param string            $administrationId The administration.
	 * @param DateTimeImmutable $now              The reference date.
	 *
	 * @return array{month:string,thisMonth:mixed,sameMonthLastYear:mixed}
	 */
	private function revenueFigure(string $administrationId, DateTimeImmutable $now): array {
		$thisMonth = $now->format('Y-m');
		$lastYear = sprintf('%04d-%s', ((int)$now->format('Y') - 1), $now->format('m'));
		$revenue = $this->widgetSeries(administrationId: $administrationId, months: [$lastYear, $thisMonth]);

		return ['month' => $thisMonth, 'thisMonth' => $revenue['revenue'][1], 'sameMonthLastYear' => $revenue['revenue'][0]];

	}//end revenueFigure()

	/**
	 * The result per month over the last six months.
	 *
	 * @param string            $administrationId The administration.
	 * @param DateTimeImmutable $now              The reference date.
	 *
	 * @return array<int,array{month:string,result:mixed}>
	 */
	private function resultByMonth(string $administrationId, DateTimeImmutable $now): array {
		$recent = $this->widgetSeries(administrationId: $administrationId, months: $this->calculator->lastMonths(count: 6, now: $now));
		$resultByMonth = [];
		foreach ($recent['months'] as $index => $month) {
			$resultByMonth[] = ['month' => $month, 'result' => $recent['margin'][$index]];
		}

		return $resultByMonth;

	}//end resultByMonth()

	/**
	 * One administration's monthly ledger series from the engine; a series of
	 * zeros with an error log when it cannot render, so the widget degrades.
	 *
	 * @param string            $administrationId The administration.
	 * @param array<int,string> $months           Month keys.
	 *
	 * @return array<string, list<mixed>>
	 */
	private function widgetSeries(string $administrationId, array $months): array {
		try {
			return $this->templateRender->widgetSeries(administrationId: $administrationId, months: $months);
		} catch (Throwable $exception) {
			$this->logger->error('The financial widget ledger template could not be rendered', ['exception' => $exception]);
		}

		$zeros = array_fill(0, count($months), 0.0);

		return ['months' => $months, 'revenue' => $zeros, 'margin' => $zeros];
	}//end widgetSeries()

	/**
	 * One administration's cash position from the engine; zero with an error
	 * log when it cannot render, so the widget degrades.
	 *
	 * @param string            $administrationId The administration.
	 * @param DateTimeImmutable $now              The reference date.
	 *
	 * @return float
	 */
	private function widgetCashPosition(string $administrationId, DateTimeImmutable $now): float {
		try {
			return $this->templateRender->widgetCashPosition(administrationId: $administrationId, now: $now);
		} catch (Throwable $exception) {
			$this->logger->error('The financial widget cash position could not be rendered', ['exception' => $exception]);
		}

		return 0.0;
	}//end widgetCashPosition()

	/**
	 * Open and overdue receivables of one administration, counted and summed
	 * by the engine; zeros with an error log when it cannot render, so the
	 * widget degrades instead of failing.
	 *
	 * @param string            $administrationId The administration.
	 * @param DateTimeImmutable $now              The reference date.
	 *
	 * @return array{count:int,amount:float,overdueCount:int,overdueAmount:float}
	 */
	private function receivablesFigure(string $administrationId, DateTimeImmutable $now): array {
		try {
			return $this->templateRender->widgetReceivables(administrationId: $administrationId, now: $now);
		} catch (Throwable $exception) {
			$this->logger->error('The financial widget receivables template could not be rendered', ['exception' => $exception]);
		}

		return ['count' => 0, 'amount' => 0.0, 'overdueCount' => 0, 'overdueAmount' => 0.0];
	}//end receivablesFigure()

	/**
	 * The five customers invoiced most in a year, net of VAT; drafts and cancelled invoices do not count.
	 *
	 * @param array<string,array<int,array<string,mixed>>> $data Scoped records (arInvoices, customers).
	 * @param string                                       $year The year, YYYY.
	 *
	 * @return array<int,array{customerId:string,name:string,revenue:float}>
	 */
	private function topCustomers(array $data, string $year): array {
		$names = $this->customerNames(customers: $data['customers']);
		$totals = $this->invoicedTotals(invoices: $data['arInvoices'], year: $year);
		arsort($totals);
		$top = [];
		foreach (array_slice($totals, 0, 5, true) as $customerId => $revenue) {
			$name = ($names[(string)$customerId] ?? '');
			if ($name === '') {
				$name = (string)$customerId;
			}

			$top[] = ['customerId' => (string)$customerId, 'name' => $name, 'revenue' => round($revenue, 2)];
		}

		return $top;

	}//end topCustomers()

	/**
	 * Customer display names keyed by every id a customer is known by.
	 *
	 * @param array<int,array<string,mixed>> $customers CustomerMaster records.
	 *
	 * @return array<string,string>
	 */
	private function customerNames(array $customers): array {
		$names = [];
		foreach ($customers as $customer) {
			$name = (string)($customer['legalName'] ?? $customer['tradeName'] ?? '');
			foreach ([($customer['customerId'] ?? null), ($customer['@self']['id'] ?? null), ($customer['id'] ?? null)] as $id) {
				if (is_string($id) === true && $id !== '') {
					$names[$id] = $name;
				}
			}
		}

		return $names;

	}//end customerNames()

	/**
	 * Net invoiced revenue per customer in a year, over invoiced states only.
	 *
	 * @param array<int,array<string,mixed>> $invoices ARInvoice records.
	 * @param string                         $year     The year, YYYY.
	 *
	 * @return array<string,float>
	 */
	private function invoicedTotals(array $invoices, string $year): array {
		$totals = [];
		foreach ($invoices as $invoice) {
			if (in_array((string)($invoice['lifecycleState'] ?? ''), self::INVOICED_STATES, true) === false
				|| str_starts_with((string)($invoice['invoiceDate'] ?? ''), $year) === false
			) {
				continue;
			}

			$customerId = (string)($invoice['customerId'] ?? '');
			$totals[$customerId] = (($totals[$customerId] ?? 0.0) + (float)($invoice['netAmount'] ?? 0));
		}

		return $totals;

	}//end invoicedTotals()

	/**
	 * The cash position per bank account and combined, for one administration (REQ-BCON-004).
	 *
	 * @param string $administrationId The administration to scope every record to.
	 *
	 * @return array{accounts:array<int,array<string,mixed>>,other:float,total:float}
	 *
	 * @spec openspec/specs/bookkeeping-treasury-ihb/spec.md
	 */
	public function cashPosition(string $administrationId): array {
		$data = $this->fetchScoped(
			schemas: self::CASH_SCHEMAS,
			administrationId: $administrationId
		);

		return $this->calculator->cashPositionByAccount(data: $data, bankAccounts: $data['bankAccounts'], statements: $data['statements']);

	}//end cashPosition()

	/**
	 * Fetch every schema in the map and keep only the records of one
	 * administration.
	 *
	 * @param array<string,string> $schemas          Bag key => schema slug.
	 * @param string               $administrationId The administration to scope every record to.
	 *
	 * @return array<string,array<int,array<string,mixed>>> Bag key => that administration's objects.
	 */
	private function fetchScoped(array $schemas, string $administrationId): array {
		$data = $this->fetchSchemas(schemas: $schemas);
		foreach ($data as $key => $rows) {
			$data[$key] = array_values(
				array_filter($rows, static fn (array $row): bool => (string)($row['administrationId'] ?? '') === $administrationId)
			);
		}

		return $data;

	}//end fetchScoped()

	/**
	 * Fetch every schema in the map, keyed by its calculator bag key. Each
	 * schema resolves to a list of plain object arrays; a failing schema
	 * resolves to an empty list.
	 *
	 * @param array<string,string> $schemas Bag key => schema slug.
	 *
	 * @return array<string,array<int,array<string,mixed>>> Bag key => objects.
	 */
	private function fetchSchemas(array $schemas): array {
		$data = [];
		foreach ($schemas as $key => $schema) {
			$data[$key] = $this->fetchSchema(schema: $schema);
		}

		return $data;
	}//end fetchSchemas()

	/**
	 * Fetch ALL objects of one schema via OpenRegister's ObjectService. No
	 * limit is passed, so the query is unbounded — the whole point of moving
	 * this computation server-side (the client capped at 2000 objects per
	 * schema). RBAC + multitenancy stay enforced by ObjectService itself.
	 *
	 * @param string $schema Schema slug.
	 *
	 * @return array<int,array<string,mixed>> The objects as plain arrays.
	 */
	private function fetchSchema(string $schema): array {
		$objectService = $this->getObjectService();
		if ($objectService === null) {
			return [];
		}

		try {
			$records = $objectService->setRegister($this->getRegisterSlug())->setSchema($schema)->findAll([]);
		} catch (\Throwable $e) {
			$this->logger->error('FinancialDashboardService: schema fetch failed', ['schema' => $schema, 'exception' => $e->getMessage()]);
			return [];
		}

		return $this->rowsOf(records: $records);
	}//end fetchSchema()

	/**
	 * The records that normalise to arrays, in order.
	 *
	 * @param mixed $records OR records (objects or arrays), as findAll returned them.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function rowsOf(mixed $records): array {
		$rows = [];
		foreach ($records as $record) {
			$row = ObjectRows::serialised(record: $record);
			if ($row !== null) {
				$rows[] = $row;
			}
		}

		return $rows;
	}//end rowsOf()

	/**
	 * Resolve OR's ObjectService, or null when OpenRegister is unavailable.
	 *
	 * @return object|null The ObjectService or null.
	 */
	private function getObjectService(): ?object {
		try {
			return $this->container->get('OCA\OpenRegister\Service\ObjectService');
		} catch (\Throwable $e) {
			$this->logger->warning(
				'FinancialDashboardService: ObjectService unavailable',
				['exception' => $e->getMessage()]
			);
			return null;
		}
	}//end getObjectService()
}//end class
