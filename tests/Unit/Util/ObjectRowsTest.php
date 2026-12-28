<?php

/**
 * Unit tests for ObjectRows and the readers that now go through it.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Util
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

namespace OCA\Shillinq\Tests\Unit\Util;

use ArrayIterator;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Shillinq\Lifecycle\APGuard;
use OCA\Shillinq\Lifecycle\BudgetOverrunGuard;
use OCA\Shillinq\Lifecycle\ConsolidationGuard;
use OCA\Shillinq\Lifecycle\DunningGuard;
use OCA\Shillinq\Service\BegrotingswijzigingStacker;
use OCA\Shillinq\Service\RecordStoreLog;
use OCA\Shillinq\Service\RegisterBinding;
use OCA\Shillinq\Service\SchemaRecordStore;
use OCA\Shillinq\Service\VsoLockingValidator;
use OCA\Shillinq\Tests\Unit\Service\Support\DuckObjectServiceAdapter;
use OCA\Shillinq\Tests\Unit\Service\Support\ObjectEntityStub;
use OCA\Shillinq\Util\ObjectRows;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use ReflectionMethod;

/**
 * OpenRegister's findAll() answers ObjectEntity rows. These tests feed entity
 * rows to the helper and to readers that used to index them as arrays or drop
 * them, and assert the payloads come through.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
final class ObjectRowsTest extends TestCase {

	/**
	 * A mixed list keeps its order and drops what is neither an array nor an
	 * entity; an iterator reads the same, anything else as no rows.
	 *
	 * @return void
	 */
	public function testAllReadsEveryShape(): void {
		$rows = [new ObjectEntityStub(['id' => '1']), 'junk', ['id' => '2'], 3, new ObjectEntityStub(['id' => '3'])];
		$want = [['id' => '1'], ['id' => '2'], ['id' => '3']];

		self::assertSame($want, ObjectRows::all($rows));
		self::assertSame($want, ObjectRows::all(new ArrayIterator($rows)));
		self::assertSame([], ObjectRows::all(null));
		self::assertSame([], ObjectRows::all('nope'));
		self::assertSame([], ObjectRows::all([]));

	}//end testAllReadsEveryShape()

	/**
	 * SchemaRecordStore kept only array rows, so every entity row was lost and
	 * findAll()/findOne() answered nothing.
	 *
	 * @return void
	 */
	public function testSchemaRecordStoreKeepsEntityRows(): void {
		$objectService = $this->objectService(rows: [new ObjectEntityStub(['id' => 'po-1', 'total' => 100]), ['id' => 'po-2', 'total' => 50]]);
		$store = new SchemaRecordStore(
			binding: new RegisterBinding(objectService: $objectService, appConfig: $this->appConfig()),
			log: new RecordStoreLog(logger: $this->createMock(LoggerInterface::class), source: 'test')
		);

		self::assertSame([['id' => 'po-1', 'total' => 100], ['id' => 'po-2', 'total' => 50]], $store->findAll(schema: 'PurchaseOrder', filters: []));
		self::assertSame(['id' => 'po-1', 'total' => 100], $store->findOne(schema: 'PurchaseOrder', filters: []));

	}//end testSchemaRecordStoreKeepsEntityRows()

	/**
	 * The shared guard object lookup resolves a stored entity instead of reading
	 * it as absent (which made every guard on it fail closed).
	 *
	 * @return void
	 */
	public function testGuardLookupResolvesAnEntity(): void {
		$guard = new DunningGuard(
			appConfig: $this->appConfig(),
			logger: $this->createMock(LoggerInterface::class),
			objectService: $this->objectService(rows: [new ObjectEntityStub(['id' => 'inv-1', 'status' => 'open'])])
		);
		$method = new ReflectionMethod($guard, 'resolveObject');
		$method->setAccessible(true);

		self::assertSame(['id' => 'inv-1', 'status' => 'open'], $method->invoke($guard, 'ARInvoice', 'inv-1', null));

	}//end testGuardLookupResolvesAnEntity()

	/**
	 * BudgetOverrunGuard dropped entity GL lines, so prior postings counted as
	 * 0 and a posting over the authorised budget was allowed.
	 *
	 * @return void
	 */
	public function testBudgetOverrunCountsEntityPostings(): void {
		$rows = [
			'BudgetTaskField' => [new ObjectEntityStub(['taskFieldCode' => '1.2', 'revenue' => 0.0, 'expenses' => 500.0])],
			'Begrotingswijziging' => [],
			'GLLine' => [new ObjectEntityStub(['taskFieldCode' => '1.2', 'side' => 'debit', 'amount' => 450.0])],
		];
		$store = new class($rows) {
			/**
			 * The schema setSchema() selected.
			 *
			 * @var string
			 */
			private string $schema = '';

			/**
			 * Rows per schema.
			 *
			 * @param array<string,array<int,mixed>> $rows Rows per schema.
			 */
			public function __construct(private array $rows) {
			}//end __construct()

			/**
			 * Fluent register setter.
			 *
			 * @param string $register Unused.
			 *
			 * @return static
			 */
			public function setRegister(string $register): static {
				return $this;
			}//end setRegister()

			/**
			 * Fluent schema setter.
			 *
			 * @param string $schema The schema.
			 *
			 * @return static
			 */
			public function setSchema(string $schema): static {
				$this->schema = $schema;
				return $this;
			}//end setSchema()

			/**
			 * The selected schema's rows.
			 *
			 * @param array<string,mixed> $params Unused.
			 *
			 * @return array<int,mixed>
			 */
			public function findAll(array $params = []): array {
				return ($this->rows[$this->schema] ?? []);
			}//end findAll()
		};
		$guard = new BudgetOverrunGuard(
			objectService: new DuckObjectServiceAdapter($store),
			stacker: new BegrotingswijzigingStacker(),
			appConfig: $this->appConfig(),
			logger: $this->createMock(LoggerInterface::class)
		);

		// Authorised 500, already 450 posted: 100 more is over, 50 fits.
		self::assertFalse($guard->canPost(budgetId: 'pb-1', taskFieldCode: '1.2', attempted: 100.0));
		self::assertTrue($guard->canPost(budgetId: 'pb-1', taskFieldCode: '1.2', attempted: 50.0));

	}//end testBudgetOverrunCountsEntityPostings()

	/**
	 * ConsolidationGuard refused to close any period: the first entity entry
	 * was "not an array", so every close was denied.
	 *
	 * @return void
	 */
	public function testConsolidationClosesOnApprovedEntityEntries(): void {
		$approved = [
			new ObjectEntityStub(['id' => 'e1', 'reviewStatus' => 'approved']),
			new ObjectEntityStub(['id' => 'e2', 'reviewStatus' => 'approved']),
		];
		$guard = new ConsolidationGuard(
			appConfig: $this->appConfig(),
			logger: $this->createMock(LoggerInterface::class),
			objectService: $this->objectService(rows: $approved)
		);
		self::assertTrue($guard->canClosePeriod(periodId: 'cp-1'));

		$pending = [
			new ObjectEntityStub(['id' => 'e1', 'reviewStatus' => 'approved']),
			new ObjectEntityStub(['id' => 'e2', 'reviewStatus' => 'pending']),
		];
		$guard = new ConsolidationGuard(
			appConfig: $this->appConfig(),
			logger: $this->createMock(LoggerInterface::class),
			objectService: $this->objectService(rows: $pending)
		);
		self::assertFalse($guard->canClosePeriod(periodId: 'cp-1'));

	}//end testConsolidationClosesOnApprovedEntityEntries()

	/**
	 * VsoLockingValidator read a VSO-locked year as unlocked when the locked
	 * attribution came back as an entity.
	 *
	 * @return void
	 */
	public function testVsoLockSeesAnEntityRow(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($this->objectService(rows: [new ObjectEntityStub(['id' => 'a1', 'vso_locked' => true])]));
		$validator = new VsoLockingValidator(container: $container, appConfig: $this->appConfig(), logger: $this->createMock(LoggerInterface::class));

		self::assertTrue($validator->isYearLocked(administrationId: 'adm-1', financialYear: 2026));

	}//end testVsoLockSeesAnEntityRow()

	/**
	 * APGuard read its own invoice back as an entity, indexed it as an array,
	 * threw and failed closed: every vendor invoice receive answered "a vendor
	 * invoice with this invoice number already exists".
	 *
	 * @return void
	 */
	public function testVendorInvoiceNumberCheckReadsEntityRows(): void {
		$invoice = ['id' => 'ap-1', 'invoiceNumber' => 'TANK-70', 'vendorId' => 'v-1', 'administrationId' => 'adm-1'];

		$guard = new APGuard(objectService: $this->objectService(rows: [new ObjectEntityStub($invoice)]), appConfig: $this->appConfig(), logger: $this->createMock(LoggerInterface::class));
		self::assertTrue($guard->isInvoiceNumberUnique($invoice), 'the invoice itself is no duplicate');

		$other = new ObjectEntityStub(['id' => 'ap-2'] + $invoice);
		$guard = new APGuard(objectService: $this->objectService(rows: [new ObjectEntityStub($invoice), $other]), appConfig: $this->appConfig(), logger: $this->createMock(LoggerInterface::class));
		self::assertFalse($guard->isInvoiceNumberUnique($invoice), 'another invoice with the number is');

	}//end testVendorInvoiceNumberCheckReadsEntityRows()

	/**
	 * A row reads as its payload through jsonSerialize(), then getObject().
	 *
	 * @return void
	 */
	public function testPayloadReadsEveryRowShape(): void {
		$this->assertSame(['a' => 1], ObjectRows::payload(['a' => 1]));
		$this->assertSame(['b' => 2], ObjectRows::payload(new ArrayObjectJson(['b' => 2])));
		$this->assertSame(['c' => 3], ObjectRows::payload(new ObjectGetter(['c' => 3])));
		$this->assertSame([], ObjectRows::payload(new ObjectGetter('not an array')));
		$this->assertNull(ObjectRows::payload('text'));
		$this->assertNull(ObjectRows::payload(new \stdClass()));

	}//end testPayloadReadsEveryRowShape()

	/**
	 * An object service whose findAll() answers the given rows.
	 *
	 * @param array<int,mixed> $rows The rows.
	 *
	 * @return ObjectServiceInterface
	 */
	private function objectService(array $rows): ObjectServiceInterface {
		$objectService = $this->createMock(ObjectServiceInterface::class);
		$objectService->method('setRegister')->willReturnSelf();
		$objectService->method('setSchema')->willReturnSelf();
		$objectService->method('findAll')->willReturn($rows);

		return $objectService;

	}//end objectService()

	/**
	 * App config naming the `shillinq` register.
	 *
	 * @return IAppConfig
	 */
	private function appConfig(): IAppConfig {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn('shillinq');

		return $appConfig;

	}//end appConfig()
}//end class

/**
 * A row that serialises to its payload.
 */
final class ArrayObjectJson implements \JsonSerializable {

	/**
	 * @param array<string,mixed> $data The payload.
	 */
	public function __construct(private array $data) {
	}//end __construct()

	/**
	 * @return array<string,mixed>
	 */
	public function jsonSerialize(): array {
		return $this->data;
	}//end jsonSerialize()
}//end class

/**
 * A row that hands out its payload through getObject().
 */
final class ObjectGetter {

	/**
	 * @param mixed $data The payload.
	 */
	public function __construct(private mixed $data) {
	}//end __construct()

	/**
	 * @return mixed
	 */
	public function getObject(): mixed {
		return $this->data;
	}//end getObject()
}//end class
