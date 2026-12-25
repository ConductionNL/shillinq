<?php

/**
 * Scenario tests for the OSS routing, payment and netting scenarios of bookkeeping-btw-oss-eu.
 *
 * Each test drives the shipped OssInvoiceRouter, OssPaymentReconciliation or
 * OssReturnGenerator with the GIVEN of one spec scenario and asserts its THEN.
 * These scenarios have no screen of their own, so this suite is their proof
 * instead of a Playwright test.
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
 * @spec openspec/specs/bookkeeping-btw-oss-eu/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Scenario;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Shillinq\Service\OssInvoiceRouter;
use OCA\Shillinq\Service\OssPaymentReconciliation;
use OCA\Shillinq\Service\OssRateResolver;
use OCA\Shillinq\Service\OssReturnGenerator;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;

/**
 * One test per routing, payment and netting scenario of bookkeeping-btw-oss-eu.
 */
final class BookkeepingBtwOssEuRoutingScenariosTest extends TestCase {

	/**
	 * Build the router over a resolver whose destination check is pure.
	 *
	 * @return OssInvoiceRouter
	 */
	private function router(): OssInvoiceRouter {
		$resolver = new OssRateResolver(
			appConfig: $this->createMock(IAppConfig::class),
			objectService: $this->createMock(ObjectServiceInterface::class),
		);
		return new OssInvoiceRouter($resolver);
	}//end router()

	/**
	 * Scenario: Validated B2B routes to ICP not OSS.
	 *
	 * @return void
	 */
	public function testValidatedB2bRoutesToIcpNotOss(): void {
		$decision = $this->router()->route('b2b', 'BE', 'valid');

		self::assertSame('icp', $decision['route']);
		self::assertSame('oss.route.reverse_charge', $decision['reason']);
		self::assertNull($decision['warning']);
	}//end testValidatedB2bRoutesToIcpNotOss()

	/**
	 * Scenario: Validated B2B is routed to reverse-charge (REQ-OSS-015).
	 *
	 * @return void
	 */
	public function testValidatedB2bRoutedToReverseCharge(): void {
		$decision = $this->router()->route('B2B', 'DE', ' Valid ');

		self::assertSame('icp', $decision['route']);
		self::assertSame('oss.route.reverse_charge', $decision['reason']);
	}//end testValidatedB2bRoutedToReverseCharge()

	/**
	 * Scenario: Missing VAT-ID forces B2C reclassification.
	 *
	 * @return void
	 */
	public function testMissingVatIdForcesB2cReclassification(): void {
		$decision = $this->router()->route('b2b', 'BE', '');

		self::assertSame('oss', $decision['route']);
		self::assertSame('oss.route.b2b_reclassified', $decision['reason']);
		self::assertSame('oss.vatid.missing_reclassified_b2c', $decision['warning']);
	}//end testMissingVatIdForcesB2cReclassification()

	/**
	 * Scenario: Invalid B2B VAT-ID falls back to OSS.
	 *
	 * @return void
	 */
	public function testInvalidB2bVatIdFallsBackToOss(): void {
		$decision = $this->router()->route('b2b', 'ES', 'invalid');

		self::assertSame('oss', $decision['route']);
		self::assertSame('oss.vatid.missing_reclassified_b2c', $decision['warning']);
	}//end testInvalidB2bVatIdFallsBackToOss()

	/**
	 * Scenario: B2C to another EU country is routed to OSS.
	 *
	 * @return void
	 */
	public function testB2cRoutedToOss(): void {
		$decision = $this->router()->route('b2c', 'FR');

		self::assertSame('oss', $decision['route']);
		self::assertSame('oss.route.b2c', $decision['reason']);
		self::assertNull($decision['warning']);
	}//end testB2cRoutedToOss()

	/**
	 * Scenario: Matched payment moves return to paid.
	 *
	 * @return void
	 */
	public function testMatchedPaymentMovesReturnToPaid(): void {
		$service = new OssPaymentReconciliation();
		$return = ['totalVatAmount' => 4732.18];
		$bank = ['amount' => 4732.18, 'ibanTo' => 'NL86 INGB 0002 4455 88'];

		self::assertTrue($service->matches($return, $bank, 'NL86INGB0002445588'));
		self::assertTrue($service->canMarkPaid(['bankTransactionId' => 'bt-1', 'amount' => 4732.18], $return));
		self::assertFalse($service->canMarkPaid(['amount' => 4732.18], $return));
	}//end testMatchedPaymentMovesReturnToPaid()

	/**
	 * Scenario: Per-country distribution confirmation stored.
	 *
	 * @return void
	 */
	public function testPerCountryDistributionConfirmationStored(): void {
		$service = new OssPaymentReconciliation();
		$return = [
			'lineItems' => [
				['countryCode' => 'DE', 'vatAmount' => 1802.0],
				['countryCode' => 'FR', 'vatAmount' => 1440.0],
				['countryCode' => 'IT', 'vatAmount' => 1500.0],
			],
		];

		$result = $service->reconcileDistribution($return, ['DE' => 1802.0, 'FR' => 1440.0, 'IT' => 1490.18]);

		self::assertSame('discrepancy', $result['status']);
		self::assertSame(['IT'], array_keys($result['differences']));
		self::assertEqualsWithDelta(-9.82, $result['differences']['IT'], 0.001);
	}//end testPerCountryDistributionConfirmationStored()

	/**
	 * Scenario: Credit note nets against original in same period.
	 *
	 * @return void
	 */
	public function testCreditNoteNetsAgainstOriginalInSamePeriod(): void {
		$context = [
			'ossEligible' => true,
			'destinationCountry' => 'DE',
			'appliedRateCategory' => 'standard',
			'appliedVatRate' => 19.0,
		];
		$generator = new OssReturnGenerator(
			appConfig: $this->createMock(IAppConfig::class),
			objectService: $this->createMock(ObjectServiceInterface::class),
		);

		$result = $generator->aggregate(
			[
				['netAmount' => 1000.0, 'vatAmount' => 190.0, 'ossContext' => $context],
				['netAmount' => 200.0, 'vatAmount' => 38.0, 'documentType' => 'credit-note', 'ossContext' => $context],
			]
		);

		self::assertCount(1, $result['lineItems']);
		self::assertSame(800.0, $result['lineItems'][0]['taxableBase']);
		self::assertSame(152.0, $result['lineItems'][0]['vatAmount']);
		self::assertSame(152.0, $result['totalVatAmount']);
	}//end testCreditNoteNetsAgainstOriginalInSamePeriod()
}//end class
