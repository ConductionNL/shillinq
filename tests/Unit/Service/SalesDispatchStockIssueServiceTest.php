<?php

/**
 * Unit tests for SalesDispatchStockIssueService.
 *
 * Proves the core inventory-sales-issue-cogs-trigger correctness fix: a
 * confirmed Delivery MUST produce an `issue` StockMove for every
 * stock-tracked line (REQ-001), MUST NOT double-issue on re-processing
 * (REQ-004), MUST skip non-stock-tracked lines (REQ-001), and MUST reverse
 * issued StockMoves through the existing StockMove.cancel transition on
 * delivery cancellation (REQ-006).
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
 * @spec openspec/specs/inventory-sales-issue-cogs-trigger/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\Shillinq\Lifecycle\LotSellabilityGuard;
use OCA\Shillinq\Service\SalesDispatchStockIssueService;
use OCA\Shillinq\Sort\FefoSort;
use OCA\Shillinq\Tests\Unit\Service\Support\DuckObjectServiceAdapter;
use OCP\IAppConfig;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Tests for SalesDispatchStockIssueService::issueForDelivery() and
 * ::reverseForDelivery().
 */
class SalesDispatchStockIssueServiceTest extends TestCase {
	// phpcs:disable CustomSniffs.Functions.NamedParameters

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
	 * Mock LoggerInterface.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * The in-memory fake ObjectService (shared store across calls in a test).
	 *
	 * @var object
	 */
	private object $fakeObjectService;

	/**
	 * The service under test.
	 *
	 * @var SalesDispatchStockIssueService
	 */
	private SalesDispatchStockIssueService $service;

	/**
	 * Set up test fixtures: an in-memory fake ObjectService + a fake
	 * TransitionEngine sharing the same StockMove store, wired through the
	 * container by class name.
	 *
	 * @param array<int,array<string,mixed>> $inventoryStock Seed InventoryStock rows.
	 * @param array<int,array<string,mixed>> $inventoryLot Seed InventoryLot rows.
	 * @param bool $withEngine Whether the container offers the TransitionEngine.
	 *
	 * @return void
	 */
	private function setUpService(array $inventoryStock = [], array $inventoryLot = [], bool $withEngine = true): void {
		$this->container = $this->createMock(ContainerInterface::class);
		$this->appConfig = $this->createMock(IAppConfig::class);
		$this->logger = $this->createMock(LoggerInterface::class);

		$this->appConfig->method('getValueString')->willReturn('shillinq');

		$store = new \stdClass();
		$store->stockMoves = [];
		$store->inventoryStock = $inventoryStock;
		$store->inventoryLot = $inventoryLot;
		$store->nextId = 1;

		$this->fakeObjectService = new class($store) {

			/**
			 * Shared in-memory store.
			 *
			 * @var \stdClass
			 */
			private \stdClass $store;

			/**
			 * Active schema.
			 *
			 * @var string
			 */
			public string $currentSchema = '';

			/**
			 * Constructor.
			 *
			 * @param \stdClass $store Shared store.
			 */
			public function __construct(\stdClass $store) {
				$this->store = $store;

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
				$this->currentSchema = $schema;
				return $this;
			}//end setSchema()

			/**
			 * Persist a new object, assigning a generated id.
			 *
			 * @param array<string,mixed> $object Object payload.
			 *
			 * @return array<string,mixed>
			 */
			public function saveObject(array $object): array {
				if ($this->currentSchema === 'StockMove') {
					$id = 'sm-' . $this->store->nextId++;
					$object['id'] = $id;
					$this->store->stockMoves[$id] = $object;
					return $object;
				}

				return $object;
			}//end saveObject()

			/**
			 * Update an existing object by id.
			 *
			 * Mirrors OpenRegister's ObjectServiceInterface::updateObject parameter
			 * names, so a named-argument call that the real service refuses fails here too.
			 *
			 * @param string $objectId Object id.
			 * @param array<string,mixed> $data Patched payload.
			 * @param bool $_rbac Ignored.
			 * @param bool $_multitenancy Ignored.
			 *
			 * @return array<string,mixed>
			 */
			public function updateObject(string $objectId, array $data, bool $_rbac = true, bool $_multitenancy = true): array {
				$data['id'] = $objectId;
				if (isset($this->store->stockMoves[$objectId]) === true) {
					$this->store->stockMoves[$objectId] = $data;
				}

				return $data;
			}//end updateObject()

			/**
			 * Find a StockMove by id.
			 *
			 * @param string $id Object id.
			 *
			 * @return array<string,mixed>|null
			 */
			public function find(string $id): ?array {
				return ($this->store->stockMoves[$id] ?? null);
			}//end find()

			/**
			 * Return stubbed records for the active schema, applying a simple
			 * equality filter when present.
			 *
			 * @param array<string,mixed> $params Query parameters.
			 *
			 * @return array<int,array<string,mixed>>
			 */
			public function findAll(array $params = []): array {
				if ($this->currentSchema === 'InventoryStock') {
					$items = $this->store->inventoryStock;
				} elseif ($this->currentSchema === 'InventoryLot') {
					$items = $this->store->inventoryLot;
				} elseif ($this->currentSchema === 'StockMove') {
					$items = array_values($this->store->stockMoves);
				} else {
					$items = [];
				}

				$filters = ($params['filters'] ?? []);
				if ($filters === []) {
					return $items;
				}

				return array_values(
					array_filter(
						$items,
						static function (array $item) use ($filters): bool {
							foreach ($filters as $field => $value) {
								if (($item[$field] ?? null) !== $value) {
									return false;
								}
							}

							return true;
						}
					)
				);

			}//end findAll()
		};

		$fakeTransitionEngine = new class($store) {

			/**
			 * Shared in-memory store.
			 *
			 * @var \stdClass
			 */
			private \stdClass $store;

			/**
			 * Constructor.
			 *
			 * @param \stdClass $store Shared store.
			 */
			public function __construct(\stdClass $store) {
				$this->store = $store;

			}//end __construct()

			/**
			 * Simulate driving a StockMove through its declarative
			 * lifecycle: 'post' -> posted/locked/postedAt stamped;
			 * 'cancel' -> cancelled/cancelledAt stamped.
			 *
			 * @param string $id Object id.
			 * @param string $action Transition action name.
			 *
			 * @return array<string,mixed>
			 */
			public function transition(string $id, string $action): array {
				$move = ($this->store->stockMoves[$id] ?? null);
				if ($move === null) {
					throw new \RuntimeException('not found');
				}

				if ($action === 'post') {
					$move['lifecycleState'] = 'posted';
					$move['locked'] = true;
					$move['postedAt'] = gmdate('Y-m-d\TH:i:s\Z');
				} elseif ($action === 'cancel') {
					$move['lifecycleState'] = 'cancelled';
					$move['cancelledAt'] = gmdate('Y-m-d\TH:i:s\Z');
				}

				$this->store->stockMoves[$id] = $move;
				return $move;
			}//end transition()
		};

		$objectService = $this->fakeObjectService;
		$this->container->method('has')->willReturnCallback(
			static fn (string $class): bool => $withEngine === true && $class === 'OCA\\OpenRegister\\Service\\Lifecycle\\TransitionEngine'
		);
		$this->container->method('get')->willReturnCallback(
			static function (string $class) use ($objectService, $fakeTransitionEngine): object {
				if ($class === 'OCA\\OpenRegister\\Service\\Lifecycle\\TransitionEngine') {
					return $fakeTransitionEngine;
				}

				return $objectService;
			}
		);

		$this->service = new SalesDispatchStockIssueService(
			container: $this->container,
			appConfig: $this->appConfig,
			logger: $this->logger,
			lotGuard: new LotSellabilityGuard(fefoSort: new FefoSort()),
			objectService: new DuckObjectServiceAdapter($this->fakeObjectService),
		);

	}//end setUpService()

	/**
	 * A confirmed delivery with one stock-tracked line issues exactly one
	 * posted `issue` StockMove (REQ-001).
	 *
	 * @return void
	 */
	public function testIssueForDeliveryCreatesPostedIssueMoveForStockTrackedLine(): void {
		$this->setUpService(
			inventoryStock: [
				['productSku' => 'sku-a', 'administrationId' => 'adm-1', 'locationCode' => 'loc-1', 'quantityOnHand' => 20, 'quantityReserved' => 0],
			]
		);

		$result = $this->service->issueForDelivery(
			delivery: [
				'id' => 'dn-1',
				'administrationId' => 'adm-1',
				'lines' => [
					['orderLineReference' => 'sol-1', 'productReference' => 'sku-a', 'quantityShipped' => 5],
				],
			]
		);

		self::assertSame(1, $result['issued']);
		self::assertCount(1, $result['moves']);
		self::assertSame('issue', $result['moves'][0]['movementType']);
		self::assertSame('posted', $result['moves'][0]['lifecycleState']);
		self::assertSame(5.0, $result['moves'][0]['quantity']);
		self::assertSame('sku-a', $result['moves'][0]['itemId']);

	}//end testIssueForDeliveryCreatesPostedIssueMoveForStockTrackedLine()

	/**
	 * A delivery that names its source location issues from that location
	 * for a line with no override of its own, whatever the stock rows say.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/inventory-sales-issue-cogs-trigger/spec.md
	 */
	public function testIssueForDeliveryUsesTheDeliveryLevelSourceLocation(): void {
		$this->setUpService(
			inventoryStock: [
				['productSku' => 'sku-a', 'administrationId' => 'adm-1', 'locationCode' => 'loc-other', 'quantityOnHand' => 50, 'quantityReserved' => 0],
				['productSku' => 'sku-a', 'administrationId' => 'adm-1', 'locationCode' => 'loc-w01-z01-b100', 'quantityOnHand' => 20, 'quantityReserved' => 0],
			]
		);

		$result = $this->service->issueForDelivery(
			delivery: [
				'id' => 'dn-1',
				'administrationId' => 'adm-1',
				'sourceLocationId' => 'loc-w01-z01-b100',
				'lines' => [
					['orderLineReference' => 'sol-1', 'productReference' => 'sku-a', 'quantityShipped' => 5],
				],
			]
		);

		self::assertSame(1, $result['issued']);
		self::assertSame('loc-w01-z01-b100', $result['moves'][0]['sourceLocationId']);

	}//end testIssueForDeliveryUsesTheDeliveryLevelSourceLocation()

	/**
	 * With no location on the line or the delivery, the line issues from the
	 * location with the most available stock (on hand minus reserved).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/inventory-sales-issue-cogs-trigger/spec.md
	 */
	public function testIssueForDeliveryFallsBackToTheLocationWithTheMostAvailableStock(): void {
		$this->setUpService(
			inventoryStock: [
				['productSku' => 'sku-a', 'administrationId' => 'adm-1', 'locationCode' => 'loc-3', 'quantityOnHand' => 3, 'quantityReserved' => 0],
				['productSku' => 'sku-a', 'administrationId' => 'adm-1', 'locationCode' => 'loc-17', 'quantityOnHand' => 20, 'quantityReserved' => 3],
				['productSku' => 'sku-a', 'administrationId' => 'adm-1', 'locationCode' => 'loc-reserved', 'quantityOnHand' => 30, 'quantityReserved' => 28],
			]
		);

		$result = $this->service->issueForDelivery(
			delivery: [
				'id' => 'dn-1',
				'administrationId' => 'adm-1',
				'lines' => [
					['orderLineReference' => 'sol-1', 'productReference' => 'sku-a', 'quantityShipped' => 2],
				],
			]
		);

		self::assertSame(1, $result['issued']);
		self::assertSame('loc-17', $result['moves'][0]['sourceLocationId']);

	}//end testIssueForDeliveryFallsBackToTheLocationWithTheMostAvailableStock()

	/**
	 * Without the TransitionEngine the draft is posted through the object
	 * service's own updateObject(objectId, data) and still comes back posted.
	 *
	 * @return void
	 */
	public function testIssueForDeliveryPostsThroughUpdateObjectWithoutTheTransitionEngine(): void {
		$this->setUpService(
			inventoryStock: [
				['productSku' => 'sku-a', 'administrationId' => 'adm-1', 'locationCode' => 'loc-1', 'quantityOnHand' => 20, 'quantityReserved' => 0],
			],
			withEngine: false
		);

		$result = $this->service->issueForDelivery(
			delivery: [
				'id' => 'dn-1',
				'administrationId' => 'adm-1',
				'lines' => [
					['orderLineReference' => 'sol-1', 'productReference' => 'sku-a', 'quantityShipped' => 5],
				],
			]
		);

		self::assertSame(1, $result['issued']);
		self::assertSame('posted', $result['moves'][0]['lifecycleState']);
		self::assertTrue($result['moves'][0]['locked']);

	}//end testIssueForDeliveryPostsThroughUpdateObjectWithoutTheTransitionEngine()

	/**
	 * A line whose product has no InventoryStock row is skipped as a
	 * service line — not an error.
	 *
	 * @return void
	 */
	public function testIssueForDeliverySkipsNonStockTrackedLine(): void {
		$this->setUpService(inventoryStock: []);

		$result = $this->service->issueForDelivery(
			delivery: [
				'id' => 'dn-1',
				'administrationId' => 'adm-1',
				'lines' => [
					['orderLineReference' => 'sol-1', 'productReference' => 'sku-service', 'quantityShipped' => 3],
				],
			]
		);

		self::assertSame(0, $result['issued']);
		self::assertSame(1, $result['skipped']);
		self::assertSame(0, $result['blocked']);
		self::assertCount(0, $result['moves']);

	}//end testIssueForDeliverySkipsNonStockTrackedLine()

	/**
	 * Re-processing an already-confirmed delivery does not double-issue
	 * (REQ-004 idempotency).
	 *
	 * @return void
	 */
	public function testIssueForDeliveryIsIdempotentOnReprocess(): void {
		$this->setUpService(
			inventoryStock: [
				['productSku' => 'sku-a', 'administrationId' => 'adm-1', 'locationCode' => 'loc-1', 'quantityOnHand' => 20, 'quantityReserved' => 0],
			]
		);

		$delivery = [
			'id' => 'dn-1',
			'administrationId' => 'adm-1',
			'lines' => [
				['orderLineReference' => 'sol-1', 'productReference' => 'sku-a', 'quantityShipped' => 5],
			],
		];

		$first = $this->service->issueForDelivery(delivery: $delivery);
		$second = $this->service->issueForDelivery(delivery: $delivery);

		self::assertSame(1, $first['issued']);
		self::assertSame(0, $second['issued']);
		self::assertSame(1, $second['skipped']);

	}//end testIssueForDeliveryIsIdempotentOnReprocess()

	/**
	 * Cancelling a delivery reverses the StockMove(s) it issued via the
	 * existing StockMove.cancel transition (REQ-006).
	 *
	 * @return void
	 */
	public function testReverseForDeliveryCancelsIssuedMoves(): void {
		$this->setUpService(
			inventoryStock: [
				['productSku' => 'sku-a', 'administrationId' => 'adm-1', 'locationCode' => 'loc-1', 'quantityOnHand' => 20, 'quantityReserved' => 0],
			]
		);

		$delivery = [
			'id' => 'dn-1',
			'administrationId' => 'adm-1',
			'lines' => [
				['orderLineReference' => 'sol-1', 'productReference' => 'sku-a', 'quantityShipped' => 5],
			],
		];

		$this->service->issueForDelivery(delivery: $delivery);
		$result = $this->service->reverseForDelivery(delivery: $delivery);

		self::assertSame(1, $result['reversed']);
		self::assertSame(0, $result['failed']);

	}//end testReverseForDeliveryCancelsIssuedMoves()

	/**
	 * A cancelled delivery is reversed once: a second cancel finds no posted move left to reverse.
	 *
	 * @return void
	 */
	public function testReversingTheSameDeliveryTwiceReversesNothingTheSecondTime(): void {
		$this->setUpService(
			inventoryStock: [
				['productSku' => 'sku-a', 'administrationId' => 'adm-1', 'locationCode' => 'loc-1', 'quantityOnHand' => 20, 'quantityReserved' => 0],
			]
		);

		$delivery = [
			'id' => 'dn-1',
			'administrationId' => 'adm-1',
			'lines' => [
				['orderLineReference' => 'sol-1', 'productReference' => 'sku-a', 'quantityShipped' => 5],
			],
		];

		$this->service->issueForDelivery(delivery: $delivery);

		self::assertSame(['reversed' => 1, 'failed' => 0], $this->service->reverseForDelivery(delivery: $delivery));
		self::assertSame(['reversed' => 0, 'failed' => 0], $this->service->reverseForDelivery(delivery: $delivery));

	}//end testReversingTheSameDeliveryTwiceReversesNothingTheSecondTime()

	/**
	 * Without the lifecycle engine a posted issue cannot be cancelled: the reversal is reported as failed, never written directly.
	 *
	 * @return void
	 */
	public function testReversalWithoutTheLifecycleEngineIsReportedAsFailed(): void {
		$this->setUpService(
			inventoryStock: [
				['productSku' => 'sku-a', 'administrationId' => 'adm-1', 'locationCode' => 'loc-1', 'quantityOnHand' => 20, 'quantityReserved' => 0],
			],
			withEngine: false
		);

		$delivery = [
			'id' => 'dn-1',
			'administrationId' => 'adm-1',
			'lines' => [
				['orderLineReference' => 'sol-1', 'productReference' => 'sku-a', 'quantityShipped' => 5],
			],
		];

		$this->service->issueForDelivery(delivery: $delivery);

		self::assertSame(['reversed' => 0, 'failed' => 1], $this->service->reverseForDelivery(delivery: $delivery));

	}//end testReversalWithoutTheLifecycleEngineIsReportedAsFailed()

	/**
	 * A confirmed delivery line whose only lot is QUARANTINED MUST NOT be
	 * issued — fail closed, no StockMove, no COGS (REQ-BLK-001).
	 *
	 * @return void
	 */
	public function testIssueForDeliveryBlocksQuarantinedLot(): void {
		$this->setUpService(
			inventoryStock: [
				[
					'productSku' => 'sku-a',
					'productId' => 'prod-a',
					'administrationId' => 'adm-1',
					'locationCode' => 'loc-1',
					'quantityOnHand' => 50,
					'quantityReserved' => 0,
				],
			],
			inventoryLot: [
				[
					'id' => 'lot-q',
					'lotNumber' => 'LOT-Q-001',
					'productId' => 'prod-a',
					'productSku' => 'sku-a',
					'administrationId' => 'adm-1',
					'quantity' => 50,
					'lotStatus' => 'quarantined',
					'expiryDate' => '2027-01-15',
				],
			]
		);

		$result = $this->service->issueForDelivery(
			delivery: [
				'id' => 'dn-q',
				'administrationId' => 'adm-1',
				'lines' => [
					['orderLineReference' => 'sol-1', 'productReference' => 'sku-a', 'quantityShipped' => 5],
				],
			]
		);

		self::assertSame(0, $result['issued']);
		self::assertSame(1, $result['blocked']);
		self::assertCount(0, $result['moves']);
		self::assertCount(1, $result['blockedLines']);
		self::assertSame('LOT-Q-001', $result['blockedLines'][0]['offendingLots'][0]['lotNumber']);
		self::assertStringContainsString('quarantined', $result['blockedLines'][0]['offendingLots'][0]['reason']);

	}//end testIssueForDeliveryBlocksQuarantinedLot()

	/**
	 * A confirmed delivery line whose only lot has `lotStatus: expired` MUST
	 * NOT be issued — fail closed (REQ-BLK-001).
	 *
	 * @return void
	 */
	public function testIssueForDeliveryBlocksLotMarkedExpired(): void {
		$this->setUpService(
			inventoryStock: [
				[
					'productSku' => 'sku-a',
					'productId' => 'prod-a',
					'administrationId' => 'adm-1',
					'locationCode' => 'loc-1',
					'quantityOnHand' => 50,
					'quantityReserved' => 0,
				],
			],
			inventoryLot: [
				[
					'id' => 'lot-e',
					'lotNumber' => 'LOT-E-001',
					'productId' => 'prod-a',
					'productSku' => 'sku-a',
					'administrationId' => 'adm-1',
					'quantity' => 50,
					'lotStatus' => 'expired',
					'expiryDate' => '2026-06-15',
				],
			]
		);

		$result = $this->service->issueForDelivery(
			delivery: [
				'id' => 'dn-e',
				'administrationId' => 'adm-1',
				'lines' => [
					['orderLineReference' => 'sol-1', 'productReference' => 'sku-a', 'quantityShipped' => 5],
				],
			]
		);

		self::assertSame(0, $result['issued']);
		self::assertSame(1, $result['blocked']);
		self::assertCount(0, $result['moves']);
		self::assertStringContainsString('expired', $result['blockedLines'][0]['offendingLots'][0]['reason']);

	}//end testIssueForDeliveryBlocksLotMarkedExpired()

	/**
	 * Expiry is first-class: a lot with `lotStatus: active` but an
	 * `expiryDate` in the past is unsellable and MUST NOT be issued
	 * (REQ-BLK-001). Today (2026-07-14) is after the 2026-06-15 expiry.
	 *
	 * @return void
	 */
	public function testIssueForDeliveryBlocksActiveLotPastExpiryDate(): void {
		$this->setUpService(
			inventoryStock: [
				[
					'productSku' => 'sku-a',
					'productId' => 'prod-a',
					'administrationId' => 'adm-1',
					'locationCode' => 'loc-1',
					'quantityOnHand' => 50,
					'quantityReserved' => 0,
				],
			],
			inventoryLot: [
				[
					'id' => 'lot-pastexp',
					'lotNumber' => 'LOT-PX-001',
					'productId' => 'prod-a',
					'productSku' => 'sku-a',
					'administrationId' => 'adm-1',
					'quantity' => 50,
					'lotStatus' => 'active',
					'expiryDate' => '2026-06-15',
				],
			]
		);

		$result = $this->service->issueForDelivery(
			delivery: [
				'id' => 'dn-px',
				'administrationId' => 'adm-1',
				'lines' => [
					['orderLineReference' => 'sol-1', 'productReference' => 'sku-a', 'quantityShipped' => 5],
				],
			]
		);

		self::assertSame(0, $result['issued']);
		self::assertSame(1, $result['blocked']);
		self::assertStringContainsString('past expiry date 2026-06-15', $result['blockedLines'][0]['offendingLots'][0]['reason']);

	}//end testIssueForDeliveryBlocksActiveLotPastExpiryDate()

	/**
	 * A clean, active, non-expired lot with sufficient quantity still
	 * dispatches exactly one posted `issue` StockMove — proving the
	 * enforcement does not regress PR #404's happy path, which feeds the
	 * balanced-COGS pipeline (CogsPosterServiceTest proves the balance).
	 *
	 * @return void
	 */
	public function testIssueForDeliveryDispatchesFromSellableLot(): void {
		$this->setUpService(
			inventoryStock: [
				[
					'productSku' => 'sku-a',
					'productId' => 'prod-a',
					'administrationId' => 'adm-1',
					'locationCode' => 'loc-1',
					'quantityOnHand' => 50,
					'quantityReserved' => 0,
				],
			],
			inventoryLot: [
				[
					'id' => 'lot-ok',
					'lotNumber' => 'LOT-OK-001',
					'productId' => 'prod-a',
					'productSku' => 'sku-a',
					'administrationId' => 'adm-1',
					'quantity' => 50,
					'lotStatus' => 'active',
					'expiryDate' => '2027-01-15',
				],
			]
		);

		$result = $this->service->issueForDelivery(
			delivery: [
				'id' => 'dn-ok',
				'administrationId' => 'adm-1',
				'lines' => [
					['orderLineReference' => 'sol-1', 'productReference' => 'sku-a', 'quantityShipped' => 5],
				],
			]
		);

		self::assertSame(1, $result['issued']);
		self::assertSame(0, $result['blocked']);
		self::assertCount(1, $result['moves']);
		self::assertSame('issue', $result['moves'][0]['movementType']);
		self::assertSame('posted', $result['moves'][0]['lifecycleState']);
		self::assertSame(5.0, $result['moves'][0]['quantity']);
		self::assertSame('sku-a', $result['moves'][0]['itemId']);

	}//end testIssueForDeliveryDispatchesFromSellableLot()

	/**
	 * When a sellable lot CAN satisfy the line, a quarantined sibling lot
	 * does not hard-fail the dispatch — the line issues from sellable stock
	 * (REQ-BLK-002, prefer-sellable-over-hard-fail).
	 *
	 * @return void
	 */
	public function testIssueForDeliveryPrefersSellableLotOverQuarantinedSibling(): void {
		$this->setUpService(
			inventoryStock: [
				[
					'productSku' => 'sku-a',
					'productId' => 'prod-a',
					'administrationId' => 'adm-1',
					'locationCode' => 'loc-1',
					'quantityOnHand' => 50,
					'quantityReserved' => 0,
				],
			],
			inventoryLot: [
				[
					'id' => 'lot-bad',
					'lotNumber' => 'LOT-BAD-001',
					'productId' => 'prod-a',
					'productSku' => 'sku-a',
					'administrationId' => 'adm-1',
					'quantity' => 100,
					'lotStatus' => 'quarantined',
					'expiryDate' => '2027-01-15',
				],
				[
					'id' => 'lot-good',
					'lotNumber' => 'LOT-GOOD-001',
					'productId' => 'prod-a',
					'productSku' => 'sku-a',
					'administrationId' => 'adm-1',
					'quantity' => 10,
					'lotStatus' => 'active',
					'expiryDate' => '2027-02-01',
				],
			]
		);

		$result = $this->service->issueForDelivery(
			delivery: [
				'id' => 'dn-mix',
				'administrationId' => 'adm-1',
				'lines' => [
					['orderLineReference' => 'sol-1', 'productReference' => 'sku-a', 'quantityShipped' => 5],
				],
			]
		);

		self::assertSame(1, $result['issued']);
		self::assertSame(0, $result['blocked']);
		self::assertCount(1, $result['moves']);

	}//end testIssueForDeliveryPrefersSellableLotOverQuarantinedSibling()

	// phpcs:enable CustomSniffs.Functions.NamedParameters
}//end class
