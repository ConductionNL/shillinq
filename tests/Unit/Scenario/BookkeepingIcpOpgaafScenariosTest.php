<?php

/**
 * Scenario tests for the bookkeeping-icp-opgaaf spec.
 *
 * Each test drives the shipped IcpService and IcpFinalizeGuard with the GIVEN
 * of one spec scenario and asserts its THEN. These scenarios have no screen of
 * their own, so this suite is their proof instead of a Playwright test.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Scenario
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bookkeeping-icp-opgaaf/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Scenario;

use OCA\Shillinq\Lifecycle\IcpFinalizeGuard;
use OCA\Shillinq\Service\IcpCalculator;
use OCA\Shillinq\Service\IcpService;
use OCA\Shillinq\Tests\Unit\Service\Support\DuckObjectServiceAdapter;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * One test per bookkeeping-icp-opgaaf scenario that the service and guard decide.
 */
final class BookkeepingIcpOpgaafScenariosTest extends TestCase {

	/**
	 * Build the service over an in-memory IcpSupply / VatReturn store.
	 *
	 * @param array<int,array<string,mixed>> $supplies IcpSupply rows.
	 * @param array<int,array<string,mixed>> $returns  VatReturn rows.
	 *
	 * @return IcpService
	 */
	private function service(array $supplies, array $returns=[]): IcpService {
		$stub = new class($supplies, $returns) {

			/**
			 * Active schema slug.
			 *
			 * @var string
			 */
			private string $schema = '';

			/**
			 * Constructor.
			 *
			 * @param array<int,array<string,mixed>> $supplies IcpSupply rows.
			 * @param array<int,array<string,mixed>> $returns  VatReturn rows.
			 */
			public function __construct(private array $supplies, private array $returns) {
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
				$this->schema = $schema;
				return $this;
			}//end setSchema()

			/**
			 * Return the rows of the active schema, applying equality filters.
			 *
			 * @param array<string,mixed> $params Query parameters.
			 *
			 * @return array<int,array<string,mixed>>
			 */
			public function findAll(array $params=[]): array {
				$bySchema = ['IcpSupply' => $this->supplies, 'VatReturn' => $this->returns];
				$rows     = ($bySchema[$this->schema] ?? []);
				$filters = ($params['filters'] ?? []);
				return array_values(
					array_filter(
						$rows,
						static function (array $row) use ($filters): bool {
							foreach ($filters as $key => $value) {
								if (($row[$key] ?? null) !== $value) {
									return false;
								}
							}

							return true;
						}
					)
				);
			}//end findAll()
		};

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn('shillinq');

		return new IcpService(
			appConfig: $appConfig,
			calculator: new IcpCalculator(),
			objectService: new DuckObjectServiceAdapter($stub)
		);
	}//end service()

	/**
	 * One IcpSupply row of administration adm-1.
	 *
	 * @param string $date   Supply date.
	 * @param string $buyer  Buyer VAT-ID.
	 * @param string $type   Supply type (L, S or T).
	 * @param float  $amount Amount excl. VAT.
	 *
	 * @return array<string,mixed>
	 */
	private function supply(string $date, string $buyer, string $type, float $amount): array {
		return [
			'administrationId' => 'adm-1',
			'supplyDate'       => $date,
			'buyerVatId'       => $buyer,
			'supplyType'       => $type,
			'amountExclVat'    => $amount,
		];
	}//end supply()

	/**
	 * The 2026-Q2 BTW-aangifte of adm-1 with the given rubriek 3b.
	 *
	 * @param float $rubriek3b Rubriek 3b value.
	 *
	 * @return array<string,mixed>
	 */
	private function vatReturn(float $rubriek3b): array {
		return [
			'administrationId' => 'adm-1',
			'periodType'       => 'quarter',
			'periodYear'       => '2026',
			'periodQuarter'    => '2',
			'rubriek3b'        => $rubriek3b,
		];
	}//end vatReturn()

	/**
	 * Run the finalize guard against a Q2 ledger and report the logged warnings.
	 *
	 * @param array<int,array<string,mixed>> $supplies IcpSupply rows.
	 * @param array<int,array<string,mixed>> $returns  VatReturn rows.
	 * @param array<int,string>              $warnings Receives the warning messages.
	 *
	 * @return bool Whether finalization may proceed.
	 */
	private function finalize(array $supplies, array $returns, array &$warnings): bool {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->method('warning')->willReturnCallback(
			static function (string $message) use (&$warnings): void {
				$warnings[] = $message;
			}
		);
		$guard = new IcpFinalizeGuard(icpService: $this->service($supplies, $returns), logger: $logger);

		return $guard->canFinalize(administrationId: 'adm-1', period: '2026-Q2');
	}//end finalize()

	/**
	 * Scenario: Aggregation of mixed goods and services to same buyer.
	 *
	 * @return void
	 */
	public function testAggregationOfMixedGoodsAndServicesToSameBuyer(): void {
		$supplies = [];
		for ($i = 0; $i < 12; $i++) {
			$supplies[] = $this->supply('2026-05-0'.(($i % 9) + 1), 'BE0123456789', 'L', 2500.0);
		}

		foreach ([1500.0, 1500.0, 2000.0] as $i => $amount) {
			$supplies[] = $this->supply('2026-06-1'.$i, 'BE0123456789', 'S', $amount);
		}

		$ledger = $this->service($supplies)->ledger(administrationId: 'adm-1', period: '2026-Q2');

		self::assertCount(2, $ledger['lines']);
		self::assertSame('BE0123456789', $ledger['lines'][0]['buyerVatId']);
		self::assertSame('L', $ledger['lines'][0]['supplyType']);
		self::assertSame(30000.0, $ledger['lines'][0]['amountExclVat']);
		self::assertSame('BE0123456789', $ledger['lines'][1]['buyerVatId']);
		self::assertSame('S', $ledger['lines'][1]['supplyType']);
		self::assertSame(5000.0, $ledger['lines'][1]['amountExclVat']);
	}//end testAggregationOfMixedGoodsAndServicesToSameBuyer()

	/**
	 * Scenario: Credit note appears in filing period, not original invoice period.
	 *
	 * @return void
	 */
	public function testCreditNoteAppearsInFilingPeriodNotOriginalInvoicePeriod(): void {
		$supplies = [
			$this->supply('2026-02-10', 'BE0123456789', 'L', 1000.0),
			$this->supply('2026-05-20', 'BE0123456789', 'L', -500.0),
		];
		$service  = $this->service($supplies);

		$q2 = $service->ledger(administrationId: 'adm-1', period: '2026-Q2');
		self::assertCount(1, $q2['lines']);
		self::assertSame('BE0123456789', $q2['lines'][0]['buyerVatId']);
		self::assertSame('L', $q2['lines'][0]['supplyType']);
		self::assertSame(-500.0, $q2['lines'][0]['amountExclVat']);

		$q1 = $service->ledger(administrationId: 'adm-1', period: '2026-Q1');
		self::assertCount(1, $q1['lines']);
		self::assertSame(1000.0, $q1['lines'][0]['amountExclVat']);
	}//end testCreditNoteAppearsInFilingPeriodNotOriginalInvoicePeriod()

	/**
	 * Scenario: Triangulation line reported separately from goods line.
	 *
	 * @return void
	 */
	public function testTriangulationLineReportedSeparatelyFromGoodsLine(): void {
		$supplies = [
			$this->supply('2026-04-10', 'FR0123456789', 'L', 10000.0),
			$this->supply('2026-04-12', 'FR0123456789', 'T', 5000.0),
		];

		$ledger = $this->service($supplies)->ledger(administrationId: 'adm-1', period: '2026-Q2');

		self::assertCount(2, $ledger['lines']);
		$byType = [];
		foreach ($ledger['lines'] as $line) {
			self::assertSame('FR0123456789', $line['buyerVatId']);
			$byType[$line['supplyType']] = $line['amountExclVat'];
		}

		self::assertSame(['L' => 10000.0, 'T' => 5000.0], $byType);
		self::assertNotContains(15000.0, array_values($byType));
	}//end testTriangulationLineReportedSeparatelyFromGoodsLine()

	/**
	 * Scenario: Exact match between ICP total and rubriek 3b.
	 *
	 * @return void
	 */
	public function testExactMatchBetweenIcpTotalAndRubriek3b(): void {
		$warnings = [];
		$allowed  = $this->finalize(
			[$this->supply('2026-05-05', 'BE0123456789', 'L', 87450.12)],
			[$this->vatReturn(87450.12)],
			$warnings
		);

		self::assertTrue($allowed);
		self::assertSame([], $warnings);
	}//end testExactMatchBetweenIcpTotalAndRubriek3b()

	/**
	 * Scenario: Divergence within EUR 1 tolerance.
	 *
	 * @return void
	 */
	public function testDivergenceWithinEurOneToleranceSucceeds(): void {
		$warnings = [];
		$allowed  = $this->finalize(
			[$this->supply('2026-05-05', 'BE0123456789', 'L', 87450.50)],
			[$this->vatReturn(87450.00)],
			$warnings
		);

		self::assertTrue($allowed);
	}//end testDivergenceWithinEurOneToleranceSucceeds()

	/**
	 * Scenario: Divergence exceeds tolerance.
	 *
	 * @spec openspec/specs/bookkeeping-icp-opgaaf/spec.md#scenario-divergence-exceeds-tolerance
	 *
	 * @return void
	 */
	public function testDivergenceBeyondToleranceDeniesFinalize(): void {
		$warnings = [];
		$allowed  = $this->finalize(
			[$this->supply('2026-05-05', 'BE0123456789', 'L', 87450.12)],
			[$this->vatReturn(87200.00)],
			$warnings
		);

		self::assertFalse($allowed, 'a EUR 250.12 divergence is beyond the EUR 1 tolerance');
		self::assertSame([], $warnings, 'the BTW-aangifte exists, so the denial is not the missing-return one');
	}//end testDivergenceBeyondToleranceDeniesFinalize()

	/**
	 * Scenario: BTW-aangifte does not yet exist for the period.
	 *
	 * @return void
	 */
	public function testBtwAangifteMissingDeniesFinalizeWithIcpBtwMissing(): void {
		$warnings = [];
		$allowed  = $this->finalize([$this->supply('2026-05-05', 'BE0123456789', 'L', 1000.0)], [], $warnings);

		self::assertFalse($allowed);
		self::assertCount(1, $warnings);
		self::assertStringContainsString('icp.btw.missing', $warnings[0]);
	}//end testBtwAangifteMissingDeniesFinalizeWithIcpBtwMissing()

	/**
	 * Scenario: Valid XBRL generation for 2-line filing.
	 *
	 * Each element carries its own buyer, supply code and amount; the supply
	 * codes are not merely present somewhere in the instance.
	 *
	 * @return void
	 */
	public function testValidXbrlGenerationForTwoLineFiling(): void {
		$xml = (new IcpCalculator())->composeXbrl(
			period: '2026-Q2',
			filerVatId: 'NL0987654321',
			lines: [
				['buyerVatId' => 'BE0123456789', 'supplyType' => 'L', 'amountExclVat' => 30000.0],
				['buyerVatId' => 'BE0123456789', 'supplyType' => 'S', 'amountExclVat' => 5000.0],
			]
		);

		$doc = new \DOMDocument();
		self::assertTrue($doc->loadXML($xml), 'the instance is well-formed XML');
		$xpath = new \DOMXPath($doc);
		$xpath->registerNamespace('gl-cor', 'http://www.xbrl.org/int/gl/cor/2025-12-01');
		$xpath->registerNamespace('bd-i', 'http://www.nltaxonomie.nl/nt18/bd/bd-instance');

		self::assertSame('2026-Q2', $xpath->evaluate('string(//gl-cor:periodIdentifier)'));
		$elements = $xpath->query('//bd-i:IntracommunautairePrestatieMutatieSpecificatie');
		self::assertSame(2, $elements->length);

		$pairs = [];
		foreach ($elements as $element) {
			$pairs[] = [
				$xpath->evaluate('string(bd-i:supplyCode)', $element),
				$xpath->evaluate('string(bd-i:buyerVatId)', $element),
				$xpath->evaluate('string(bd-i:amount)', $element),
			];
		}

		self::assertSame(
			[['L', 'BE0123456789', '30000.00'], ['S', 'BE0123456789', '5000.00']],
			$pairs,
			'the goods element holds EUR 30,000.00 and the services element EUR 5,000.00'
		);
	}//end testValidXbrlGenerationForTwoLineFiling()

	/**
	 * Scenario: Valid XBRL generation, amounts to two decimals and a triangulation code.
	 *
	 * @return void
	 */
	public function testXbrlAmountsHaveTwoDecimalsAndTriangulationKeepsItsCode(): void {
		$xml = (new IcpCalculator())->composeXbrl(
			period: '2026-06',
			filerVatId: 'NL0987654321',
			lines: [
				['buyerVatId' => 'DE123456789', 'supplyType' => 'L', 'amountExclVat' => 12.5],
				['buyerVatId' => 'FR1234567890A', 'supplyType' => 'T', 'amountExclVat' => 7.0],
			]
		);

		self::assertStringContainsString('<bd-i:amount>12.50</bd-i:amount>', $xml);
		self::assertStringContainsString('<bd-i:amount>7.00</bd-i:amount>', $xml);
		self::assertStringContainsString('<bd-i:supplyCode>T</bd-i:supplyCode>', $xml);
		self::assertStringContainsString('<gl-cor:periodIdentifier>2026-06</gl-cor:periodIdentifier>', $xml);
		self::assertSame(2, substr_count($xml, '<bd-i:amount>'));
	}//end testXbrlAmountsHaveTwoDecimalsAndTriangulationKeepsItsCode()
}//end class
