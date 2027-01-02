<?php

/**
 * Unit tests for the mobile scanner permission matrix and the audit rows it leaves.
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
 * @spec openspec/specs/inventory-mobile-scanner/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Shillinq\Service\InventoryMobileScannerService;
use OCA\Shillinq\Service\RegisterLocation;
use OCA\Shillinq\Service\ScannerBatchScope;
use OCA\Shillinq\Tests\Unit\Service\Support\InMemoryObjectServiceStub;
use OCP\App\IAppManager;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Each operation type is gated on its own role; every disposition leaves an audit row.
 *
 * @spec openspec/specs/inventory-mobile-scanner/spec.md
 */
#[CoversClass(InventoryMobileScannerService::class)]
#[UsesClass(RegisterLocation::class)]
#[UsesClass(ScannerBatchScope::class)]
#[UsesClass(\OCA\Shillinq\Support\RegisterSlug::class)]
final class InventoryMobileScannerPermissionMatrixTest extends TestCase {

	/**
	 * Fixed server clock.
	 */
	private const NOW = 1780000000;

	/**
	 * Container mock.
	 *
	 * @var ContainerInterface&MockObject
	 */
	private ContainerInterface&MockObject $container;

	/**
	 * App manager mock.
	 *
	 * @var IAppManager&MockObject
	 */
	private IAppManager&MockObject $appManager;

	/**
	 * Service under test.
	 *
	 * @var InventoryMobileScannerService
	 */
	private InventoryMobileScannerService $service;

	/**
	 * Build the service with a real RegisterLocation and a pinned clock.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->container = $this->createMock(ContainerInterface::class);
		$this->appManager = $this->createMock(IAppManager::class);

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->with('shillinq', 'register', 'shillinq')->willReturn('stock');

		$time = $this->createMock(ITimeFactory::class);
		$time->method('getTime')->willReturn(self::NOW);

		$this->service = new InventoryMobileScannerService(
			registerLocation: new RegisterLocation(appConfig: $appConfig, appManager: $this->appManager),
			container: $this->container,
			time: $time,
			logger: $this->createMock(LoggerInterface::class),
		);

	}//end setUp()

	/**
	 * Upload one operation against a fresh in-memory register.
	 *
	 * @param array<string,mixed> $operation The operation.
	 * @param list<string>        $roles     The caller's roles.
	 *
	 * @return array{ack: array<string,mixed>, store: InMemoryObjectServiceStub} The ACK and the store.
	 */
	private function upload(array $operation, array $roles): array {
		$store = new InMemoryObjectServiceStub();
		$this->appManager->method('isInstalled')->with('openregister')->willReturn(true);
		$this->container->method('get')->with('OCA\\OpenRegister\\Service\\ObjectService')->willReturn($store);

		$result = $this->service->uploadOperations(operations: [$operation], userId: 'john.smith', roles: $roles, administrationId: 'adm');

		return ['ack' => $result['results'][0], 'store' => $store];
	}//end upload()

	/**
	 * Saved rows of one schema.
	 *
	 * @param InMemoryObjectServiceStub $store  The store.
	 * @param string                    $schema The schema slug.
	 *
	 * @return array<int,array<string,mixed>> The rows.
	 */
	private function savedFor(InMemoryObjectServiceStub $store, string $schema): array {
		return array_values(
			array_map(
				static fn (array $saved): array => $saved['object'],
				array_filter($store->saved, static fn (array $saved): bool => $saved['schema'] === $schema)
			)
		);
	}//end savedFor()

	/**
	 * The operation each role may not perform, with the role that operation requires.
	 *
	 * @return array<string, array{0: string, 1: string, 2: string}> Type, caller's role, required role.
	 */
	public static function deniedOperations(): array {
		return [
			'an operator cannot receive' => ['receive', 'inventory_operator', 'warehouse_manager'],
			'a manager cannot transfer'  => ['transfer', 'warehouse_manager', 'inventory_operator'],
			'a counter cannot pick'      => ['pick', 'counter', 'inventory_operator'],
			'an operator cannot count'   => ['count', 'inventory_operator', 'counter'],
		];
	}//end deniedOperations()

	/**
	 * A caller without the operation's role is rejected for permission, nothing moves and the rejection is audited.
	 *
	 * @param string $type     The operation type.
	 * @param string $role     The caller's role.
	 * @param string $required The role the operation requires.
	 *
	 * @return void
	 */
	#[DataProvider('deniedOperations')]
	public function testACallerWithoutTheOperationsRoleIsRejectedAndAudited(string $type, string $role, string $required): void {
		$operation = ['transactionId' => 't1', 'type' => $type, 'sku' => 'WIDGET-001', 'location' => 'WH-A1', 'toLocation' => 'WH-A2', 'quantity' => 5, 'physicalQuantity' => 5];

		$out = $this->upload(operation: $operation, roles: [$role]);

		self::assertSame(['transactionId' => 't1', 'status' => 'rejected_permission', 'reason' => 'role required: ' . $required], $out['ack']);
		self::assertSame([], $this->savedFor(store: $out['store'], schema: 'InventoryStock'));

		$audit = $this->savedFor(store: $out['store'], schema: 'MobileScannerSyncBatch');
		self::assertCount(1, $audit);
		self::assertSame($type, $audit[0]['operationType']);
		self::assertSame('john.smith', $audit[0]['userId']);
		self::assertSame('rejected_permission', $audit[0]['status']);
		self::assertSame('role required: ' . $required, $audit[0]['rejectionReason']);
	}//end testACallerWithoutTheOperationsRoleIsRejectedAndAudited()

	/**
	 * The role an operation names lets it through, and the audit row names the user, the SKU, the location and the quantity.
	 *
	 * @return void
	 */
	public function testTheOperationsOwnRoleIsAcceptedAndTheAuditRowNamesWhatChanged(): void {
		$operation = ['transactionId' => 't2', 'type' => 'receive', 'sku' => 'WIDGET-001', 'location' => 'WH-A1', 'quantity' => 50, 'timestamp' => '2026-05-28T14:23:00Z'];

		$out = $this->upload(operation: $operation, roles: ['warehouse_manager']);

		self::assertSame('accepted', $out['ack']['status']);

		$audit = $this->savedFor(store: $out['store'], schema: 'MobileScannerSyncBatch');
		self::assertCount(1, $audit);
		self::assertSame('receive', $audit[0]['operationType']);
		self::assertSame('john.smith', $audit[0]['userId']);
		self::assertSame('WIDGET-001', $audit[0]['sku']);
		self::assertSame('WH-A1', $audit[0]['location']);
		self::assertSame(50.0, $audit[0]['quantityDelta']);
		self::assertSame('2026-05-28T14:23:00Z', $audit[0]['occurredAt']);
		self::assertSame('2026-05-28T20:26:40Z', $audit[0]['ackedAt']);
	}//end testTheOperationsOwnRoleIsAcceptedAndTheAuditRowNamesWhatChanged()
}//end class
