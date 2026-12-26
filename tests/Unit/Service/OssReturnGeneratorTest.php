<?php

/**
 * Unit tests for OssReturnGenerator (pure aggregation).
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
 * @spec openspec/changes/bookkeeping-btw-oss-eu/specs/bookkeeping-btw-oss-eu/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Shillinq\Service\OssReturnGenerator;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

/**
 * Covers REQ-OSS-004 (quarterly aggregation, credit-note netting) and REQ-OSS-010.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
class OssReturnGeneratorTest extends TestCase {

	/**
	 * The generator under test (container is never touched by aggregate()).
	 *
	 * @var OssReturnGenerator
	 */
	private OssReturnGenerator $generator;

	/**
	 * Set up fixtures.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$container = $this->createMock(ContainerInterface::class);
		$appConfig = $this->createMock(IAppConfig::class);
		$this->generator = new OssReturnGenerator( $appConfig,
			objectService: $this->createMock(ObjectServiceInterface::class),
		);

	}//end setUp()

	/**
	 * Build an OSS-eligible document fixture.
	 *
	 * @param string $country Destination country code.
	 * @param float $net Net amount.
	 * @param float $vat VAT amount.
	 * @param float $rate VAT rate percentage.
	 * @param bool $credit True to mark as a credit note.
	 *
	 * @return array<string,mixed>
	 */
	private function doc(string $country, float $net, float $vat, float $rate, bool $credit = false): array {
		$document = [
			'netAmount' => $net,
			'vatAmount' => $vat,
			'ossContext' => [
				'ossEligible' => true,
				'destinationCountry' => $country,
				'appliedRateCategory' => 'standard',
				'appliedVatRate' => $rate,
			],
		];
		if ($credit === true) {
			$document['documentType'] = 'credit-note';
		}

		return $document;
	}//end doc()

	/**
	 * Aggregation groups by (country, rate category) and sums base + VAT (REQ-OSS-004).
	 *
	 * @return void
	 */
	public function testAggregateGroupsByCountryAndRate(): void {
		$documents = [
			$this->doc('DE', 1000.0, 190.0, 19.0),
			$this->doc('DE', 2000.0, 380.0, 19.0),
			$this->doc('FR', 500.0, 100.0, 20.0),
			// Non-OSS document ignored.
			['netAmount' => 9999.0],
		];

		$result = $this->generator->aggregate($documents);
		self::assertCount(2, $result['lineItems']);
		self::assertSame(3500.0, $result['totalTaxableBase']);
		self::assertSame(670.0, $result['totalVatAmount']);

		// DE line is the summed pair.
		$de = array_values(array_filter($result['lineItems'], static fn ($l) => $l['countryCode'] === 'DE'))[0];
		self::assertSame(3000.0, $de['taxableBase']);
		self::assertSame(570.0, $de['vatAmount']);

	}//end testAggregateGroupsByCountryAndRate()

	/**
	 * A credit note nets against the original country/category (REQ-OSS-004 second scenario).
	 *
	 * @return void
	 */
	public function testAggregateNetsCreditNotes(): void {
		$documents = [
			$this->doc('DE', 1000.0, 190.0, 19.0),
			$this->doc('DE', 300.0, 57.0, 19.0, true),
		];

		$result = $this->generator->aggregate($documents);
		self::assertCount(1, $result['lineItems']);
		self::assertSame(700.0, $result['lineItems'][0]['taxableBase']);
		self::assertSame(133.0, $result['lineItems'][0]['vatAmount']);

	}//end testAggregateNetsCreditNotes()

	/**
	 * A correction return references the original period and is type:correction (REQ-OSS-010).
	 *
	 * @return void
	 */
	public function testBuildCorrection(): void {
		$correction = $this->generator->buildCorrection('adm-1', ['year' => 2026, 'quarter' => 'Q3'], 'reg-1', '2026-Q1');
		self::assertSame('correction', $correction['type']);
		self::assertSame('2026-Q1', $correction['correctsPeriod']);
		self::assertSame(2026, $correction['periodYear']);
		self::assertSame('Q3', $correction['periodQuarter']);
		self::assertSame('draft', $correction['status']);

	}//end testBuildCorrection()

	// phpcs:enable CustomSniffs.Functions.NamedParameters

	/**
	 * Pin the full aggregate over eligible, ineligible, credited, rate-derived
	 * and multi-rate documents.
	 *
	 * @return void
	 */
	public function testAggregateIsExactOverMixedDocuments(): void {
		$oss = static fn (string $country, ?string $category, $rate): array => array_filter(
			['ossEligible' => true, 'destinationCountry' => $country, 'appliedRateCategory' => $category, 'appliedVatRate' => $rate],
			static fn ($value): bool => $value !== null
		);
		$documents = [
			['ossContext' => $oss('DE', null, 19), 'netAmount' => 100, 'vatAmount' => 19],
			['ossContext' => $oss('DE', null, 7), 'netAmount' => '10.005'],
			['ossContext' => $oss('BE', 'reduced', '6'), 'grossAmount' => 50],
			['ossContext' => $oss('BE', 'reduced', 6), 'documentType' => 'credit-note', 'netAmount' => -20, 'vatAmount' => -1.2],
			['ossContext' => $oss('BE', 'reduced', 6), 'documentType' => 'credit-note', 'netAmount' => 5],
			['ossContext' => $oss('FR', null, 20), 'netAmount' => -30, 'vatAmount' => 0],
			['ossContext' => $oss('', null, 20), 'netAmount' => 999],
			['ossContext' => ['ossEligible' => 'yes', 'destinationCountry' => 'NL'], 'netAmount' => 999],
			['ossContext' => 'none', 'netAmount' => 999],
			['netAmount' => 999],
			['ossContext' => $oss('AT', 'super-reduced', null)],
		];

		self::assertSame(
			[
				'lineItems' => [
					['countryCode' => 'AT', 'rateCategory' => 'super-reduced', 'taxableBase' => 0.0, 'vatRate' => 0.0, 'vatAmount' => 0.0],
					['countryCode' => 'BE', 'rateCategory' => 'reduced', 'taxableBase' => 25.0, 'vatRate' => 6.0, 'vatAmount' => 1.5],
					['countryCode' => 'DE', 'rateCategory' => 'standard', 'taxableBase' => 110.01, 'vatRate' => 19.0, 'vatAmount' => 19.7],
					['countryCode' => 'FR', 'rateCategory' => 'standard', 'taxableBase' => -30.0, 'vatRate' => 20.0, 'vatAmount' => -6.0],
				],
				'totalTaxableBase' => 105.01,
				'totalVatAmount' => 15.2,
			],
			$this->generator->aggregate($documents)
		);
		self::assertSame(['lineItems' => [], 'totalTaxableBase' => 0.0, 'totalVatAmount' => 0.0], $this->generator->aggregate([]));

	}//end testAggregateIsExactOverMixedDocuments()

	/**
	 * generateDraft() reads the administration's invoices and aggregates only
	 * those reported in the requested OSS period into a regular draft.
	 *
	 * @return void
	 */
	public function testGenerateDraftAggregatesInvoicesOfThePeriod(): void {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn('shillinq');
		$objectService = $this->createMock(ObjectServiceInterface::class);
		$objectService->expects(self::once())->method('setRegister')->with('shillinq')->willReturnSelf();
		$objectService->expects(self::once())->method('setSchema')->with('ARInvoice')->willReturnSelf();
		$inPeriod = $this->doc('DE', 100.0, 19.0, 19.0);
		$inPeriod['ossContext']['ossReportingPeriod'] = '2026-Q2';
		$otherPeriod = $this->doc('FR', 50.0, 10.0, 20.0);
		$otherPeriod['ossContext']['ossReportingPeriod'] = '2026-Q1';
		$objectService->expects(self::once())->method('findAll')
			->with(['filters' => ['administrationId' => 'adm-1']])
			->willReturn([$inPeriod, $otherPeriod, ['netAmount' => 5.0]]);
		$generator = new OssReturnGenerator(appConfig: $appConfig, objectService: $objectService);

		$draft = $generator->generateDraft('adm-1', 2026, 'Q2', 'reg-1');

		self::assertSame(
			[
				'administrationId' => 'adm-1',
				'periodYear' => 2026,
				'periodQuarter' => 'Q2',
				'registrationId' => 'reg-1',
				'type' => 'regular',
				'status' => 'draft',
				'lineItems' => [
					['countryCode' => 'DE', 'rateCategory' => 'standard', 'taxableBase' => 100.0, 'vatRate' => 19.0, 'vatAmount' => 19.0],
				],
				'totalTaxableBase' => 100.0,
				'totalVatAmount' => 19.0,
			],
			$draft
		);

	}//end testGenerateDraftAggregatesInvoicesOfThePeriod()
}//end class
