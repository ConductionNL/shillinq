<?php

/**
 * A client's portal order is stored as a requested sales order, priced from the catalogue.
 *
 * @category Tests
 * @package  OCA\Shillinq\Tests\Unit\Service\Sales
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/portal-sales-order/specs/portal-sales-order/spec.md#requirement-a-client-administrators-portal-order-is-stored-as-a-requested-sales-order-req-pso-001
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service\Sales;

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Shillinq\Portal\CatalogueProducts;
use OCA\Shillinq\Service\Billing\ContractCustomers;
use OCA\Shillinq\Service\Sales\PortalSalesOrderService;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(\OCA\Shillinq\Service\Sales\PortalSalesOrderService::class)]
#[UsesClass(\OCA\Shillinq\Portal\PortalOrderPricing::class)]
#[UsesClass(\OCA\Shillinq\Util\ObjectIdentifier::class)]
#[UsesClass(\OCA\Shillinq\Support\RegisterSlug::class)]
final class PortalSalesOrderServiceTest extends TestCase {

	private const STORAGE = 'b6f1c2d0-0000-4000-8000-000000000001';

	private const CLAIMS = ['audience' => 'client', 'organisation' => 'org-portal', 'clientId' => 'pipelinq-client-noorderwaard', 'sub' => 'sanne'];

	/**
	 * The object service double.
	 *
	 * @var ObjectServiceInterface&Stub
	 */
	private ObjectServiceInterface&Stub $objects;

	/**
	 * Finds the customer of a client id.
	 *
	 * @var ContractCustomers&Stub
	 */
	private ContractCustomers&Stub $customers;

	/**
	 * The saved objects, by schema.
	 *
	 * @var array<int, array{schema: string, object: array<string, mixed>}>
	 */
	private array $saved = [];

	/**
	 * Builds the service over mocks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->objects = $this->createStub(type: ObjectServiceInterface::class);
		$this->objects->method('saveObject')->willReturnCallback(
			function (array $object, ObjectSaveOptions $options): ObjectEntityInterface {
				$this->saved[] = ['schema' => $options->target->schema, 'object' => $object];
				$entity = $this->createStub(type: ObjectEntityInterface::class);
				$entity->method('jsonSerialize')->willReturn(['id' => 'saved-'.count($this->saved)] + $object);
				return $entity;
			}
		);
		$this->customers = $this->createStub(type: ContractCustomers::class);
	}//end setUp()

	/**
	 * The service under test.
	 *
	 * @param list<array<string, mixed>> $catalogue The catalogue rows.
	 *
	 * @return PortalSalesOrderService
	 */
	private function service(array $catalogue=[['id' => self::STORAGE, 'name' => 'Opslag per TB', 'monthlyCents' => 4000]]): PortalSalesOrderService {
		$products = $this->createStub(type: CatalogueProducts::class);
		$products->method('publicRows')->willReturn($catalogue);
		$config = $this->createStub(type: IAppConfig::class);
		$config->method('getValueString')->willReturn('shillinq');

		return new PortalSalesOrderService(
			objectService: $this->objects,
			appConfig: $config,
			customers: $this->customers,
			catalogue: $products,
			logger: $this->createStub(type: LoggerInterface::class)
		);
	}//end service()

	/**
	 * Two extra TB are stored as a requested order with one line of 2 at € 40.
	 *
	 * @return void
	 */
	public function testMoreStorageIsStoredAsARequestedOrder(): void {
		$customers = $this->createMock(type: ContractCustomers::class);
		$customers->expects($this->once())->method('idFor')->with('pipelinq-client-noorderwaard')->willReturn('customer-nw');
		$this->customers = $customers;

		$result = $this->service()->place(
			claims: self::CLAIMS,
			lines: [['product' => self::STORAGE, 'quantity' => 2, 'unitPrice' => 1]],
			purchaseNumber: ' NW-2026-0133 '
		);

		$this->assertSame(expected: PortalSalesOrderService::PLACED, actual: $result['status']);
		$this->assertSame(expected: 'saved-1', actual: $result['order']['id']);
		$this->assertSame(expected: 8000, actual: $result['order']['monthlyCents']);
		$this->assertMatchesRegularExpression(pattern: '/^SO-P-\d{8}-[0-9A-F]{6}$/', string: $result['order']['orderNumber']);

		$this->assertSame(expected: ['SalesOrder', 'SalesOrderLine'], actual: array_column(array: $this->saved, column_key: 'schema'));
		$order = $this->saved[0]['object'];
		$this->assertSame(expected: 'customer-nw', actual: $order['customerReference']);
		$this->assertSame(expected: 'requested', actual: $order['status']);
		$this->assertSame(expected: 'portal', actual: $order['origin']);
		$this->assertSame(expected: 'NW-2026-0133', actual: $order['purchaseNumber']);
		$this->assertSame(expected: $result['order']['orderNumber'], actual: $order['orderNumber']);

		$line = $this->saved[1]['object'];
		$this->assertSame(expected: 'saved-1', actual: $line['salesOrder']);
		$this->assertSame(expected: 2, actual: $line['orderedQuantity']);
		$this->assertEqualsWithDelta(expected: 40.0, actual: $line['unitPrice'], delta: 0.0001);
	}//end testMoreStorageIsStoredAsARequestedOrder()

	/**
	 * A client id that matches no CustomerMaster is refused and stores nothing.
	 *
	 * @return void
	 */
	public function testAnUnknownClientIsForbidden(): void {
		$this->customers->method('idFor')->willReturn('');

		$result = $this->service()->place(claims: self::CLAIMS, lines: [['product' => self::STORAGE, 'quantity' => 1]], purchaseNumber: '');

		$this->assertSame(expected: ['status' => PortalSalesOrderService::FORBIDDEN], actual: $result);
		$this->assertSame(expected: [], actual: $this->saved);
	}//end testAnUnknownClientIsForbidden()

	/**
	 * Another audience, or no client id, is refused before any lookup.
	 *
	 * @return void
	 */
	public function testAnotherAudienceIsForbidden(): void {
		$customers = $this->createMock(type: ContractCustomers::class);
		$customers->expects($this->never())->method('idFor');
		$this->customers = $customers;

		$service = $this->service();
		$otherAudience = $service->place(claims: ['audience' => 'customer', 'clientId' => 'x'], lines: [], purchaseNumber: '');
		$noClientId    = $service->place(claims: ['audience' => 'client', 'organisation' => 'org-portal', 'clientId' => ' '], lines: [], purchaseNumber: '');
		$this->assertSame(expected: PortalSalesOrderService::FORBIDDEN, actual: $otherAudience['status']);
		$this->assertSame(expected: PortalSalesOrderService::FORBIDDEN, actual: $noClientId['status']);
	}//end testAnotherAudienceIsForbidden()

	/**
	 * A product shillinq does not sell is unprocessable and stores nothing.
	 *
	 * @return void
	 */
	public function testAnUnknownProductIsUnprocessable(): void {
		$this->customers->method('idFor')->willReturn('customer-nw');

		$result = $this->service()->place(claims: self::CLAIMS, lines: [['product' => 'not-sold', 'quantity' => 1]], purchaseNumber: '');

		$this->assertSame(expected: ['status' => PortalSalesOrderService::UNPROCESSABLE], actual: $result);
		$this->assertSame(expected: [], actual: $this->saved);
	}//end testAnUnknownProductIsUnprocessable()

	/**
	 * A failing save answers a downstream error.
	 *
	 * @return void
	 */
	public function testAFailingSaveIsADownstreamError(): void {
		$this->customers->method('idFor')->willReturn('customer-nw');
		$objects = $this->createStub(type: ObjectServiceInterface::class);
		$objects->method('saveObject')->willThrowException(new RuntimeException('database down'));
		$this->objects = $objects;

		$result = $this->service()->place(claims: self::CLAIMS, lines: [['product' => self::STORAGE, 'quantity' => 1]], purchaseNumber: '');

		$this->assertSame(expected: ['status' => PortalSalesOrderService::DOWNSTREAM_ERROR], actual: $result);
	}//end testAFailingSaveIsADownstreamError()

	/**
	 * An empty purchase number is stored as null, a long one is cut at 100 characters.
	 *
	 * @return void
	 */
	public function testThePurchaseNumberIsTrimmedAndBounded(): void {
		$this->assertNull(actual: PortalSalesOrderService::purchaseNumber(value: '  '));
		$long = (string)PortalSalesOrderService::purchaseNumber(value: str_repeat(string: 'x', times: 150));
		$this->assertSame(expected: 100, actual: mb_strlen(string: $long));
	}//end testThePurchaseNumberIsTrimmedAndBounded()
}//end class
