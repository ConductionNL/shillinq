<?php

/**
 * Unit tests for TaxCalculationService's missing-FiscalPeriod fallbacks.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\Shillinq\Service\TaxCalculationHelper;
use OCA\Shillinq\Service\TaxCalculationService;
use OCA\Shillinq\Tests\Unit\Service\Support\InMemoryObjectServiceStub;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * What the deferred-tax steps do when the period has no FiscalPeriod, or one
 * without usable enacted rates.
 *
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
#[CoversClass(\OCA\Shillinq\Service\TaxCalculationService::class)]
#[UsesClass(\OCA\Shillinq\Service\DeferredTaxRun::class)]
#[UsesClass(\OCA\Shillinq\Service\TaxCalculationHelper::class)]
#[UsesClass(\OCA\Shillinq\Support\RegisterSlug::class)]
#[UsesClass(\OCA\Shillinq\Util\ObjectRows::class)]
#[UsesClass(\OCA\Shillinq\Support\Cents::class)]
final class TaxCalculationServiceTest extends TestCase {

	/**
	 * Build the service over an in-memory store.
	 *
	 * @param array<string,array<int,array<string,mixed>>> $data  Schema => rows.
	 * @param array<int,array<string,mixed>>               $saved Captured saves (by reference).
	 *
	 * @return TaxCalculationService
	 */
	private function service(array $data, array &$saved): TaxCalculationService {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn('shillinq');

		return new TaxCalculationService($appConfig, new TaxCalculationHelper(), new NullLogger(), new InMemoryObjectServiceStub(data: $data, saveSink: $saved));

	}//end service()

	/**
	 * Without a FiscalPeriod the temporary difference is valued at the 25.80%
	 * default rate.
	 *
	 * @return void
	 */
	public function testTemporaryDifferenceFallsBackToTheDefaultRate(): void {
		$saved = [];
		$service = $this->service(
			[
				'Account' => [
					['id' => 'a-1', 'administrationId' => 'adm-1', 'accountNumber' => '0200', 'taxBasisDifferenceCategory' => 'fixed-assets', 'commercialCarryingAmount' => 1000, 'taxCarryingAmount' => 600],
				],
			],
			$saved
		);

		$service->detectTemporaryDifferences('P2026', 'adm-1');

		self::assertCount(1, $saved);
		self::assertSame('TemporaryDifference', $saved[0]['schema']);
		self::assertSame(2580, $saved[0]['object']['taxRate']);
		self::assertSame(40000, $saved[0]['object']['temporaryDifference']);
		self::assertSame(10320, $saved[0]['object']['deferredTaxBalance']);

	}//end testTemporaryDifferenceFallsBackToTheDefaultRate()

	/**
	 * A FiscalPeriod whose enacted rates are not a map also falls back to the
	 * default rate, and changes no rates.
	 *
	 * @return void
	 */
	public function testMalformedEnactedRatesAreIgnored(): void {
		$saved = [];
		$service = $this->service(
			[
				'Account' => [
					['id' => 'a-1', 'administrationId' => 'adm-1', 'accountNumber' => '0200', 'taxBasisDifferenceCategory' => 'fixed-assets', 'commercialCarryingAmount' => 1000, 'taxCarryingAmount' => 600],
				],
				'FiscalPeriod' => [
					['id' => 'fp-1', 'periodId' => 'P2026', 'administrationId' => 'adm-1', 'enactedTaxRates' => 'NL=2500'],
				],
				'TemporaryDifference' => [
					['id' => 'td-a', 'slug' => 'td-old-a', 'periodId' => 'P2026', 'administrationId' => 'adm-1', 'jurisdiction' => 'NL', 'temporaryDifference' => 100000, 'taxRate' => 2000, 'deferredTaxBalance' => 20000],
				],
			],
			$saved
		);

		$service->applyRateChanges('P2026', 'adm-1');
		self::assertSame([], $saved);

		$service->detectTemporaryDifferences('P2026', 'adm-1');
		self::assertSame(2580, $saved[0]['object']['taxRate']);

	}//end testMalformedEnactedRatesAreIgnored()

	/**
	 * Without a FiscalPeriod no rate change is applied.
	 *
	 * @return void
	 */
	public function testRateChangesNeedAFiscalPeriod(): void {
		$saved = [];
		$service = $this->service(
			[
				'TemporaryDifference' => [
					['id' => 'td-a', 'slug' => 'td-old-a', 'periodId' => 'P2026', 'administrationId' => 'adm-1', 'jurisdiction' => 'NL', 'temporaryDifference' => 100000, 'taxRate' => 2000, 'deferredTaxBalance' => 20000],
				],
			],
			$saved
		);

		$service->applyRateChanges('P2026', 'adm-1');

		self::assertSame([], $saved);

	}//end testRateChangesNeedAFiscalPeriod()

	/**
	 * Without a FiscalPeriod there is no taxable profit, so no loss is used;
	 * with one, the same loss is.
	 *
	 * @return void
	 */
	public function testLossesAreOnlyUsedAgainstAKnownProfit(): void {
		$loss = ['id' => 'l-1', 'administrationId' => 'adm-1', 'jurisdiction' => 'NL', 'remainingAmount' => 30000, 'originatingYear' => 2021];

		$saved = [];
		$this->service(['TaxLossCarryForward' => [$loss]], $saved)->compensateLosses('P2026', 'adm-1');
		self::assertSame([], $saved);

		$saved = [];
		$this->service(
			[
				'TaxLossCarryForward' => [$loss],
				'FiscalPeriod' => [
					['id' => 'fp-1', 'periodId' => 'P2026', 'administrationId' => 'adm-1', 'taxableProfitByJurisdiction' => ['NL' => 100]],
				],
			],
			$saved
		)->compensateLosses('P2026', 'adm-1');
		self::assertCount(1, $saved);
		self::assertSame(10000, $saved[0]['object']['utilisedAmount']);
		self::assertSame(20000, $saved[0]['object']['remainingAmount']);

	}//end testLossesAreOnlyUsedAgainstAKnownProfit()
}//end class
