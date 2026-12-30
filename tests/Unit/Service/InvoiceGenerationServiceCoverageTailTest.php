<?php

/**
 * Coverage-tail tests for InvoiceGenerationService: an old RateCard named
 * on the request prices the hours, and a header save that returns no
 * identifier is refused.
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

// phpcs:disable CustomSniffs.Functions.NamedParameters

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\Shillinq\Service\BillableRateService;
use OCA\Shillinq\Service\RegisterLocation;
use OCA\Shillinq\Tests\Support\BacksObjectService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCA\Shillinq\Tests\Unit\Service\Support\SeededVatTariffs;
use OCA\Shillinq\Request\InvoiceGenerationRequest;
use OCA\Shillinq\Service\BillingModelEngine;
use OCA\Shillinq\Service\InvoiceDeduplicationService;
use OCA\Shillinq\Service\InvoiceGenerationService;
use OCA\Shillinq\Service\RateCardResolver;
use OCA\Shillinq\Service\RetainerResolver;
use OCA\Shillinq\Service\Usage\BilledReadings;
use OCA\Shillinq\Service\UsageRatingCalculator;
use OCA\Shillinq\Service\VATCalculationService;
use OCA\Shillinq\Tests\Unit\Service\Support\InMemoryObjectServiceStub;
use OCA\Shillinq\Service\Billing\PassThroughBilling;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;
use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectSaveOptions as PublishedObjectSaveOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use RuntimeException;

/**
 * The generator over an in-memory register with real collaborators.
 */
#[CoversClass(\OCA\Shillinq\Service\InvoiceGenerationService::class)]
#[UsesClass(\OCA\Shillinq\Request\InvoiceGenerationRequest::class)]
#[UsesClass(\OCA\Shillinq\Service\BillableInvoiceRecords::class)]
#[UsesClass(\OCA\Shillinq\Service\BillableRateService::class)]
#[UsesClass(\OCA\Shillinq\Service\PaymentTerm::class)]
#[UsesClass(\OCA\Shillinq\Service\BillingModelEngine::class)]
#[UsesClass(\OCA\Shillinq\Service\EffectiveVersionPicker::class)]
#[UsesClass(\OCA\Shillinq\Service\RegisterRecordFinder::class)]
#[UsesClass(\OCA\Shillinq\Util\ObjectRows::class)]
#[UsesClass(\OCA\Shillinq\Service\StoredMoney::class)]
#[UsesClass(\OCA\Shillinq\Service\InvoiceDeduplicationService::class)]
#[UsesClass(\OCA\Shillinq\Service\RateCardResolver::class)]
#[UsesClass(\OCA\Shillinq\Service\RetainerResolver::class)]
#[UsesClass(\OCA\Shillinq\Service\Tax\VatTariffResolver::class)]
#[UsesClass(\OCA\Shillinq\Service\VATCalculationService::class)]
#[UsesClass(\OCA\Shillinq\Support\Cents::class)]
#[UsesClass(\OCA\Shillinq\Support\RegisterSlug::class)]
#[UsesClass(\OCA\Shillinq\Util\ObjectIdentifier::class)]
final class InvoiceGenerationServiceCoverageTailTest extends TestCase {
	use BacksObjectService;

	use SeededVatTariffs;

	/**
	 * The register rows: forty hours at a EUR 100 rate card rate.
	 *
	 * @return array<string,array<int,array<string,mixed>>>
	 */
	private static function rows(): array {
		return [
			'CustomerMaster' => [],
			'UrenRegistratie' => [
				['id' => 'te-1', 'administrationId' => 'adm-1', 'personId' => 'user-a', 'projectId' => 'p-1', 'hours' => 40, 'date' => '2026-03-10', 'resourceType' => 'consultant'],
			],
			'ProjectAssignment' => [
				['id' => 'pa-1', 'administrationId' => 'adm-1', 'personId' => 'user-a', 'projectId' => 'p-1', 'rateCardId' => 'rct-1', 'startDate' => '2026-01-01'],
			],
			'RateCardTemplate' => [['id' => 'rct-1', 'administrationId' => 'adm-1']],
			'RateCardVersion' => [['id' => 'rcv-1', 'templateId' => 'rct-1', 'status' => 'active', 'effectiveDate' => '2026-01-01', 'administrationId' => 'adm-1']],
			'RateSchedule' => [['id' => 'rs-1', 'versionId' => 'rcv-1', 'tier' => 'blended', 'rate' => 100, 'unit' => 'hourly', 'status' => 'active', 'effectiveDate' => '2026-01-01', 'administrationId' => 'adm-1']],
		];

	}//end rows()

	/**
	 * The generator over the given store.
	 *
	 * @param InMemoryObjectServiceStub $store The store.
	 *
	 * @return InvoiceGenerationService
	 */
	private function service(InMemoryObjectServiceStub $store): InvoiceGenerationService {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($store);
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(static fn (string $app, string $key, string $default = ''): string => $default);
		$logger = new NullLogger();

		return new InvoiceGenerationService(
			$appConfig,
			$logger,
			new RateCardResolver($this->objectServiceBackedBy($container), $appConfig, $logger),
			new RetainerResolver($this->objectServiceBackedBy($container), $appConfig, $logger),
			new BillingModelEngine(),
			new InvoiceDeduplicationService($container, $appConfig, $logger),
			$this->seededVat(),
			new UsageRatingCalculator(),
			objectService: $store,
			billedReadings: $this->createMock(BilledReadings::class),
			passThrough: $this->createMock(PassThroughBilling::class),
			billableRates: new BillableRateService($store, $this->createConfiguredMock(RegisterLocation::class, ['getRegisterSlug' => 'shillinq']), $this->createMock(ITimeFactory::class)),
		);

	}//end service()

	/**
	 * Forty hours of logged time, for the given customer.
	 *
	 * @param string      $customerId The customer.
	 * @param string|null $rateCardId An old RateCard to price by.
	 *
	 * @return InvoiceGenerationRequest
	 */
	private static function request(string $customerId, ?string $rateCardId = null): InvoiceGenerationRequest {
		return new InvoiceGenerationRequest(
			rateCardId: $rateCardId,
			administrationId: 'adm-1',
			billingModel: 't_and_m',
			customerId: $customerId,
			fromDate: '2026-03-01',
			toDate: '2026-03-31',
			timeEntryIds: ['te-1'],
		);

	}//end request()

	/**
	 * An old RateCard named on the request prices every hour, ahead of the
	 * assignment's rate card.
	 *
	 * @return void
	 */
	public function testANamedLegacyRateCardPricesTheHours(): void {
		$rows = self::rows();
		$rows['CustomerMaster'] = [['id' => 'cust-x', 'administrationId' => 'adm-1', 'legalName' => 'X']];
		$rows['RateCard'] = [['id' => 'legacy-card', 'scheduleId' => 'legacy-card', 'administrationId' => 'adm-1', 'defaultHourlyRate' => 15000, 'currency' => 'EUR', 'version' => 'v7']];
		$saved = [];
		$store = new InMemoryObjectServiceStub($rows, $saved);

		// Stored money: an integer rate is cents, so EUR 150.00 an hour.
		$invoice = $this->service($store)->draftInvoice(self::request('cust-x', 'legacy-card'));

		$this->assertSame(6000.0, $invoice['netAmount']);

	}//end testANamedLegacyRateCardPricesTheHours()

	/**
	 * A BillableInvoice save that answers no identifier is refused before
	 * any line is written.
	 *
	 * @return void
	 */
	public function testAHeaderSaveWithoutAnIdentifierIsRefused(): void {
		$saved = [];
		$store = new class(self::rows(), $saved) extends InMemoryObjectServiceStub {
			/**
			 * The schema last selected.
			 *
			 * @var string
			 */
			public string $current = '';

			/**
			 * The schemas saved to.
			 *
			 * @var list<string>
			 */
			public array $savedSchemas = [];

			/**
			 * Remember the selected schema.
			 *
			 * @param string|int $schema The schema.
			 *
			 * @return static
			 */
			public function setSchema(string|int $schema): static {
				$this->current = (string)$schema;
				return parent::setSchema($schema);

			}//end setSchema()

			/**
			 * A BillableInvoice save answers an entity without an id.
			 *
			 * @param array                                        $object        The object.
			 * @param ObjectSaveOptions|PublishedObjectSaveOptions $options       The options.
			 * @param bool                                         $_rbac         Unused.
			 * @param bool                                         $_multitenancy Unused.
			 *
			 * @return ObjectEntityInterface
			 */
			public function saveObject(
				array $object,
				ObjectSaveOptions|PublishedObjectSaveOptions $options = new ObjectSaveOptions(),
				bool $_rbac = true,
				bool $_multitenancy = true
			): ObjectEntityInterface {
				$this->savedSchemas[] = $this->current;
				if ($this->current === 'BillableInvoice') {
					return new \OCA\Shillinq\Tests\Unit\Service\Support\ObjectEntityStub(payload: ['@self' => []], register: 'shillinq', schema: 'BillableInvoice');
				}

				return parent::saveObject($object, $options, $_rbac, $_multitenancy);

			}//end saveObject()
		};

		try {
			$this->service($store)->draftInvoice(self::request('cust-x'));
			$this->fail('A header save without an identifier must be refused.');
		} catch (RuntimeException $e) {
			$this->assertSame('BillableInvoice save did not return an identifier.', $e->getMessage());
		}

		$this->assertSame('BillableInvoice', end($store->savedSchemas));
		$this->assertNotContains('BillableInvoiceLine', $store->savedSchemas);

	}//end testAHeaderSaveWithoutAnIdentifierIsRefused()
}//end class
