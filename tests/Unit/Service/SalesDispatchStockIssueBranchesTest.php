<?php

/**
 * Branch tests for SalesDispatchStockIssueService: reversal guards, the
 * TransitionEngine failure modes, fail-soft lookups and row normalisation.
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
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use OCA\Shillinq\Util\ObjectRows;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Branch tests for SalesDispatchStockIssueService.
 */
#[CoversClass(\OCA\Shillinq\Service\SalesDispatchStockIssueService::class)]
#[UsesClass(\OCA\Shillinq\Service\DeliveryIssueRun::class)]
#[UsesClass(\OCA\Shillinq\Service\DeliveryIssueLine::class)]
#[UsesClass(\OCA\Shillinq\Support\RegisterSlug::class)]
#[UsesClass(\OCA\Shillinq\Util\ObjectIdentifier::class)]
#[UsesClass(\OCA\Shillinq\Service\Inventory\StockMoveNumber::class)]
#[UsesClass(\OCA\Shillinq\Lifecycle\LotSellabilityGuard::class)]
#[UsesClass(\OCA\Shillinq\Sort\FefoSort::class)]
// phpcs:disable CustomSniffs.Functions.NamedParameters
#[UsesClass(ObjectRows::class)]
final class SalesDispatchStockIssueBranchesTest extends TestCase {

	/**
	 * Mock logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * Mock container.
	 *
	 * @var ContainerInterface&MockObject
	 */
	private ContainerInterface&MockObject $container;

	/**
	 * Scriptable ObjectService double.
	 *
	 * @var object
	 */
	private object $store;

	/**
	 * Service under test.
	 *
	 * @var SalesDispatchStockIssueService
	 */
	private SalesDispatchStockIssueService $service;

	/**
	 * Set up the service with a scriptable store.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->container = $this->createMock(ContainerInterface::class);
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn('shillinq');

		// phpcs:disable Generic.Commenting.DocComment,Squiz.Commenting,PEAR.Commenting
		$this->store = new class {

			public string $schema = '';

			/** @var array<string,array<int,mixed>> */
			public array $rows = [];

			/** @var array<string,bool> */
			public array $throwOn = [];

			/** @var array<int,array<string,mixed>> */
			public array $saved = [];

			public function setRegister(string $register): static {
				return $this;
			}

			public function setSchema(string $schema): static {
				$this->schema = $schema;
				return $this;
			}

			public function saveObject(array $object): array {
				$this->saved[] = $object;
				$object['id'] = 'sm-' . count($this->saved);
				return $object;
			}

			public function find(string $id): ?array {
				return ['id' => $id, 'lifecycleState' => 'posted'];
			}

			public function findAll(array $params = []): array {
				if (isset($this->throwOn[$this->schema]) === true) {
					throw new RuntimeException($this->schema . ' down');
				}

				return ($this->rows[$this->schema] ?? []);
			}
		};
		// phpcs:enable Generic.Commenting.DocComment,Squiz.Commenting,PEAR.Commenting

		$this->service = new SalesDispatchStockIssueService(
			container: $this->container,
			appConfig: $appConfig,
			logger: $this->logger,
			lotGuard: new LotSellabilityGuard(fefoSort: new FefoSort()),
			objectService: new DuckObjectServiceAdapter($this->store),
		);

	}//end setUp()

	/**
	 * Wire the container to serve the given engine as TransitionEngine.
	 *
	 * @param object|null $engine The engine, or null when unavailable.
	 *
	 * @return void
	 */
	private function wireEngine(?object $engine): void {
		$this->container->method('has')->willReturn($engine !== null);
		if ($engine !== null) {
			$this->container->method('get')->willReturn($engine);
		}

	}//end wireEngine()

	/**
	 * A recording engine whose transition() optionally throws.
	 *
	 * @param bool $throw Whether transition() throws.
	 *
	 * @return object
	 */
	private function recordingEngine(bool $throw = false): object {
		// phpcs:disable Generic.Commenting.DocComment,Squiz.Commenting,PEAR.Commenting
		return new class($throw) {

			/** @var array<int,array{0:string,1:string}> */
			public array $calls = [];

			public function __construct(private bool $throw) {
			}

			public function transition(string $id, string $action): void {
				$this->calls[] = [$id, $action];
				if ($this->throw === true) {
					throw new RuntimeException('engine boom');
				}
			}
		};
		// phpcs:enable Generic.Commenting.DocComment,Squiz.Commenting,PEAR.Commenting

	}//end recordingEngine()

	/**
	 * A delivery without id or administration reverses nothing.
	 *
	 * @return void
	 */
	public function testReverseGuardReturnsZeros(): void {
		$this->container->expects(self::never())->method('has');
		self::assertSame(['reversed' => 0, 'failed' => 0], $this->service->reverseForDelivery(['administrationId' => 'adm-1']));
		self::assertSame(['reversed' => 0, 'failed' => 0], $this->service->reverseForDelivery(['@self' => ['id' => 'd-1']]));

	}//end testReverseGuardReturnsZeros()

	/**
	 * Only posted moves of this delivery are cancelled; malformed, unposted
	 * and foreign moves are skipped, and object rows are normalised.
	 *
	 * @return void
	 */
	public function testReverseCancelsOnlyPostedMovesOfTheDelivery(): void {
		$engine = $this->recordingEngine();
		$this->wireEngine($engine);
		$entity = new class implements \JsonSerializable {
			/**
			 * Serialise.
			 *
			 * @return array<string,mixed>
			 */
			public function jsonSerialize(): array {
				return ['@self' => ['id' => 'sm-obj'], 'lifecycleState' => 'posted', 'referenceDocumentUri' => 'shillinq://delivery/d-1#line-2'];
			}
		};
		$this->store->rows['StockMove'] = [
			['id' => 'sm-1', 'lifecycleState' => 'posted', 'referenceDocumentUri' => 'shillinq://delivery/d-1#line-0'],
			['lifecycleState' => 'posted', 'referenceDocumentUri' => 'shillinq://delivery/d-1#line-1'],
			['id' => 'sm-c', 'lifecycleState' => 'cancelled', 'referenceDocumentUri' => 'shillinq://delivery/d-1#line-3'],
			['id' => 'sm-x', 'lifecycleState' => 'posted', 'referenceDocumentUri' => 'shillinq://delivery/d-10#line-0'],
			$entity,
		];

		$result = $this->service->reverseForDelivery(['id' => 'd-1', 'administrationId' => 'adm-1']);

		self::assertSame(['reversed' => 2, 'failed' => 0], $result);
		self::assertSame([['sm-1', 'cancel'], ['sm-obj', 'cancel']], $engine->calls);

	}//end testReverseCancelsOnlyPostedMovesOfTheDelivery()

	/**
	 * Without a TransitionEngine the cancel is skipped and counted failed.
	 *
	 * @return void
	 */
	public function testReverseWithoutEngineCountsFailure(): void {
		$this->wireEngine(null);
		$this->store->rows['StockMove'] = [
			['id' => 'sm-1', 'lifecycleState' => 'posted', 'referenceDocumentUri' => 'shillinq://delivery/d-1#line-0'],
		];
		$this->logger->expects(self::once())->method('warning')->with(
			'SalesDispatchStockIssueService: OR TransitionEngine unavailable — StockMove transition "cancel" SKIPPED.',
			['stockMoveId' => 'sm-1']
		);

		self::assertSame(['reversed' => 0, 'failed' => 1], $this->service->reverseForDelivery(['id' => 'd-1', 'administrationId' => 'adm-1']));

	}//end testReverseWithoutEngineCountsFailure()

	/**
	 * An engine without transition() is reported and counted failed.
	 *
	 * @return void
	 */
	public function testReverseWithEngineMissingTransitionCountsFailure(): void {
		$this->wireEngine(new \stdClass());
		$this->store->rows['StockMove'] = [
			['id' => 'sm-1', 'lifecycleState' => 'posted', 'referenceDocumentUri' => 'shillinq://delivery/d-1#line-0'],
		];
		$this->logger->expects(self::once())->method('warning')->with(
			'SalesDispatchStockIssueService: OR TransitionEngine present but transition() missing.',
			['stockMoveId' => 'sm-1']
		);

		self::assertSame(['reversed' => 0, 'failed' => 1], $this->service->reverseForDelivery(['id' => 'd-1', 'administrationId' => 'adm-1']));

	}//end testReverseWithEngineMissingTransitionCountsFailure()

	/**
	 * A throwing transition is logged as an error and counted failed.
	 *
	 * @return void
	 */
	public function testReverseWithThrowingEngineCountsFailure(): void {
		$this->wireEngine($this->recordingEngine(throw: true));
		$this->store->rows['StockMove'] = [
			['id' => 'sm-1', 'lifecycleState' => 'posted', 'referenceDocumentUri' => 'shillinq://delivery/d-1#line-0'],
		];
		$this->logger->expects(self::once())->method('error')->with(
			'SalesDispatchStockIssueService: StockMove transition failed',
			['stockMoveId' => 'sm-1', 'action' => 'cancel', 'exception' => 'engine boom']
		);

		self::assertSame(['reversed' => 0, 'failed' => 1], $this->service->reverseForDelivery(['id' => 'd-1', 'administrationId' => 'adm-1']));

	}//end testReverseWithThrowingEngineCountsFailure()

	/**
	 * A failing StockMove lookup reverses nothing and logs an error.
	 *
	 * @return void
	 */
	public function testReverseLookupFailureReversesNothing(): void {
		$this->store->throwOn['StockMove'] = true;
		$this->logger->expects(self::once())->method('error')->with(
			'SalesDispatchStockIssueService: issuedMovesForDelivery failed',
			['deliveryId' => 'd-1', 'exception' => 'StockMove down']
		);

		self::assertSame(['reversed' => 0, 'failed' => 0], $this->service->reverseForDelivery(['id' => 'd-1', 'administrationId' => 'adm-1']));

	}//end testReverseLookupFailureReversesNothing()

	/**
	 * Failing idempotency and lot lookups are fail-soft: the line still
	 * issues from the header warehouse, posted through the engine.
	 *
	 * @return void
	 */
	public function testIssueSurvivesFailingIdempotencyAndLotLookups(): void {
		$engine = $this->recordingEngine();
		$this->wireEngine($engine);
		$this->store->throwOn['StockMove'] = true;
		$this->store->throwOn['InventoryLot'] = true;
		$this->store->rows['InventoryStock'] = [
			['productSku' => 'sku-a', 'productId' => 'p-a', 'locationCode' => 'loc-1', 'quantityOnHand' => 4],
		];
		$debug = [];
		$this->logger->method('debug')->willReturnCallback(
			static function (string $message) use (&$debug): void {
				$debug[] = $message;
			}
		);

		$result = $this->service->issueForDelivery(
			[
				'id' => 'd-1',
				'administrationId' => 'adm-1',
				'sourceLocationId' => 'hdr-loc',
				'lines' => [['productReference' => 'sku-a', 'quantityShipped' => 1]],
			]
		);

		self::assertSame(1, $result['issued']);
		self::assertSame('hdr-loc', $this->store->saved[0]['sourceLocationId']);
		self::assertSame([['sm-1', 'post']], $engine->calls);
		self::assertSame(
			[
				'SalesDispatchStockIssueService: alreadyIssued check failed; proceeding',
				'SalesDispatchStockIssueService: inventoryLotRows lookup failed',
				'SalesDispatchStockIssueService: inventoryLotRows lookup failed',
			],
			$debug
		);

	}//end testIssueSurvivesFailingIdempotencyAndLotLookups()

	/**
	 * A failing stock lookup treats the line as not stock-tracked.
	 *
	 * @return void
	 */
	public function testIssueSkipsLineWhenStockLookupFails(): void {
		$this->store->throwOn['InventoryStock'] = true;
		$this->logger->expects(self::once())->method('debug')->with(
			'SalesDispatchStockIssueService: inventoryStockRows lookup failed',
			['sku' => 'sku-a', 'exception' => 'InventoryStock down']
		);

		$result = $this->service->issueForDelivery(
			['id' => 'd-1', 'administrationId' => 'adm-1', 'lines' => [['productReference' => 'sku-a', 'quantityShipped' => 1]]]
		);

		self::assertSame([0, 1], [$result['issued'], $result['skipped']]);
		self::assertSame([], $this->store->saved);

	}//end testIssueSkipsLineWhenStockLookupFails()

	/**
	 * Stock rows given as getObject() entities or unusable values are
	 * normalised; an unusable row contributes nothing.
	 *
	 * @return void
	 */
	public function testStockRowsAreNormalisedFromEntities(): void {
		$this->wireEngine($this->recordingEngine());
		$entity = new class {
			/**
			 * Object payload.
			 *
			 * @return array<string,mixed>
			 */
			public function getObject(): array {
				return ['productSku' => 'sku-a', 'locationCode' => 'loc-e', 'quantityOnHand' => 3];
			}
		};
		$badJson = new class implements \JsonSerializable {
			/**
			 * Non-array serialisation.
			 *
			 * @return string
			 */
			public function jsonSerialize(): string {
				return 'x';
			}
		};
		$this->store->rows['InventoryStock'] = [$badJson, $entity];

		$result = $this->service->issueForDelivery(
			['id' => 'd-1', 'administrationId' => 'adm-1', 'lines' => [['productReference' => 'sku-a', 'quantityShipped' => 1]]]
		);

		self::assertSame(1, $result['issued']);
		self::assertSame('loc-e', $this->store->saved[0]['sourceLocationId']);

	}//end testStockRowsAreNormalisedFromEntities()
}//end class
