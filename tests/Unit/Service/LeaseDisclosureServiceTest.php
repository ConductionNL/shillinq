<?php

/**
 * Unit tests for LeaseDisclosureService.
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
 * @spec openspec/specs/bookkeeping-lease-disclosures/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\Shillinq\Service\LeaseAmortizationCalculator;
use OCA\Shillinq\Service\LeaseDisclosureService;
use OCA\Shillinq\Tests\Unit\Service\Support\DuckObjectServiceAdapter;
use OCP\IAppConfig;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Tests the IFRS 16 disclosure aggregation: RoU by class, current/non-current
 * liability split, undiscounted maturity analysis (REQ-LD-002), liability-weighted
 * IBR per class (REQ-LD-003), and the exemption expense breakdown (REQ-LE-003).
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
final class LeaseDisclosureServiceTest extends TestCase {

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
	 * Set up fixtures.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->container = $this->createMock(ContainerInterface::class);
		$this->appConfig = $this->createMock(IAppConfig::class);
		$this->appConfig->method('getValueString')->willReturn('shillinq');

	}//end setUp()

	/**
	 * Build the service with an ObjectService stub returning the given leases.
	 *
	 * @param array<int,array<string,mixed>> $leases LeaseContract records.
	 *
	 * @return LeaseDisclosureService
	 */
	private function buildService(array $leases): LeaseDisclosureService {
		$stub = new class($leases) {

			/**
			 * Lease records.
			 *
			 * @var array<int,array<string,mixed>>
			 */
			private array $leases;

			/**
			 * Constructor.
			 *
			 * @param array<int,array<string,mixed>> $leases Lease records.
			 */
			public function __construct(array $leases) {
				$this->leases = $leases;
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
			 * Fluent schema setter.
			 *
			 * @param string $schema Schema slug.
			 *
			 * @return static
			 */
			public function setSchema(string $schema): static {
				return $this;
			}//end setSchema()

			/**
			 * Return leases matching the administration filter.
			 *
			 * @param array<string,mixed> $params Query params.
			 *
			 * @return array<int,array<string,mixed>>
			 */
			public function findAll(array $params = []): array {
				$admin = ($params['filters']['administrationId'] ?? null);
				if ($admin === null) {
					return $this->leases;
				}

				return array_values(
					array_filter(
						$this->leases,
						static function (array|ObjectEntity $lease) use ($admin): bool {
							if ($lease instanceof ObjectEntity) {
								$lease = (array)$lease->getObject();
							}

							return ($lease['administrationId'] ?? null) === $admin;
						}
					)
				);
			}//end findAll()
		};

		$this->container->method('get')->willReturn($stub);

		return new LeaseDisclosureService(
			appConfig: $this->appConfig,
			calculator: new LeaseAmortizationCalculator(),
			logger: $this->createMock(LoggerInterface::class),
			objectService: new DuckObjectServiceAdapter($stub),
		);

	}//end buildService()

	/**
	 * A capitalised vehicle lease populates RoU-by-class and the liability split (REQ-LD-001).
	 *
	 * @return void
	 */
	public function testAggregatesCapitalisedLease(): void {
		$lease = [
			'@self' => ['slug' => 'lease-v'],
			'assetClass' => 'vehicle',
			'status' => 'active',
			'classification' => 'IFRS16-capitalised',
			'nonCancellableTermMonths' => 36,
			'paymentFrequency' => 'monthly',
			'paymentTiming' => 'in-arrears',
			'basePaymentAmount' => 1000.0,
			'ibrPercent' => 4.0,
			'administrationId' => 'adm-1',
			'extensionOptions' => [],
		];

		$table = $this->buildService([$lease])->generateForPeriod('adm-1', '2026');

		self::assertSame('2026', $table['fiscalPeriod']);
		self::assertTrue($table['materializedAtPeriodClose']);

		// RoU asset depreciates to zero over the term, so closing RoU is 0.
		self::assertSame(0.0, $table['totalRouAssetByClass']['vehicle']);
		self::assertGreaterThan(0.0, $table['totalRouDepreciationInPeriod']);

		// First 12 months' principal is current, remainder non-current (REQ-LD-001 51(d)).
		self::assertGreaterThan(0.0, $table['totalLeaseLiabilityCurrent']);
		self::assertGreaterThan(0.0, $table['totalLeaseLiabilityNoncurrent']);

		// Undiscounted maturity total ≈ 36 × 1,000 = 36,000 (REQ-LD-002).
		$maturityTotal = array_sum($table['maturityAnalysis']);
		self::assertEqualsWithDelta(36000.0, $maturityTotal, 1.0);

		// Weighted-average IBR for the only vehicle lease is its own IBR (REQ-LD-003).
		self::assertEqualsWithDelta(4.0, $table['weightedAverageIbrByClass']['vehicle'], 0.01);

	}//end testAggregatesCapitalisedLease()

	/**
	 * findAll() hands back ObjectEntity rows: an active lease as an entity counts
	 * like an array row. The filter kept arrays only, so a closed period's table
	 * came out empty.
	 *
	 * @spec openspec/specs/bookkeeping-lease-disclosures/spec.md
	 *
	 * @return void
	 */
	public function testActiveLeaseAsObjectEntityCounts(): void {
		$entity = new ObjectEntity();
		$entity->setUuid('lease-entity-1');
		$entity->setObject(
			[
				'assetClass' => 'vehicle',
				'status' => 'active',
				'classification' => 'IFRS16-capitalised',
				'nonCancellableTermMonths' => 36,
				'paymentFrequency' => 'monthly',
				'paymentTiming' => 'in-arrears',
				'basePaymentAmount' => 1000.0,
				'ibrPercent' => 4.0,
				'administrationId' => 'adm-e',
				'extensionOptions' => [],
			]
		);

		$table = $this->buildService([$entity])->generateForPeriod('adm-e', '2026');

		self::assertEqualsWithDelta(36000.0, array_sum($table['maturityAnalysis']), 1.0);
		self::assertEqualsWithDelta(12000.0, $table['maturityAnalysis']['lt1y'], 1.0);
	}//end testActiveLeaseAsObjectEntityCounts()

	/**
	 * Exempt leases contribute straight-line expense, no RoU / liability (REQ-LE-003).
	 *
	 * @return void
	 */
	public function testExemptLeaseExpenseOnly(): void {
		$lease = [
			'@self' => ['slug' => 'lease-st'],
			'assetClass' => 'IT-hardware',
			'status' => 'active',
			'classification' => 'short-term-exempt',
			'nonCancellableTermMonths' => 12,
			'paymentFrequency' => 'monthly',
			'paymentTiming' => 'in-arrears',
			'basePaymentAmount' => 850.0,
			'ibrPercent' => 0.0,
			'administrationId' => 'adm-1',
			'extensionOptions' => [],
		];

		$table = $this->buildService([$lease])->generateForPeriod('adm-1', '2026');

		// 12 × 850 = 10,200 short-term expense; no RoU / liability.
		self::assertEqualsWithDelta(10200.0, $table['totalShortTermLeaseExpense'], 0.01);
		self::assertSame(0.0, $table['totalLeaseLiabilityCurrent']);
		self::assertSame(0.0, $table['totalLeaseLiabilityNoncurrent']);

	}//end testExemptLeaseExpenseOnly()

	/**
	 * Short-term and low-value expense are separate lines next to the capitalised depreciation (REQ-LE-004).
	 *
	 * @spec openspec/specs/bookkeeping-lease-exemptions/spec.md#scenario-disclosure-table-separates-exemption-expenses
	 *
	 * @return void
	 */
	public function testShortTermAndLowValueExpenseAreSeparateLines(): void {
		$base = [
			'status' => 'active',
			'paymentFrequency' => 'monthly',
			'paymentTiming' => 'in-arrears',
			'ibrPercent' => 0.0,
			'administrationId' => 'adm-1',
			'extensionOptions' => [],
		];
		$leases = [
			array_merge($base, ['@self' => ['slug' => 'st-1'], 'assetClass' => 'vehicle', 'classification' => 'short-term-exempt', 'nonCancellableTermMonths' => 12, 'basePaymentAmount' => 500.0]),
			array_merge($base, ['@self' => ['slug' => 'st-2'], 'assetClass' => 'vehicle', 'classification' => 'short-term-exempt', 'nonCancellableTermMonths' => 6, 'basePaymentAmount' => 1000.0]),
			array_merge($base, ['@self' => ['slug' => 'lv-1'], 'assetClass' => 'IT-hardware', 'classification' => 'low-value-exempt', 'nonCancellableTermMonths' => 36, 'basePaymentAmount' => 50.0]),
			array_merge($base, ['@self' => ['slug' => 'lv-2'], 'assetClass' => 'IT-hardware', 'classification' => 'low-value-exempt', 'nonCancellableTermMonths' => 12, 'basePaymentAmount' => 25.0]),
			array_merge($base, ['@self' => ['slug' => 'cap-1'], 'assetClass' => 'real-estate', 'classification' => 'IFRS16-capitalised', 'nonCancellableTermMonths' => 36, 'basePaymentAmount' => 1000.0, 'ibrPercent' => 4.0]),
		];

		$table = $this->buildService($leases)->generateForPeriod('adm-1', '2026');

		// 12 x 500 + 6 x 1,000 = 12,000 short-term; 36 x 50 + 12 x 25 = 2,100 low-value.
		self::assertEqualsWithDelta(12000.0, $table['totalShortTermLeaseExpense'], 0.01);
		self::assertEqualsWithDelta(2100.0, $table['totalLowValueLeaseExpense'], 0.01);
		// Only the capitalised lease depreciates and carries a liability.
		self::assertGreaterThan(0.0, $table['totalRouDepreciationInPeriod']);
		self::assertGreaterThan(0.0, $table['totalLeaseLiabilityCurrent']);

	}//end testShortTermAndLowValueExpenseAreSeparateLines()

	/**
	 * Liability-weighted IBR averages two leases of the same class (REQ-LD-003).
	 *
	 * @return void
	 */
	public function testWeightedAverageIbrAcrossTwoLeases(): void {
		$leaseA = [
			'@self' => ['slug' => 'a'],
			'assetClass' => 'vehicle',
			'status' => 'active',
			'classification' => 'IFRS16-capitalised',
			'nonCancellableTermMonths' => 36,
			'paymentFrequency' => 'monthly',
			'paymentTiming' => 'in-arrears',
			'basePaymentAmount' => 1000.0,
			'ibrPercent' => 4.0,
			'administrationId' => 'adm-2',
			'extensionOptions' => [],
		];
		$leaseB = $leaseA;
		$leaseB['@self'] = ['slug' => 'b'];
		$leaseB['ibrPercent'] = 6.0;

		$table = $this->buildService([$leaseA, $leaseB])->generateForPeriod('adm-2', '2026');

		// Equal opening liabilities → simple average of 4% and 6% = 5%.
		self::assertEqualsWithDelta(5.0, $table['weightedAverageIbrByClass']['vehicle'], 0.05);

	}//end testWeightedAverageIbrAcrossTwoLeases()

	/**
	 * Leases of different asset classes land in their own class lines of one table.
	 *
	 * @spec openspec/specs/bookkeeping-lease-disclosures/spec.md
	 *
	 * @return void
	 */
	public function testLeasesOfDifferentClassesGetTheirOwnLinesInOneTable(): void {
		$vehicle = [
			'@self' => ['slug' => 'lease-v'],
			'assetClass' => 'vehicle',
			'status' => 'active',
			'classification' => 'IFRS16-capitalised',
			'nonCancellableTermMonths' => 60,
			'paymentFrequency' => 'monthly',
			'paymentTiming' => 'in-arrears',
			'basePaymentAmount' => 1000.0,
			'ibrPercent' => 4.2,
			'administrationId' => 'adm-3',
			'extensionOptions' => [],
		];
		$hardware = $vehicle;
		$hardware['@self'] = ['slug' => 'lease-it'];
		$hardware['assetClass'] = 'IT-hardware';
		$hardware['ibrPercent'] = 4.5;

		$table = $this->buildService([$vehicle, $hardware])->generateForPeriod('adm-3', '2026');

		self::assertArrayHasKey('IT-hardware', $table['totalRouAssetByClass']);
		self::assertSame(0.0, $table['totalRouAssetByClass']['other']);
		self::assertGreaterThan(0.0, $table['totalLeaseLiabilityCurrent']);
		self::assertEqualsWithDelta(4.2, $table['weightedAverageIbrByClass']['vehicle'], 0.01);
		self::assertEqualsWithDelta(4.5, $table['weightedAverageIbrByClass']['IT-hardware'], 0.01);
		// Two 60-month leases at 1,000 a month: 120,000 undiscounted across the buckets.
		self::assertEqualsWithDelta(120000.0, array_sum($table['maturityAnalysis']), 1.0);

	}//end testLeasesOfDifferentClassesGetTheirOwnLinesInOneTable()

	/**
	 * Only active / modified leases are aggregated; drafts are excluded (REQ-LD-001).
	 *
	 * @return void
	 */
	public function testDraftLeasesExcluded(): void {
		$draft = [
			'@self' => ['slug' => 'draft'],
			'assetClass' => 'vehicle',
			'status' => 'draft',
			'classification' => 'IFRS16-capitalised',
			'nonCancellableTermMonths' => 36,
			'paymentFrequency' => 'monthly',
			'paymentTiming' => 'in-arrears',
			'basePaymentAmount' => 1000.0,
			'ibrPercent' => 4.0,
			'administrationId' => 'adm-3',
			'extensionOptions' => [],
		];

		$table = $this->buildService([$draft])->generateForPeriod('adm-3', '2026');
		self::assertSame(0.0, $table['totalLeaseLiabilityCurrent']);
		self::assertSame(0.0, $table['totalInterestExpense']);

	}//end testDraftLeasesExcluded()

	/**
	 * exportToCSV flattens the disclosure payload to header + section rows (task 10.3).
	 *
	 * @return void
	 */
	public function testExportToCsvFlattensPayload(): void {
		$lease = [
			'@self' => ['slug' => 'lease-v'],
			'assetClass' => 'vehicle',
			'status' => 'active',
			'classification' => 'IFRS16-capitalised',
			'nonCancellableTermMonths' => 36,
			'paymentFrequency' => 'monthly',
			'paymentTiming' => 'in-arrears',
			'basePaymentAmount' => 1000.0,
			'ibrPercent' => 4.0,
			'administrationId' => 'adm-csv',
			'extensionOptions' => [],
		];

		$service = $this->buildService([$lease]);
		$table = $service->generateForPeriod('adm-csv', '2026');
		$csv = $service->exportToCSV($table);

		self::assertStringContainsString('section,label,value', $csv);
		self::assertStringContainsString('header,fiscalPeriod,2026', $csv);
		self::assertStringContainsString('rou-by-class,vehicle,', $csv);
		self::assertStringContainsString('maturity-analysis,lt1y,', $csv);
		self::assertStringContainsString('weighted-average-ibr,vehicle,', $csv);
		self::assertStringContainsString('totals,totalLeaseLiabilityCurrent,', $csv);
		self::assertStringEndsWith("\n", $csv);

	}//end testExportToCsvFlattensPayload()

	/**
	 * exportToCSV escapes commas / quotes per RFC 4180.
	 *
	 * @return void
	 */
	public function testExportToCsvEscapesQuotesAndCommas(): void {
		$service = $this->buildService([]);

		$csv = $service->exportToCSV(
			[
				'fiscalPeriod' => '2026',
				'administrationId' => 'adm-quote',
				'materializedAtPeriodClose' => true,
				'qualitativeNarrative' => 'Lessor "Acme, Inc." reviewed contracts.',
			]
		);

		self::assertStringContainsString('"Lessor ""Acme, Inc."" reviewed contracts."', $csv);

	}//end testExportToCsvEscapesQuotesAndCommas()

	/**
	 * exportDisclosureNoteToHtml renders a self-contained HTML document
	 * with the IFRS 16 sections (Task 10.2 skeleton).
	 *
	 * @return void
	 */
	public function testExportDisclosureNoteToHtmlRendersSections(): void {
		$service = $this->buildService([]);
		$disclosure = [
			'fiscalPeriod' => '2026',
			'administrationId' => 'adm-pdf',
			'closingRouByClass' => ['vehicle' => 1500.0, 'real-estate' => 2500.0],
			'maturityAnalysis' => ['lt1y' => 12000.0, '1to2y' => 12000.0],
			'weightedAverageIbrByClass' => ['vehicle' => 4.2],
			'totalLeaseLiabilityCurrent' => 9000.0,
			'totalLeaseLiabilityNoncurrent' => 30000.0,
			'totalInterestExpense' => 1500.0,
			'totalShortTermLeaseExpense' => 500.0,
			'totalLowValueLeaseExpense' => 0.0,
			'totalVariableLeaseExpense' => 0.0,
			'qualitativeNarrative' => 'The entity leases assets recognised under IFRS 16.',
		];

		$html = $service->exportDisclosureNoteToHtml($disclosure, 'en');

		self::assertStringContainsString('<!DOCTYPE html>', $html);
		self::assertStringContainsString('<html lang="en">', $html);
		self::assertStringContainsString('IFRS 16 Disclosure Note', $html);
		self::assertStringContainsString('Closing right-of-use asset by class', $html);
		self::assertStringContainsString('Undiscounted maturity analysis', $html);
		self::assertStringContainsString('Weighted-average incremental borrowing rate by class', $html);
		self::assertStringContainsString('Qualitative narrative', $html);
		self::assertStringContainsString('vehicle', $html);

	}//end testExportDisclosureNoteToHtmlRendersSections()

	/**
	 * Dutch language flag flips both the <html lang="nl"> attribute and
	 * the section headings to the Dutch labels.
	 *
	 * @return void
	 */
	public function testExportDisclosureNoteToHtmlDutch(): void {
		$service = $this->buildService([]);
		$html = $service->exportDisclosureNoteToHtml(
			[
				'fiscalPeriod' => '2026',
				'closingRouByClass' => ['vehicle' => 100.0],
				'maturityAnalysis' => ['lt1y' => 12000.0],
			],
			'nl'
		);

		self::assertStringContainsString('<html lang="nl">', $html);
		self::assertStringContainsString('IFRS 16-toelichting', $html);
		self::assertStringContainsString('Looptijdanalyse', $html);
		self::assertStringContainsString('Boekwaarde gebruiksrechtactivum', $html);

	}//end testExportDisclosureNoteToHtmlDutch()

	/**
	 * exportDisclosureNoteToPDF wraps the HTML in the docudesk-render envelope
	 * with status pending-pdf-pipeline (Task 10.2).
	 *
	 * @return void
	 */
	public function testExportDisclosureNoteToPDFEnvelope(): void {
		$service = $this->buildService([]);
		$envelope = $service->exportDisclosureNoteToPDF(
			['fiscalPeriod' => '2026', 'administrationId' => 'adm-pdf'],
			'en'
		);

		self::assertSame('lease-disclosure-note', $envelope['kind']);
		self::assertSame('pending-pdf-pipeline', $envelope['status']);
		self::assertSame('2026', $envelope['fiscalPeriod']);
		self::assertSame('en', $envelope['language']);
		self::assertStringContainsString('<!DOCTYPE html>', $envelope['html']);

	}//end testExportDisclosureNoteToPDFEnvelope()

	/**
	 * exportToXBRL produces the iXBRL skeleton with the IFRS-full facts
	 * the bookkeeping-sbr-xbrl-reporting integration consumes (Task 10.4).
	 *
	 * @return void
	 */
	public function testExportToXbrlSkeletonShape(): void {
		$service = $this->buildService([]);
		$payload = $service->exportToXBRL(
			[
				'fiscalPeriod' => '2026',
				'totalLeaseLiabilityCurrent' => 9000.0,
				'totalLeaseLiabilityNoncurrent' => 30000.0,
				'totalInterestExpense' => 1500.0,
				'totalShortTermLeaseExpense' => 500.0,
			]
		);

		self::assertSame('lease-disclosure-xbrl', $payload['kind']);
		self::assertSame('pending-sbr-xbrl-reporting', $payload['status']);
		self::assertSame('ctx-2026', $payload['contextRef']);
		self::assertSame('ifrs-full-2024', $payload['taxonomy']);
		self::assertArrayHasKey('ifrs-full:LeaseLiabilitiesCurrent', $payload['facts']);
		self::assertSame(9000.0, $payload['facts']['ifrs-full:LeaseLiabilitiesCurrent']);
		self::assertSame(1500.0, $payload['facts']['ifrs-full:InterestExpenseOnLeaseLiabilities']);

	}//end testExportToXbrlSkeletonShape()

	/**
	 * Every export of a full, a sparse and an empty disclosure.
	 *
	 * @return array<string,mixed>
	 */
	private function exportGrid(): array {
		$service = $this->buildService([]);
		$full = [
			'fiscalPeriod' => '2026 Q1 <draft>',
			'administrationId' => 'adm-1',
			'materializedAtPeriodClose' => 1,
			'closingRouByClass' => ['vehicles' => 1234.5, 'real-estate' => '10', 'it, "equip"' => null],
			'maturityAnalysis' => ['lt1y' => 100, 'gt5y' => 0],
			'weightedAverageIbrByClass' => ['vehicles' => 4.25],
			'totalRouAsset' => '99.9',
			'totalRouAdditionsInPeriod' => 5,
			'totalRouDisposalsInPeriod' => null,
			'totalLeaseLiabilityCurrent' => 12.345,
			'totalLeaseLiabilityNoncurrent' => '7',
			'totalInterestExpense' => 1,
			'totalShortTermLeaseExpense' => 2,
			'totalVariableLeaseExpense' => 3,
			'qualitativeNarrative' => "Line one & two\nLine \"three\"",
		];
		$sparse = ['fiscalPeriod' => '', 'materializedAtPeriodClose' => '0', 'qualitativeNarrative' => '', 'totalLowValueLeaseExpense' => 4];
		$out = [];
		foreach (['full' => $full, 'sparse' => $sparse, 'empty' => []] as $label => $disclosure) {
			$out[$label] = [
				'csv' => $service->exportToCSV($disclosure),
				'html.en' => $service->exportDisclosureNoteToHtml($disclosure),
				'html.nl' => $service->exportDisclosureNoteToHtml($disclosure, 'nl'),
				'html.fr' => $service->exportDisclosureNoteToHtml($disclosure, 'fr'),
				'pdf.nl' => $service->exportDisclosureNoteToPDF($disclosure, 'nl'),
				'pdf.de' => $service->exportDisclosureNoteToPDF($disclosure, 'de'),
				'xbrl' => $service->exportToXBRL($disclosure),
			];
		}

		return $out;

	}//end exportGrid()

	/**
	 * Pin every export against the golden fixture.
	 *
	 * @return void
	 */
	public function testExportsMatchTheGolden(): void {
		$golden = (string)file_get_contents(__DIR__ . '/fixtures/lease-disclosure-exports-golden.json');
		self::assertSame($golden, json_encode($this->exportGrid(), (JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION)) . "\n");

	}//end testExportsMatchTheGolden()

	/**
	 * Build the service over a mocked ObjectService.
	 *
	 * @param \OCA\OpenRegister\Contract\ObjectServiceInterface&MockObject $objectService The mock.
	 * @param LoggerInterface|null                                           $logger        Optional logger.
	 *
	 * @return LeaseDisclosureService
	 */
	private function serviceOver(\OCA\OpenRegister\Contract\ObjectServiceInterface&MockObject $objectService, ?LoggerInterface $logger = null): LeaseDisclosureService {
		return new LeaseDisclosureService(
			appConfig: $this->appConfig,
			calculator: new LeaseAmortizationCalculator(),
			logger: ($logger ?? $this->createMock(LoggerInterface::class)),
			objectService: $objectService,
		);

	}//end serviceOver()

	/**
	 * A failed lease read is logged and yields an empty disclosure rather
	 * than an exception; scalar rows are dropped.
	 *
	 * @return void
	 */
	public function testReadFailureYieldsAnEmptyDisclosure(): void {
		$objectService = $this->createMock(\OCA\OpenRegister\Contract\ObjectServiceInterface::class);
		$objectService->method('setRegister')->willReturnSelf();
		$objectService->method('setSchema')->willReturnSelf();
		$objectService->method('findAll')->willThrowException(new \RuntimeException('or down'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::once())->method('warning')
			->with('LeaseDisclosureService: failed to read leases for disclosure', ['administrationId' => 'adm-1', 'exception' => 'or down']);

		$table = $this->serviceOver($objectService, $logger)->generateForPeriod('adm-1', '2026');

		self::assertSame(0.0, array_sum($table['maturityAnalysis']));
		self::assertSame(0.0, $table['totalLeaseLiabilityCurrent']);

		$scalarRows = $this->createMock(\OCA\OpenRegister\Contract\ObjectServiceInterface::class);
		$scalarRows->method('setRegister')->willReturnSelf();
		$scalarRows->method('setSchema')->willReturnSelf();
		$scalarRows->method('findAll')->willReturn(['not-a-row', 42]);
		self::assertSame(0.0, array_sum($this->serviceOver($scalarRows)->generateForPeriod('adm-1', '2026')['maturityAnalysis']));

	}//end testReadFailureYieldsAnEmptyDisclosure()

	/**
	 * Re-materialising a period reuses the id of the table stored for exactly
	 * that administration and period (an entity row), skipping other rows.
	 *
	 * @return void
	 */
	public function testMaterialiseReplacesTheStoredTableOfThatPeriod(): void {
		$stored = new class implements \JsonSerializable {
			public function jsonSerialize(): array {
				return ['@self' => ['id' => 'tbl-2026'], 'administrationId' => 'adm-1', 'fiscalPeriod' => '2026'];
			}
		};
		$objectService = $this->createMock(\OCA\OpenRegister\Contract\ObjectServiceInterface::class);
		$objectService->method('setRegister')->willReturnSelf();
		$objectService->method('setSchema')->willReturnSelf();
		$objectService->method('findAll')->willReturnCallback(
			static fn (array $params): array => isset($params['filters']['fiscalPeriod']) === true
				? [['id' => 'tbl-other', 'administrationId' => 'adm-1', 'fiscalPeriod' => '2025'], 'junk', $stored]
				: []
		);
		$objectService->expects(self::once())->method('saveObject')
			->with(
				self::callback(static fn (array $table): bool => $table['id'] === 'tbl-2026' && $table['fiscalPeriod'] === '2026'),
				self::callback(static fn ($options): bool => $options->uuid === 'tbl-2026')
			);

		$table = $this->serviceOver($objectService)->materialiseForPeriod('adm-1', '2026');

		self::assertSame('tbl-2026', $table['id']);
		self::assertArrayHasKey('generatedAt', $table);

	}//end testMaterialiseReplacesTheStoredTableOfThatPeriod()

	/**
	 * A lease with an unknown asset class counts under `other`, and a lease
	 * that is neither capitalised nor exempt contributes nothing.
	 *
	 * @return void
	 */
	public function testUnknownClassFallsBackToOtherAndUnclassifiedLeasesAreIgnored(): void {
		$base = [
			'status' => 'active',
			'nonCancellableTermMonths' => 12,
			'paymentFrequency' => 'monthly',
			'paymentTiming' => 'in-arrears',
			'basePaymentAmount' => 100.0,
			'ibrPercent' => 5.0,
			'extensionOptions' => [],
		];
		$service = $this->buildService([]);

		$figures = $service->aggregateFromLeases(
			[
				$base + ['assetClass' => 'spaceship', 'classification' => 'IFRS16-capitalised'],
				$base + ['assetClass' => 'vehicle', 'classification' => 'pending'],
			]
		);

		self::assertEqualsWithDelta(5.0, $figures['weightedAverageIbrByClass']['other'], 0.01);
		self::assertEqualsWithDelta(1200.0, array_sum($figures['maturityAnalysis']), 1.0);
		self::assertSame(0.0, $figures['weightedAverageIbrByClass']['vehicle']);

	}//end testUnknownClassFallsBackToOtherAndUnclassifiedLeasesAreIgnored()

	/**
	 * A 48-month lease paying 1,000 a month lands 12,000 undiscounted in each of its first four year buckets.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bookkeeping-lease-disclosures/spec.md
	 */
	public function testMaturityAnalysisSpreadsTheUndiscountedPaymentsOverYearBuckets(): void {
		$lease = [
			'status' => 'active',
			'assetClass' => 'vehicle',
			'classification' => 'IFRS16-capitalised',
			'nonCancellableTermMonths' => 48,
			'paymentFrequency' => 'monthly',
			'paymentTiming' => 'in-arrears',
			'basePaymentAmount' => 1000.0,
			'ibrPercent' => 5.0,
			'extensionOptions' => [],
		];

		$figures = $this->buildService([])->aggregateFromLeases([$lease]);
		$maturity = $figures['maturityAnalysis'];

		self::assertEqualsWithDelta(12000.0, $maturity['lt1y'], 0.05);
		self::assertEqualsWithDelta(12000.0, $maturity['y1to2'], 0.05);
		self::assertEqualsWithDelta(12000.0, $maturity['y2to3'], 0.05);
		self::assertEqualsWithDelta(12000.0, $maturity['y3to4'], 0.05);
		self::assertEqualsWithDelta(0.0, $maturity['y4to5'], 0.05);
		self::assertEqualsWithDelta(0.0, $maturity['gt5y'], 0.05);
		self::assertEqualsWithDelta(48000.0, array_sum($maturity), 0.05);

	}//end testMaturityAnalysisSpreadsTheUndiscountedPaymentsOverYearBuckets()

	/**
	 * Leases of the four asset classes each get their own weighted-average IBR, and the RoU asset is listed for every class.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bookkeeping-lease-disclosures/spec.md
	 */
	public function testEveryAssetClassCarriesItsOwnWeightedAverageIbr(): void {
		$base = [
			'status' => 'active',
			'classification' => 'IFRS16-capitalised',
			'nonCancellableTermMonths' => 36,
			'paymentFrequency' => 'monthly',
			'paymentTiming' => 'in-arrears',
			'basePaymentAmount' => 1000.0,
			'extensionOptions' => [],
		];

		$figures = $this->buildService([])->aggregateFromLeases(
			[
				$base + ['assetClass' => 'vehicle', 'ibrPercent' => 4.2],
				$base + ['assetClass' => 'real-estate', 'ibrPercent' => 3.8],
				$base + ['assetClass' => 'IT-hardware', 'ibrPercent' => 4.5],
				$base + ['assetClass' => 'machinery', 'ibrPercent' => 4.0],
			]
		);

		$ibr = $figures['weightedAverageIbrByClass'];
		self::assertEqualsWithDelta(4.2, $ibr['vehicle'], 0.01);
		self::assertEqualsWithDelta(3.8, $ibr['real-estate'], 0.01);
		self::assertEqualsWithDelta(4.5, $ibr['IT-hardware'], 0.01);
		self::assertEqualsWithDelta(4.0, $ibr['machinery'], 0.01);
		self::assertSame(0.0, $ibr['other']);
		self::assertSame(
			['vehicle', 'real-estate', 'IT-hardware', 'machinery', 'other'],
			array_keys($figures['totalRouAssetByClass'])
		);
		self::assertEqualsWithDelta(144000.0, array_sum($figures['maturityAnalysis']), 1.0);

	}//end testEveryAssetClassCarriesItsOwnWeightedAverageIbr()

	/**
	 * The narrative counts the leases in force, not the terminated ones read for the disposals.
	 *
	 * @return void
	 */
	public function testTheNarrativeCountsOnlyLeasesInForce(): void {
		$base = [
			'assetClass' => 'vehicle',
			'classification' => 'IFRS16-capitalised',
			'commencementDate' => '2023-03-01',
			'nonCancellableTermMonths' => 24,
			'paymentFrequency' => 'monthly',
			'paymentTiming' => 'in-arrears',
			'basePaymentAmount' => 1000.0,
			'ibrPercent' => 4.0,
			'administrationId' => 'adm-1',
			'extensionOptions' => [],
		];
		$leases = [
			array_merge($base, ['status' => 'active']),
			array_merge($base, ['status' => 'terminated', 'terminationDate' => '2024-03-01']),
			array_merge($base, ['status' => 'terminated', 'terminationDate' => '2024-05-01']),
		];

		$table = $this->buildService($leases)->generateForPeriod('adm-1', '2024');

		self::assertStringContainsString('1 lease(s) were active or modified', $table['qualitativeNarrative']);
		self::assertGreaterThan(0.0, $table['totalRouDisposalsInPeriod']);

	}//end testTheNarrativeCountsOnlyLeasesInForce()
}//end class
