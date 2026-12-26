<?php

/**
 * Tests for BillablePeriodInvoiceService: a sibling app's month becomes a draft invoice.
 *
 * @category Tests
 * @package  OCA\Shillinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-26-billable-period-becomes-an-invoice/specs/usage-metered-billing/spec.md (REQ-UMB-005)
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\Shillinq\Event\BillablePeriodClosedEvent;
use OCA\Shillinq\Request\InvoiceGenerationRequest;
use OCA\Shillinq\Service\InvoiceGenerationService;
use OCA\Shillinq\Service\BillablePeriodInvoiceService;
use OCA\Shillinq\Service\RegisterLocation;
use OCA\Shillinq\Tests\Unit\Service\Support\InMemoryObjectServiceStub;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * REQ-UMB-005 scenarios on the real event and an in-memory register.
 */
final class BillablePeriodInvoiceServiceTest extends TestCase {

	/**
	 * Requests the fake draftInvoice() received.
	 *
	 * @var array<int, InvoiceGenerationRequest>
	 */
	private array $drafted = [];

	/**
	 * The invoice generator double.
	 *
	 * @var InvoiceGenerationService&MockObject
	 */
	private InvoiceGenerationService&MockObject $invoices;

	/**
	 * Build the generator double.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->drafted  = [];
		$this->invoices = $this->createMock(InvoiceGenerationService::class);
		$this->invoices->method('draftInvoice')->willReturnCallback(
			function (InvoiceGenerationRequest $request): array {
				$this->drafted[] = $request;
				return ['id' => 'inv-' . count($this->drafted), 'invoiceNumber' => 'BIL-2026-000' . count($this->drafted)];
			}
		);
	}//end setUp()

	/**
	 * The service over a register seeded with the given rows.
	 *
	 * @param InMemoryObjectServiceStub $store The register.
	 *
	 * @return BillablePeriodInvoiceService
	 */
	private function service(InMemoryObjectServiceStub $store): BillablePeriodInvoiceService {
		$settings = $this->createMock(RegisterLocation::class);
		$settings->method('getRegisterSlug')->willReturn('shillinq');

		return new BillablePeriodInvoiceService(
			objectService: $store,
			invoices: $this->invoices,
			registerLocation: $settings,
			logger: $this->createMock(LoggerInterface::class),
		);
	}//end service()

	/**
	 * A register with one customer carrying tenant t-42.
	 *
	 * @return InMemoryObjectServiceStub
	 */
	private function storeWithCustomer(): InMemoryObjectServiceStub {
		return new InMemoryObjectServiceStub(
			data: [
				'CustomerMaster' => [
					['id' => 'cm-1', 'customerId' => 'cust-9001', 'administrationId' => 'adm-1', 'externalReference' => 't-42'],
					['id' => 'cm-2', 'customerId' => 'cust-9002', 'administrationId' => 'adm-1', 'externalReference' => 't-other'],
				],
			]
		);
	}//end storeWithCustomer()

	/**
	 * A month of two priced lines for t-42.
	 *
	 * @param array<int, array<string, mixed>>|null $lines Lines to use instead.
	 *
	 * @return BillablePeriodClosedEvent
	 */
	private function event(?array $lines=null, string $reference='t-42'): BillablePeriodClosedEvent {
		return new BillablePeriodClosedEvent(
			sourceApp: 'dossiq',
			externalReference: $reference,
			period: '2026-09',
			lines: $lines ?? [
				['description' => 'case.created', 'quantity' => 12, 'unitPrice' => 0.5],
				['description' => 'storage.gb', 'quantity' => 3, 'unitPrice' => 2.25],
			],
		);
	}//end event()

	/**
	 * A tenant month becomes one usage invoice for the customer carrying the reference.
	 *
	 * @return void
	 */
	public function testATenantMonthBecomesADraftInvoice(): void {
		$store = $this->storeWithCustomer();
		$event = $this->event();

		$this->service(store: $store)->invoicePeriod(event: $event);

		$this->assertTrue($event->isHandled(), (string)$event->getError());
		$this->assertSame('inv-1', $event->getResult()['invoiceId']);
		$this->assertFalse($event->getResult()['duplicated']);
		$this->assertCount(1, $this->drafted);
		$request = $this->drafted[0];
		$this->assertSame('usage', $request->billingModel);
		$this->assertSame('cust-9001', $request->customerId);
		$this->assertSame('adm-1', $request->administrationId);
		$this->assertSame('2026-09-01', $request->fromDate);
		$this->assertSame('2026-09-30', $request->toDate);
		$this->assertCount(2, $request->meterReadingIds);

		$readings = $store->setSchema('MeterReading')->findAllRows();
		$this->assertCount(2, $readings);
		$this->assertSame('rated', $readings[0]['status']);
		$this->assertSame('cust-9001', $readings[0]['customerId']);

		$plans = $store->setSchema('UsageRatePlan')->findAllRows();
		$this->assertSame([50, 225], array_column($plans, 'unitPriceCents'));
		$this->assertSame(['flat', 'flat'], array_column($plans, 'ratingMethod'));

		$batches = $store->setSchema('TimeIntakeBatch')->findAllRows();
		$this->assertSame('dossiq:t-42:2026-09', $batches[0]['batchId']);
		$this->assertSame('inv-1', $batches[0]['invoiceId']);
	}//end testATenantMonthBecomesADraftInvoice()

	/**
	 * The same month twice answers with the same invoice and drafts nothing new.
	 *
	 * @return void
	 */
	public function testTheSameMonthTwiceAnswersWithTheSameInvoice(): void {
		$store = $this->storeWithCustomer();
		$store->setSchema('BillableInvoice')->saveObject(['id' => 'inv-1', 'invoiceNumber' => 'BIL-2026-0001']);
		$service = $this->service(store: $store);
		$service->invoicePeriod(event: $this->event());

		$again = $this->event();
		$service->invoicePeriod(event: $again);

		$this->assertTrue($again->isHandled(), (string)$again->getError());
		$this->assertTrue($again->getResult()['duplicated']);
		$this->assertSame('inv-1', $again->getResult()['invoiceId']);
		$this->assertSame('BIL-2026-0001', $again->getResult()['invoiceNumber']);
		$this->assertCount(1, $this->drafted);
		$this->assertCount(2, $store->setSchema('MeterReading')->findAllRows());
	}//end testTheSameMonthTwiceAnswersWithTheSameInvoice()

	/**
	 * The same month with other lines is refused rather than billed twice.
	 *
	 * @return void
	 */
	public function testTheSameMonthWithOtherLinesIsRefused(): void {
		$store   = $this->storeWithCustomer();
		$service = $this->service(store: $store);
		$service->invoicePeriod(event: $this->event());

		$changed = $this->event(lines: [['description' => 'case.created', 'quantity' => 13, 'unitPrice' => 0.5]]);
		$service->invoicePeriod(event: $changed);

		$this->assertFalse($changed->isHandled());
		$this->assertStringContainsString('different lines', (string)$changed->getError());
		$this->assertCount(1, $this->drafted);
	}//end testTheSameMonthWithOtherLinesIsRefused()

	/**
	 * No customer carries the tenant: refused naming the reference, nothing written.
	 *
	 * @return void
	 */
	public function testNoCustomerCarriesTheTenant(): void {
		$store = $this->storeWithCustomer();
		$event = $this->event(reference: 't-77');

		$this->service(store: $store)->invoicePeriod(event: $event);

		$this->assertFalse($event->isHandled());
		$this->assertStringContainsString('"t-77"', (string)$event->getError());
		$this->assertSame([], $this->drafted);
		$this->assertSame([], $store->setSchema('MeterReading')->findAllRows());
		$this->assertSame([], $store->setSchema('TimeIntakeBatch')->findAllRows());
	}//end testNoCustomerCarriesTheTenant()

	/**
	 * Two customers carrying one reference: no single customer, refused.
	 *
	 * @return void
	 */
	public function testTwoCustomersCarryingTheReferenceAreRefused(): void {
		$store = new InMemoryObjectServiceStub(
			data: [
				'CustomerMaster' => [
					['id' => 'cm-1', 'customerId' => 'c1', 'administrationId' => 'adm-1', 'externalReference' => 't-42'],
					['id' => 'cm-2', 'customerId' => 'c2', 'administrationId' => 'adm-2', 'externalReference' => 't-42'],
				],
			]
		);
		$event = $this->event();

		$this->service(store: $store)->invoicePeriod(event: $event);

		$this->assertFalse($event->isHandled());
		$this->assertStringContainsString('2 shillinq customers', (string)$event->getError());
		$this->assertSame([], $this->drafted);
	}//end testTwoCustomersCarryingTheReferenceAreRefused()

	/**
	 * A line without a readable price refuses the whole month before anything is written.
	 *
	 * @return void
	 */
	public function testAnUnpricedLineRefusesTheWholeMonth(): void {
		$store = $this->storeWithCustomer();
		$event = $this->event(lines: [['description' => 'case.created', 'quantity' => 2, 'unitPrice' => 0.5], ['description' => 'x', 'quantity' => 1]]);

		$this->service(store: $store)->invoicePeriod(event: $event);

		$this->assertFalse($event->isHandled());
		$this->assertSame('Line 2 has no readable quantity or unit price.', $event->getError());
		$this->assertSame([], $store->setSchema('UsageRatePlan')->findAllRows());
	}//end testAnUnpricedLineRefusesTheWholeMonth()

	/**
	 * A refund arrives as a line with a negative unit price and lands as a
	 * credit line on the same month's invoice, on its own flat plan.
	 *
	 * @return void
	 */
	public function testARefundLineIsACreditLineOnTheMonth(): void {
		$store = $this->storeWithCustomer();
		$event = $this->event(
			lines: [
				['description' => 'case.created', 'quantity' => 12, 'unitPrice' => 0.5],
				['description' => 'case_refund', 'quantity' => 1, 'unitPrice' => -1.20],
			]
		);

		$this->service(store: $store)->invoicePeriod(event: $event);

		$this->assertTrue($event->isHandled(), (string)$event->getError());
		$this->assertCount(2, $this->drafted[0]->meterReadingIds);
		$plans = $store->setSchema('UsageRatePlan')->findAllRows();
		$this->assertSame([50, -120], array_column($plans, 'unitPriceCents'));
		$readings = $store->setSchema('MeterReading')->findAllRows();
		$this->assertSame([6.0, -1.2], array_column($readings, 'ratedAmount'));
	}//end testARefundLineIsACreditLineOnTheMonth()

	/**
	 * A refund sent as a negative quantity at a positive price is stored the
	 * same way: a positive quantity on a negative plan; a zero quantity is refused.
	 *
	 * @return void
	 */
	public function testANegativeQuantityIsACreditLineToo(): void {
		$store = $this->storeWithCustomer();
		$event = $this->event(
			lines: [
				['description' => 'case.created', 'quantity' => 12, 'unitPrice' => 0.5],
				['description' => 'case_refund', 'quantity' => -1, 'unitPrice' => 1.20],
			]
		);
		$zero  = $this->event(lines: [['description' => 'case.created', 'quantity' => 0, 'unitPrice' => 0.5]]);

		$this->service(store: $store)->invoicePeriod(event: $event);
		$this->service(store: $this->storeWithCustomer())->invoicePeriod(event: $zero);

		$this->assertTrue($event->isHandled(), (string)$event->getError());
		$this->assertSame([50, -120], array_column($store->setSchema('UsageRatePlan')->findAllRows(), 'unitPriceCents'));
		$readings = $store->setSchema('MeterReading')->findAllRows();
		$this->assertSame([12.0, 1.0], array_column($readings, 'quantity'));
		$this->assertSame([6.0, -1.2], array_column($readings, 'ratedAmount'));
		$this->assertSame('Line 1 has no readable quantity or unit price.', $zero->getError());
	}//end testANegativeQuantityIsACreditLineToo()

	/**
	 * A month whose lines add up below zero is refused before anything is written.
	 *
	 * @return void
	 */
	public function testAMonthBelowZeroIsRefused(): void {
		$store = $this->storeWithCustomer();
		$event = $this->event(
			lines: [
				['description' => 'case.created', 'quantity' => 1, 'unitPrice' => 0.5],
				['description' => 'case_refund', 'quantity' => 1, 'unitPrice' => -1.20],
			]
		);

		$this->service(store: $store)->invoicePeriod(event: $event);

		$this->assertFalse($event->isHandled());
		$this->assertSame('The lines add up to -0.70 EUR, below zero; shillinq drafts no negative invoice for a month.', $event->getError());
		$this->assertSame([], $store->setSchema('UsageRatePlan')->findAllRows());
		$this->assertSame([], $this->drafted);
	}//end testAMonthBelowZeroIsRefused()

	/**
	 * A period that is not a month, and a request without lines, are refused.
	 *
	 * @return void
	 */
	public function testAMalformedRequestIsRefused(): void {
		$service = $this->service(store: $this->storeWithCustomer());
		$noMonth = new BillablePeriodClosedEvent(sourceApp: 'dossiq', externalReference: 't-42', period: '2026-13', lines: [['quantity' => 1, 'unitPrice' => 1]]);
		$noLines = new BillablePeriodClosedEvent(sourceApp: 'dossiq', externalReference: 't-42', period: '2026-09', lines: []);
		$foreign = $this->event(lines: [['description' => 'a', 'quantity' => 1, 'unitPrice' => 1, 'currency' => 'USD']]);

		$service->invoicePeriod(event: $noMonth);
		$service->invoicePeriod(event: $noLines);
		$service->invoicePeriod(event: $foreign);

		$this->assertStringContainsString('not a month', (string)$noMonth->getError());
		$this->assertSame('The invoice request carries no lines.', $noLines->getError());
		$this->assertStringContainsString('EUR only', (string)$foreign->getError());
	}//end testAMalformedRequestIsRefused()

	/**
	 * An existing flat plan at the same price is reused, not duplicated.
	 *
	 * @return void
	 */
	public function testAnExistingPlanAtThatPriceIsReused(): void {
		$store = $this->storeWithCustomer();
		$store->setSchema('UsageRatePlan')->saveObject(
			['id' => 'plan-x', 'administrationId' => 'adm-1', 'resourceType' => 'case.created', 'ratingMethod' => 'flat', 'unitPriceCents' => 50]
		);

		$this->service(store: $store)->invoicePeriod(event: $this->event());

		$this->assertCount(2, $store->setSchema('UsageRatePlan')->findAllRows());
		$this->assertSame('plan-x', $store->setSchema('MeterReading')->findAllRows()[0]['ratePlanId']);
	}//end testAnExistingPlanAtThatPriceIsReused()

	/**
	 * A failing draft is refused on the event, not thrown at the asking app.
	 *
	 * @return void
	 */
	public function testAFailingDraftIsRefusedNotThrown(): void {
		$invoices = $this->createMock(InvoiceGenerationService::class);
		$invoices->method('draftInvoice')->willThrowException(new RuntimeException('VAT table missing'));
		$this->invoices = $invoices;
		$event = $this->event();

		$this->service(store: $this->storeWithCustomer())->invoicePeriod(event: $event);

		$this->assertFalse($event->isHandled());
		$this->assertStringContainsString('VAT table missing', (string)$event->getError());
	}//end testAFailingDraftIsRefusedNotThrown()

	/**
	 * Every stored row and the draft request, field for field (the ledger's
	 * receivedAt is the wall clock and is checked for shape only).
	 *
	 * @return void
	 */
	public function testTheStoredRowsAndTheRequestAreExact(): void {
		$store = $this->storeWithCustomer();
		$store->setSchema('UsageRatePlan')->saveObject(['id' => 'plan-old', 'administrationId' => 'adm-1', 'resourceType' => 'usage', 'ratingMethod' => 'flat', 'unitPriceCents' => 100]);
		$event = $this->event(
			lines: [
				['description' => '  ', 'quantity' => '2', 'unitPrice' => '1.00', 'currency' => 'eur'],
				['description' => 'api.call', 'quantity' => 1.5, 'unitPrice' => 0.333],
			]
		);

		$this->service(store: $store)->invoicePeriod(event: $event);

		$this->assertTrue($event->isHandled(), (string)$event->getError());
		$strip = static fn (array $row): array => array_diff_key($row, ['id' => 0, 'uuid' => 0, '@self' => 0]);
		$this->assertSame(
			[
				[
					'administrationId' => 'adm-1', 'meterId' => 'dossiq:t-42', 'customerId' => 'cust-9001', 'resourceType' => 'usage',
					'quantity' => 2.0, 'unit' => 'unit', 'ratePlanId' => 'plan-old', 'ratedAmount' => 2.0, 'periodStart' => '2026-09-01',
					'periodEnd' => '2026-09-30', 'description' => 'usage', 'status' => 'rated',
				],
				[
					'administrationId' => 'adm-1', 'meterId' => 'dossiq:t-42', 'customerId' => 'cust-9001', 'resourceType' => 'api.call',
					'quantity' => 1.5, 'unit' => 'unit', 'ratePlanId' => $store->setSchema('UsageRatePlan')->findAllRows()[1]['id'], 'ratedAmount' => 0.5,
					'periodStart' => '2026-09-01', 'periodEnd' => '2026-09-30', 'description' => 'api.call', 'status' => 'rated',
				],
			],
			array_map($strip, $store->setSchema('MeterReading')->findAllRows())
		);
		$this->assertSame(
			['administrationId' => 'adm-1', 'resourceType' => 'api.call', 'ratingMethod' => 'flat', 'unitPriceCents' => 33, 'name' => 'dossiq api.call', 'unit' => 'unit', 'currency' => 'EUR'],
			$strip($store->setSchema('UsageRatePlan')->findAllRows()[1])
		);

		$batch = $strip($store->setSchema('TimeIntakeBatch')->findAllRows()[0]);
		$this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T/', $batch['receivedAt']);
		unset($batch['receivedAt']);
		$this->assertSame(
			[
				'administrationId' => 'adm-1', 'batchId' => 'dossiq:t-42:2026-09', 'sourceApp' => 'dossiq', 'organisationRef' => 'cust-9001',
				'currency' => 'EUR', 'periodStart' => '2026-09-01', 'periodEnd' => '2026-09-30', 'entryCount' => 2, 'status' => 'invoiced',
				'invoiceId' => 'inv-1',
				'payloadHash' => hash('sha256', (string)json_encode([['description' => 'usage', 'quantity' => 2.0, 'unitPriceCents' => 100], ['description' => 'api.call', 'quantity' => 1.5, 'unitPriceCents' => 33]])),
			],
			$batch
		);
		$this->assertSame('dossiq, account t-42, 2026-09', $this->drafted[0]->notes);
		$this->assertSame(['inv-1', 'BIL-2026-0001'], [$event->getResult()['invoiceId'], $event->getResult()['invoiceNumber']]);
	}//end testTheStoredRowsAndTheRequestAreExact()
	/**
	 * A request without a reference, or for a customer without a customer id,
	 * is refused before anything is drafted.
	 *
	 * @return void
	 */
	public function testAnUnaddressedOrIncompleteCustomerIsRefused(): void {
		$store = new InMemoryObjectServiceStub(
			data: ['CustomerMaster' => [['id' => 'cm-3', 'administrationId' => 'adm-1', 'externalReference' => 't-bare']]]
		);
		$service = $this->service(store: $store);
		$unaddressed = $this->event(reference: '  ');
		$bare = $this->event(reference: 't-bare');

		$service->invoicePeriod(event: $unaddressed);
		$service->invoicePeriod(event: $bare);

		$this->assertSame('The invoice request names no source app or no external reference.', $unaddressed->getError());
		$this->assertSame('The customer carrying "t-bare" has no administration or no customer id.', $bare->getError());
		$this->assertSame([], $this->drafted);
	}//end testAnUnaddressedOrIncompleteCustomerIsRefused()

	/**
	 * A month on record without an invoice is refused; one whose invoice is
	 * gone answers the id with an empty number.
	 *
	 * @return void
	 */
	public function testAReplayNeedsTheRecordedInvoice(): void {
		$store   = $this->storeWithCustomer();
		$service = $this->service(store: $store);
		$service->invoicePeriod(event: $this->event());
		$batch = $store->setSchema('TimeIntakeBatch')->findAllRows()[0];

		$store->setSchema('TimeIntakeBatch')->saveObject(['invoiceId' => ''] + $batch);
		$orphan = $this->event();
		$service->invoicePeriod(event: $orphan);
		$this->assertSame('This month (dossiq:t-42:2026-09) is on record without an invoice.', $orphan->getError());

		$store->setSchema('TimeIntakeBatch')->saveObject(['invoiceId' => 'inv-gone'] + $batch);
		$gone = $this->event();
		$service->invoicePeriod(event: $gone);
		$this->assertTrue($gone->getResult()['duplicated']);
		$this->assertSame('inv-gone', $gone->getResult()['invoiceId']);
		$this->assertSame('', $gone->getResult()['invoiceNumber']);
		$this->assertCount(1, $this->drafted);
	}//end testAReplayNeedsTheRecordedInvoice()

	/**
	 * An invoice lookup that throws answers the duplicate with an empty number.
	 *
	 * @return void
	 */
	public function testAThrowingInvoiceLookupAnswersAnEmptyNumber(): void {
		$store = new class(data: ['CustomerMaster' => [['id' => 'cm-1', 'customerId' => 'cust-9001', 'administrationId' => 'adm-1', 'externalReference' => 't-42']]]) extends InMemoryObjectServiceStub {

			/**
			 * Every single-object lookup fails.
			 *
			 * @param int|string $id            The id.
			 * @param mixed      $options       The options.
			 * @param bool       $_rbac         Ignored.
			 * @param bool       $_multitenancy Ignored.
			 *
			 * @return \OCA\OpenRegister\Contract\ObjectEntityInterface|null
			 */
			public function find(int|string $id, $options = null, bool $_rbac = true, bool $_multitenancy = true): ?\OCA\OpenRegister\Contract\ObjectEntityInterface {
				throw new RuntimeException('lookup down');
			}//end find()
		};
		$service = $this->service(store: $store);
		$service->invoicePeriod(event: $this->event());

		$again = $this->event();
		$service->invoicePeriod(event: $again);

		$this->assertTrue($again->getResult()['duplicated']);
		$this->assertSame('inv-1', $again->getResult()['invoiceId']);
		$this->assertSame('', $again->getResult()['invoiceNumber']);
	}//end testAThrowingInvoiceLookupAnswersAnEmptyNumber()

	/**
	 * Rows the store answers as entities are read like arrays.
	 *
	 * @return void
	 */
	public function testEntityRowsAreRead(): void {
		$store = new InMemoryObjectServiceStub(
			data: ['CustomerMaster' => [['id' => 'cm-1', 'customerId' => 'cust-9001', 'administrationId' => 'adm-1', 'externalReference' => 't-42']]],
			findAllRendersEntities: true
		);
		$event = $this->event();

		$this->service(store: $store)->invoicePeriod(event: $event);

		$this->assertTrue($event->isHandled(), (string)$event->getError());
		$this->assertSame('cust-9001', $this->drafted[0]->customerId);
	}//end testEntityRowsAreRead()

	/**
	 * A drafted invoice that comes back without an id is refused.
	 *
	 * @return void
	 */
	public function testADraftWithoutAnIdIsRefused(): void {
		$invoices = $this->createMock(InvoiceGenerationService::class);
		$invoices->method('draftInvoice')->willReturn(['invoiceNumber' => 'BIL-1']);
		$this->invoices = $invoices;
		$event = $this->event();

		$this->service(store: $this->storeWithCustomer())->invoicePeriod(event: $event);

		$this->assertSame('OpenRegister stored a row without returning its id, so the invoice was not drafted.', $event->getError());
	}//end testADraftWithoutAnIdIsRefused()
}//end class
