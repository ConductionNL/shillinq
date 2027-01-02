<?php

/**
 * Fail-soft private helpers of InvoiceGenerationService.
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
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Shillinq\Service\Billing\PassThroughBilling;
use OCA\Shillinq\Service\BillableRateService;
use OCA\Shillinq\Service\BillingModelEngine;
use OCA\Shillinq\Service\InvoiceDeduplicationService;
use OCA\Shillinq\Service\InvoiceGenerationService;
use OCA\Shillinq\Service\RateCardResolver;
use OCA\Shillinq\Service\RetainerResolver;
use OCA\Shillinq\Service\Usage\BilledReadings;
use OCA\Shillinq\Service\UsageRatingCalculator;
use OCA\Shillinq\Service\VATCalculationService;
use OCA\Shillinq\Service\RegisterLocation;
use OCA\Shillinq\Tests\Support\BacksObjectService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use Psr\Container\ContainerInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use RuntimeException;

/**
 * Pins the store-failure fallbacks of the find/findScoped/number helpers and
 * the trivial early returns of loadMeterReadings() and toCents().
 */
#[CoversClass(\OCA\Shillinq\Service\InvoiceGenerationService::class)]
#[UsesClass(\OCA\Shillinq\Support\RegisterSlug::class)]
#[UsesClass(\OCA\Shillinq\Service\BillableRateService::class)]
#[UsesClass(\OCA\Shillinq\Service\RateCardResolver::class)]
#[UsesClass(\OCA\Shillinq\Service\RetainerResolver::class)]
#[UsesClass(\OCA\Shillinq\Util\ObjectIdentifier::class)]
#[UsesClass(\OCA\Shillinq\Support\Cents::class)]
// phpcs:disable CustomSniffs.Functions.NamedParameters
final class InvoiceGenerationServiceHelpersTest extends TestCase {
	use BacksObjectService;


	/**
	 * Build the service over a store whose every call throws.
	 *
	 * @return InvoiceGenerationService
	 */
	private function service(): InvoiceGenerationService {
		$store = $this->createMock(ObjectServiceInterface::class);
		$store->method('setRegister')->willThrowException(new RuntimeException('store down'));
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(static fn (string $app, string $key, string $default = ''): string => $default);

		$logger    = $this->createMock(LoggerInterface::class);
		$container = $this->createMock(ContainerInterface::class);

		return new InvoiceGenerationService(
			$appConfig,
			$logger,
			new RateCardResolver($this->objectServiceBackedBy($container), $appConfig, $logger),
			new RetainerResolver($this->objectServiceBackedBy($container), $appConfig, $logger),
			new BillingModelEngine(),
			$this->createMock(InvoiceDeduplicationService::class),
			$this->createMock(VATCalculationService::class),
			new UsageRatingCalculator(),
			objectService: $store,
			billedReadings: $this->createMock(BilledReadings::class),
			passThrough: $this->createMock(PassThroughBilling::class),
			billableRates: new BillableRateService(
				objectService: $store,
				registerLocation: $this->createConfiguredMock(RegisterLocation::class, ['getRegisterSlug' => 'shillinq']),
				timeFactory: $this->createMock(ITimeFactory::class),
			),
		);
	}//end service()

	/**
	 * Invoke a private method by name.
	 *
	 * @param string              $name Method.
	 * @param array<string,mixed> $args Named arguments.
	 *
	 * @return mixed
	 */
	private function call(string $name, array $args): mixed {
		$method = new ReflectionMethod(InvoiceGenerationService::class, $name);
		return $method->invokeArgs($this->service(), $args);
	}//end call()

	/**
	 * A throwing store reads as "not found" for find(), findScoped() and fetchInvoice().
	 *
	 * @return void
	 */
	public function testLookupsReadAsAbsentWhenTheStoreThrows(): void {
		self::assertNull($this->call('find', ['schema' => 'Administration', 'id' => 'adm-1']));
		self::assertNull($this->call('findScoped', ['schema' => 'CustomerMaster', 'id' => 'c-1', 'administrationId' => 'adm-1']));
		self::assertSame([], $this->call('fetchInvoice', ['invoiceId' => 'inv-1']));
	}//end testLookupsReadAsAbsentWhenTheStoreThrows()

	/**
	 * Without a sequence service a failing count numbers the invoice as the first of its year.
	 *
	 * @return void
	 */
	public function testInvoiceNumberFallsBackToOneWhenTheCountFails(): void {
		self::assertSame('BIL-2026-0001', $this->call('generateInvoiceNumber', ['administrationId' => 'adm-1', 'invoiceDate' => '2026-03-04']));
	}//end testInvoiceNumberFallsBackToOneWhenTheCountFails()

	/**
	 * No meter reading ids rate to no lines.
	 *
	 * @return void
	 */
	public function testNoMeterReadingIdsYieldNoLines(): void {
		self::assertSame([], $this->call('loadMeterReadings', ['ids' => [], 'defaultRatePlanId' => 'plan-1', 'administrationId' => 'adm-1']));
	}//end testNoMeterReadingIdsYieldNoLines()

	/**
	 * Integers are already cents; anything else is euros rounded to cents.
	 *
	 * @return void
	 */
	public function testToCentsKeepsIntegersAndConvertsDecimals(): void {
		self::assertSame(1234, $this->call('toCents', ['value' => 1234]));
		self::assertSame(1235, $this->call('toCents', ['value' => '12.345']));
	}//end testToCentsKeepsIntegersAndConvertsDecimals()
}//end class
