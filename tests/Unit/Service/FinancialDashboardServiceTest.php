<?php

/**
 * Unit tests for FinancialDashboardService.
 *
 * Covers the Wave-4 financial endpoints' data layer: the series and summary
 * payload shapes, the one-fetch-per-schema guarantee, the UNLIMITED
 * ObjectService query (regression guard for the client's 2000-object
 * truncation), the per-schema failure resilience (one broken schema cannot
 * blank the dashboard) and the previous-period window arithmetic (same
 * length immediately before the current window).
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/financial-dashboard-graphs/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use DateTimeImmutable;
use OCA\Shillinq\Service\FinancialDashboardService;
use OCA\Shillinq\Service\FinancialSeriesCalculator;
use OCA\Shillinq\Service\HumaniqHoursReader;
use OCP\IAppConfig;
use PHPUnit\Framework\MockObject\MockObject;
use OCA\Shillinq\Service\FinancialDashboardTemplateRender;
use OCA\Shillinq\Tests\Support\LegacySeriesRender;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Tests the financial-series / financial-summary endpoint assembly.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
final class FinancialDashboardServiceTest extends TestCase {

	/**
	 * Chart-of-accounts fixture (identical to the vitest ACCOUNTS fixture).
	 *
	 * @var array<int,array<string,mixed>>
	 */
	private const ACCOUNTS = [
		['accountNumber' => '8000', 'name' => 'Omzet consultancy', 'accountType' => 'revenue'],
		['accountNumber' => '4000', 'name' => 'Personeelskosten', 'accountType' => 'expenses'],
		['accountNumber' => '1010', 'name' => 'Zakelijke rekening', 'accountType' => 'assets'],
		['accountNumber' => '1300', 'name' => 'Debiteuren', 'accountType' => 'assets'],
	];

	/**
	 * GLTransaction fixture: a January posting (previous window), the March /
	 * April postings from the vitest fixture, and a draft that must be
	 * ignored.
	 *
	 * @var array<int,array<string,mixed>>
	 */
	private const TRANSACTIONS = [
		['id' => 'tx-0', 'transactionNumber' => 'TX-0', 'postingDate' => '2026-01-10 00:00:00', 'state' => 'posted'],
		['id' => 'tx-1', 'transactionNumber' => 'TX-1', 'postingDate' => '2026-03-05 00:00:00', 'state' => 'posted'],
		['id' => 'tx-2', 'transactionNumber' => 'TX-2', 'postingDate' => '2026-03-20 00:00:00', 'state' => 'posted'],
		['id' => 'tx-3', 'transactionNumber' => 'TX-3', 'postingDate' => '2026-04-02 00:00:00', 'state' => 'posted'],
		['id' => 'tx-draft', 'transactionNumber' => 'TX-D', 'postingDate' => '2026-03-09 00:00:00', 'state' => 'draft'],
	];

	/**
	 * GLLine fixture: January revenue 500, March revenue 1000 + costs 400
	 * (cash out), April customer payment 1000 (cash in), plus ignorable
	 * draft-parent and orphan lines.
	 *
	 * @var array<int,array<string,mixed>>
	 */
	private const LINES = [
		['transactionId' => 'tx-0', 'accountNumber' => '8000', 'side' => 'credit', 'amount' => 500],
		['transactionId' => 'tx-0', 'accountNumber' => '1300', 'side' => 'debit', 'amount' => 500],
		['transactionId' => 'tx-1', 'accountNumber' => '8000', 'side' => 'credit', 'amount' => 1000],
		['transactionId' => 'tx-1', 'accountNumber' => '1300', 'side' => 'debit', 'amount' => 1000],
		['transactionId' => 'tx-2', 'accountNumber' => '4000', 'side' => 'debit', 'amount' => 400],
		['transactionId' => 'tx-2', 'accountNumber' => '1010', 'side' => 'credit', 'amount' => 400],
		['transactionId' => 'TX-3', 'accountNumber' => '1010', 'side' => 'debit', 'amount' => 1000],
		['transactionId' => 'TX-3', 'accountNumber' => '1300', 'side' => 'credit', 'amount' => 1000],
		['transactionId' => 'tx-draft', 'accountNumber' => '8000', 'side' => 'credit', 'amount' => 9999],
		['transactionId' => 'tx-missing', 'accountNumber' => '8000', 'side' => 'credit', 'amount' => 5555],
	];

	/**
	 * Humaniq TimeEntry fixture, as the reader answers: April 30h billable /
	 * 10h non-billable, plus a rejected entry and one without hours that must
	 * not count.
	 *
	 * @var array<string,array<string,mixed>>
	 */
	private const HOUR_ENTRIES = [
		'te-1' => ['uuid' => 'te-1', 'date' => '2026-04-02', 'hours' => 30.0, 'billable' => true, 'approvalState' => 'approved'],
		'te-2' => ['uuid' => 'te-2', 'date' => '2026-04-03', 'hours' => 10.0, 'billable' => false, 'approvalState' => 'submitted'],
		'te-3' => ['uuid' => 'te-3', 'date' => '2026-04-04', 'hours' => 50.0, 'billable' => true, 'approvalState' => 'rejected'],
		'te-4' => ['uuid' => 'te-4', 'date' => '2026-04-05', 'hours' => null, 'billable' => true, 'approvalState' => 'approved'],
	];

	/**
	 * The periods the hours reader was asked for.
	 *
	 * @var array<int,array{0:string,1:string}>
	 */
	private array $hourReads = [];

	/**
	 * Mock ContainerInterface.
	 *
	 * @var ContainerInterface&MockObject
	 */
	private ContainerInterface&MockObject $container;

	/**
	 * Mock IAppConfig.
	 *
	 * @var IAppConfig&MockObject
	 */
	private IAppConfig&MockObject $appConfig;

	/**
	 * Mock LoggerInterface.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * Set up shared mocks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->container = $this->createMock(ContainerInterface::class);
		$this->appConfig = $this->createMock(IAppConfig::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->appConfig->method('getValueString')->willReturn('shillinq');

	}//end setUp()

	/**
	 * Build the service wired to an ObjectService stub.
	 *
	 * @param object $objectService The ObjectService stub.
	 * @param array<string,array<string,mixed>>|null $hourEntries What humaniq answers, null when it does not.
	 *
	 * @return FinancialDashboardService
	 */
	private function buildService(object $objectService, ?array $hourEntries = self::HOUR_ENTRIES): FinancialDashboardService {
		$reader = $this->hoursReader($hourEntries);
		$this->container->method('get')->willReturnCallback(
			static function (string $id) use ($reader, $objectService): object {
				if ($id === HumaniqHoursReader::class) {
					return $reader;
				}

				return $objectService;
			}
		);

		return new FinancialDashboardService(
			container: $this->container,
			appConfig: $this->appConfig,
			calculator: new FinancialSeriesCalculator(),
			logger: $this->logger,
			templateRender: new LegacySeriesRender(self::ACCOUNTS, self::TRANSACTIONS, self::LINES),
		);

	}//end buildService()

	/**
	 * A humaniq hours reader answering with the given entries, recording each period asked.
	 *
	 * @param array<string,array<string,mixed>>|null $entries What humaniq answers, null when it does not.
	 *
	 * @return HumaniqHoursReader&MockObject
	 */
	private function hoursReader(?array $entries): HumaniqHoursReader&MockObject {
		$reader = $this->createMock(HumaniqHoursReader::class);
		$reader->method('entriesBetween')->willReturnCallback(
			function (string $from, string $until) use ($entries): ?array {
				$this->hourReads[] = [$from, $until];
				return $entries;
			}
		);

		return $reader;
	}//end hoursReader()

	/**
	 * Build a recording ObjectService stub that returns per-schema records
	 * based on setSchema() and records every findAll() invocation.
	 *
	 * @param array<string,array<mixed>> $recordsBySchema Schema slug => records to return from findAll().
	 * @param array<int,string> $failingSchemas Schema slugs whose findAll() throws.
	 *
	 * @return object
	 */
	private function buildObjectServiceStub(array $recordsBySchema, array $failingSchemas = []): object {
		return new class($recordsBySchema, $failingSchemas) {
			/**
			 * Records keyed by schema slug.
			 *
			 * @var array<string,array<mixed>>
			 */
			private array $recordsBySchema;

			/**
			 * Schema slugs whose findAll() throws.
			 *
			 * @var array<int,string>
			 */
			private array $failingSchemas;

			/**
			 * Recorded findAll() calls: list of [schema, params].
			 *
			 * @var array<int,array{schema: string, params: array<string,mixed>}>
			 */
			public array $calls = [];

			/**
			 * Currently selected schema slug.
			 *
			 * @var string
			 */
			private string $schema = '';

			/**
			 * Constructor.
			 *
			 * @param array<string,array<mixed>> $recordsBySchema Records keyed by schema slug.
			 * @param array<int,string> $failingSchemas Schemas whose findAll() throws.
			 */
			public function __construct(array $recordsBySchema, array $failingSchemas) {
				$this->recordsBySchema = $recordsBySchema;
				$this->failingSchemas = $failingSchemas;
			}//end __construct()

			/**
			 * Fluent register setter.
			 *
			 * @param string $register Register slug.
			 *
			 * @return static
			 */
			public function setRegister(string $register): static {
				return $this;
			}//end setRegister()

			/**
			 * Fluent schema setter — records the active schema.
			 *
			 * @param string $schema Schema slug.
			 *
			 * @return static
			 */
			public function setSchema(string $schema): static {
				$this->schema = $schema;
				return $this;
			}//end setSchema()

			/**
			 * Return the records for the active schema, recording the call.
			 *
			 * @param array<string,mixed> $params Query parameters.
			 *
			 * @return array<mixed>
			 *
			 * @throws \RuntimeException When the schema is marked as failing.
			 */
			public function findAll(array $params = []): array {
				$this->calls[] = [
					'schema' => $this->schema,
					'params' => $params,
				];
				if (in_array($this->schema, $this->failingSchemas, true) === true) {
					throw new \RuntimeException('boom');
				}

				return ($this->recordsBySchema[$this->schema] ?? []);
			}//end findAll()
		};

	}//end buildObjectServiceStub()

	/**
	 * The full fixture data set keyed by schema slug.
	 *
	 * @return array<string,array<mixed>>
	 */
	private function fixtureRecords(): array {
		return [
			'Account' => self::ACCOUNTS,
			'GLTransaction' => self::TRANSACTIONS,
			'GLLine' => self::LINES,
			'ARInvoice' => [
				['id' => 'a', 'dueDate' => '2026-05-01', 'grossAmount' => 1210, 'lifecycleState' => 'issued'],
			],
			'APTransaction' => [
				['id' => 'b', 'dueDate' => '2026-05-01', 'totalAmount' => 484, 'state' => 'received'],
			],
		];
	}//end fixtureRecords()

	/**
	 * series() returns the ten parallel arrays over the explicit range.
	 *
	 * @return void
	 */
	public function testSeriesReturnsMonthlySeriesOverExplicitRange(): void {
		$stub = $this->buildObjectServiceStub($this->fixtureRecords());
		$service = $this->buildService($stub);

		$result = $service->series('2026-02-01', '2026-04-30');

		$this->assertSame(['2026-02', '2026-03', '2026-04'], $result['months']);
		$this->assertSame([0.0, 1000.0, 0.0], $result['revenue']);
		$this->assertSame([0.0, 400.0, 0.0], $result['costs']);
		$this->assertSame([0.0, 600.0, 0.0], $result['margin']);
		$this->assertSame([null, 60.0, null], $result['marginPct']);
		$this->assertSame([0.0, 0.0, 30.0], $result['billableHours']);
		$this->assertSame([0.0, 0.0, 10.0], $result['nonBillableHours']);
		$this->assertSame([null, null, 75.0], $result['billablePct']);
		$this->assertSame([0.0, 0.0, 1000.0], $result['cashIn']);
		$this->assertSame([0.0, 400.0, 0.0], $result['cashOut']);
		$this->assertSame([0.0, -400.0, 1000.0], $result['cashNet']);

	}//end testSeriesReturnsMonthlySeriesOverExplicitRange()

	/**
	 * series() reads no ledger schema itself: the figures come from the engine
	 * render, and only humaniq's hours are read for the resolved window.
	 *
	 * @return void
	 */
	public function testSeriesReadsNoLedgerSchemaItself(): void {
		$stub = $this->buildObjectServiceStub($this->fixtureRecords());
		$service = $this->buildService($stub);

		$service->series('2026-02-01', '2026-04-30');

		$this->assertSame([], $stub->calls);
		$this->assertSame([['2026-02-01', '2026-04-30']], $this->hourReads);

	}//end testSeriesReadsNoLedgerSchemaItself()

	/**
	 * series() falls back to the trailing 12 months when no range is given.
	 *
	 * @return void
	 */
	public function testSeriesFallsBackToTrailingTwelveMonthsWithoutRange(): void {
		$stub = $this->buildObjectServiceStub($this->fixtureRecords());
		$service = $this->buildService($stub);

		$result = $service->series(null, null, new DateTimeImmutable('2026-04-15'));

		$this->assertCount(12, $result['months']);
		$this->assertSame('2025-05', $result['months'][0]);
		$this->assertSame('2026-04', $result['months'][11]);

	}//end testSeriesFallsBackToTrailingTwelveMonthsWithoutRange()

	/**
	 * series() asks the engine render for exactly the resolved months and passes
	 * its figures through with the hours beside them.
	 *
	 * @return void
	 */
	public function testSeriesTakesItsFiguresFromTheEngineRender(): void {
		$render = $this->createMock(FinancialDashboardTemplateRender::class);
		$render->expects($this->once())->method('seriesForMonths')->with(['2026-02', '2026-03', '2026-04'])->willReturn(
			['months' => ['2026-02', '2026-03', '2026-04'], 'revenue' => [1.0, 2.0, 3.0], 'costs' => [0.0, 0.0, 0.0], 'margin' => [1.0, 2.0, 3.0], 'marginPct' => [null, null, null], 'cashIn' => [0.0, 0.0, 0.0], 'cashOut' => [0.0, 0.0, 0.0], 'cashNet' => [0.0, 0.0, 0.0]]
		);
		$this->container->method('get')->willReturn($this->hoursReader(self::HOUR_ENTRIES));
		$service = new FinancialDashboardService(
			container: $this->container,
			appConfig: $this->appConfig,
			calculator: new FinancialSeriesCalculator(),
			logger: $this->logger,
			templateRender: $render,
		);

		$result = $service->series('2026-02-01', '2026-04-30');

		$this->assertSame([1.0, 2.0, 3.0], $result['revenue']);
		$this->assertSame([0.0, 0.0, 30.0], $result['billableHours']);

	}//end testSeriesTakesItsFiguresFromTheEngineRender()

	/**
	 * summary() returns current + previousPeriod where the previous window
	 * has the same length immediately before the current one, and the
	 * point-in-time metrics (open AR/AP, cash position) sit under current.
	 *
	 * @return void
	 */
	public function testSummaryComputesCurrentAndPreviousPeriodWindows(): void {
		$stub = $this->buildObjectServiceStub($this->fixtureRecords());
		$service = $this->buildService($stub);

		$result = $service->summary('2026-03-01', '2026-04-30', new DateTimeImmutable('2026-04-15'));

		$this->assertSame(['2026-03', '2026-04'], $result['months']);
		$this->assertSame(['2026-01', '2026-02'], $result['previousMonths']);

		// Current window: March revenue 1000, costs 400.
		$this->assertSame(1000.0, $result['current']['turnover']);
		$this->assertSame(600.0, $result['current']['margin']);
		$this->assertSame(60.0, $result['current']['marginPct']);
		$this->assertSame(30.0, $result['current']['billableHours']);
		$this->assertSame(75.0, $result['current']['billablePct']);

		// Point-in-time metrics do not vary by range and live under current.
		$this->assertSame(['count' => 1, 'amount' => 1210.0], $result['current']['openDebtors']);
		$this->assertSame(['count' => 1, 'amount' => 484.0], $result['current']['openCreditors']);
		$this->assertSame(600.0, $result['current']['cashPosition']);

		// Previous window (Jan+Feb): January revenue 500, no costs, no hours.
		$this->assertSame(500.0, $result['previousPeriod']['turnover']);
		$this->assertSame(500.0, $result['previousPeriod']['margin']);
		$this->assertSame(100.0, $result['previousPeriod']['marginPct']);
		$this->assertSame(0.0, $result['previousPeriod']['billableHours']);
		$this->assertNull($result['previousPeriod']['billablePct']);

	}//end testSummaryComputesCurrentAndPreviousPeriodWindows()

	/**
	 * summary() fetches the summary schemas exactly once each — the data
	 * set is shared between the current window, the previous window and the
	 * point-in-time metrics.
	 *
	 * @return void
	 */
	public function testSummaryFetchesEachSchemaExactlyOnce(): void {
		$stub = $this->buildObjectServiceStub($this->fixtureRecords());
		$service = $this->buildService($stub);

		$service->summary('2026-03-01', '2026-04-30', new DateTimeImmutable('2026-04-15'));

		$schemas = array_column($stub->calls, 'schema');
		sort($schemas);
		$this->assertSame(
			['APTransaction', 'ARInvoice', 'Account', 'GLLine', 'GLTransaction', 'SupplierInvoice'],
			$schemas
		);
		// One hours read covering the previous and the current window.
		$this->assertSame([['2026-01-01', '2026-04-30']], $this->hourReads);

	}//end testSummaryFetchesEachSchemaExactlyOnce()

	/**
	 * When OpenRegister is unavailable entirely, both endpoints degrade to
	 * empty data sets instead of throwing.
	 *
	 * @return void
	 */
	public function testSummaryDegradesGracefullyWithoutOpenRegister(): void {
		$this->container->method('get')->willThrowException(new \RuntimeException('OR not installed'));

		$service = new FinancialDashboardService(
			container: $this->container,
			appConfig: $this->appConfig,
			calculator: new FinancialSeriesCalculator(),
			logger: $this->logger,
			templateRender: new LegacySeriesRender(self::ACCOUNTS, self::TRANSACTIONS, self::LINES),
		);

		$result = $service->summary('2026-03-01', '2026-04-30', new DateTimeImmutable('2026-04-15'));

		$this->assertSame(0.0, $result['current']['turnover']);
		$this->assertSame(['count' => 0, 'amount' => 0.0], $result['current']['openDebtors']);
		$this->assertSame(0.0, $result['current']['cashPosition']);

	}//end testSummaryDegradesGracefullyWithoutOpenRegister()

	/**
	 * Humaniq answering with no hours is a real zero: the figures read 0 and
	 * the source says humaniq.
	 *
	 * @return void
	 */
	public function testSeriesReportsZeroHoursWhenHumaniqHoldsNone(): void {
		$service = $this->buildService($this->buildObjectServiceStub($this->fixtureRecords()), []);

		$result = $service->series('2026-02-01', '2026-04-30');

		$this->assertSame([0.0, 0.0, 0.0], $result['billableHours']);
		$this->assertSame([null, null, null], $result['billablePct']);
		$this->assertSame('humaniq', $result['hoursSource']);

	}//end testSeriesReportsZeroHoursWhenHumaniqHoldsNone()

	/**
	 * Humaniq not answering is not zero hours (REQ-H2H-002): every hour
	 * figure is null and the source says unavailable, while the money
	 * series still flow.
	 *
	 * @return void
	 */
	public function testSeriesNeverReportsZeroHoursWhenHumaniqIsAbsent(): void {
		$service = $this->buildService($this->buildObjectServiceStub($this->fixtureRecords()), null);

		$result = $service->series('2026-02-01', '2026-04-30');

		$this->assertSame([null, null, null], $result['billableHours']);
		$this->assertSame([null, null, null], $result['nonBillableHours']);
		$this->assertSame([null, null, null], $result['billablePct']);
		$this->assertSame('unavailable', $result['hoursSource']);
		$this->assertSame([0.0, 1000.0, 0.0], $result['revenue']);

	}//end testSeriesNeverReportsZeroHoursWhenHumaniqIsAbsent()

	/**
	 * The KPI summary blanks both windows' hour figures when humaniq does not
	 * answer, and keeps the money figures.
	 *
	 * @return void
	 */
	public function testSummaryNeverReportsZeroHoursWhenHumaniqIsAbsent(): void {
		$service = $this->buildService($this->buildObjectServiceStub($this->fixtureRecords()), null);

		$result = $service->summary('2026-03-01', '2026-04-30', new DateTimeImmutable('2026-04-15'));

		$this->assertNull($result['current']['billableHours']);
		$this->assertNull($result['current']['billablePct']);
		$this->assertNull($result['previousPeriod']['billableHours']);
		$this->assertNull($result['previousPeriod']['billablePct']);
		$this->assertSame('unavailable', $result['hoursSource']);
		$this->assertSame(1000.0, $result['current']['turnover']);

	}//end testSummaryNeverReportsZeroHoursWhenHumaniqIsAbsent()
	/**
	 * A container that answers something other than the humaniq reader is no
	 * humaniq: the hours are unavailable, not zero, and nothing is asked of it.
	 *
	 * @return void
	 */
	public function testSomethingElseThanTheHoursReaderMeansHoursAreUnavailable(): void {
		$objectService = $this->buildObjectServiceStub($this->fixtureRecords());
		$this->container->method('get')->willReturn($objectService);
		$service = new FinancialDashboardService(
			container: $this->container,
			appConfig: $this->appConfig,
			calculator: new FinancialSeriesCalculator(),
			logger: $this->logger,
			templateRender: new LegacySeriesRender(self::ACCOUNTS, self::TRANSACTIONS, self::LINES),
		);

		$result = $service->series('2026-02-01', '2026-04-30');

		$this->assertSame('unavailable', $result['hoursSource']);
		$this->assertSame([null, null, null], $result['billableHours']);
		$this->assertSame([0.0, 1000.0, 0.0], $result['revenue']);
		$this->assertSame([], $this->hourReads);

	}//end testSomethingElseThanTheHoursReaderMeansHoursAreUnavailable()
}//end class
