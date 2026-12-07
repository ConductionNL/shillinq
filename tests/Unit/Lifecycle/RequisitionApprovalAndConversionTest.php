<?php

/**
 * Unit tests for the requisition approve and convert guards on OpenRegister's real row shape.
 *
 * OpenRegister's ObjectService::findAll() hands back ObjectEntity rows. The
 * budget lookup returned such a row where an array was declared, threw, and
 * failed closed, so no requisition could be approved; the convertToPO guard was
 * handed the incoming data (already `converted`) and refused every conversion.
 * These tests feed the guards entity rows, the way a live instance does.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Lifecycle;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Lifecycle\LifecycleGuardContext;
use OCA\Shillinq\Lifecycle\BudgetBlocker;
use OCA\Shillinq\Lifecycle\MandateEnforcer;
use OCA\Shillinq\Lifecycle\RecordQuery;
use OCA\Shillinq\Lifecycle\RegisterRecordFinder;
use OCA\Shillinq\Lifecycle\RequisitionConversionGuard;
use OCA\Shillinq\Lifecycle\RequisitionConversionTransitionGuard;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * @covers \OCA\Shillinq\Lifecycle\RegisterRecordFinder
 * @covers \OCA\Shillinq\Lifecycle\RequisitionConversionGuard
 * @covers \OCA\Shillinq\Lifecycle\RequisitionConversionTransitionGuard
 * @covers \OCA\Shillinq\Lifecycle\BudgetBlocker
 */
class RequisitionApprovalAndConversionTest extends TestCase {

	/**
	 * A container whose ObjectService answers findAll() with entity rows per schema.
	 *
	 * @param array<string, list<array<string,mixed>>> $rowsBySchema Payloads per schema.
	 *
	 * @return ContainerInterface
	 */
	private function container(array $rowsBySchema): ContainerInterface {
		$objectService = new class($rowsBySchema) {
			private string $schema = '';

			/**
			 * @param array<string, list<array<string,mixed>>> $rowsBySchema Payloads per schema.
			 */
			public function __construct(private readonly array $rowsBySchema) {
			}

			public function setRegister(string $register): static {
				return $this;
			}

			public function setSchema(string $schema): static {
				$this->schema = $schema;
				return $this;
			}

			/**
			 * @param array<string,mixed> $params Query parameters.
			 *
			 * @return list<ObjectEntity>
			 */
			public function findAll(array $params = []): array {
				$rows = [];
				foreach ($this->rowsBySchema[$this->schema] ?? [] as $payload) {
					foreach (($params['filters'] ?? []) as $key => $value) {
						if (($payload[$key] ?? null) !== $value) {
							continue 2;
						}
					}

					$rows[] = (new ObjectEntity())->setObject($payload);
				}

				return $rows;
			}
		};

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($objectService);
		return $container;
	}//end container()

	/**
	 * An app config that names the shillinq register.
	 *
	 * @return IAppConfig
	 */
	private function appConfig(): IAppConfig {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn('shillinq');
		return $appConfig;
	}//end appConfig()

	/**
	 * The conversion guard over the given stored requisitions.
	 *
	 * @param list<array<string,mixed>> $requisitions Stored requisitions.
	 *
	 * @return RequisitionConversionGuard
	 */
	private function conversionGuard(array $requisitions): RequisitionConversionGuard {
		return new RequisitionConversionGuard(
			container: $this->container(rowsBySchema: ['Requisition' => $requisitions]),
			appConfig: $this->appConfig(),
			logger: $this->createMock(LoggerInterface::class),
		);
	}//end conversionGuard()

	/**
	 * The transition context: incoming data says `converted`, the stored requisition has $storedStatus.
	 *
	 * @param string $storedStatus The stored statusCode.
	 *
	 * @return LifecycleGuardContext
	 */
	private function convertContext(string $storedStatus): LifecycleGuardContext {
		$stored = (new ObjectEntity())->setObject(['statusCode' => $storedStatus, 'administrationId' => 'adm-1']);
		$stored->setUuid('req-1');

		return new LifecycleGuardContext(
			object: ['id' => 'req-1', 'statusCode' => 'converted', 'administrationId' => 'adm-1'],
			stored: $stored,
			action: 'convertToPO',
			userId: 'admin',
		);
	}//end convertContext()

	/**
	 * records() reads entity rows as their payload arrays, and first() returns the first payload.
	 *
	 * @return void
	 */
	public function testRecordFinderReadsEntityRowsAsArrays(): void {
		$finder = new RegisterRecordFinder(
			container: $this->container(rowsBySchema: ['CommitmentBudget' => [['programmeCode' => 'P1'], ['programmeCode' => 'P2']]]),
			appConfig: $this->appConfig(),
		);

		$records = $finder->records(schema: 'CommitmentBudget', query: new RecordQuery(filters: []));

		self::assertSame([['programmeCode' => 'P1'], ['programmeCode' => 'P2']], $records);
		self::assertSame(['programmeCode' => 'P1'], $finder->first(records: $records));
	}//end testRecordFinderReadsEntityRowsAsArrays()

	/**
	 * A requisition within a budget stored as an entity row may be approved; over it, it may not.
	 *
	 * @return void
	 */
	public function testBudgetBlockerReadsAnEntityBudget(): void {
		$container = $this->container(
			rowsBySchema: [
				'CommitmentBudget' => [[
					'administrationId' => 'adm-1',
					'programmeCode' => 'P1',
					'financialYear' => 2026,
					'authorised_amount' => 100000,
					'realised_amount' => 0,
					'outstanding_commitments' => 0,
				]],
			]
		);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::never())->method('error');
		$blocker = new BudgetBlocker(
			container: $container,
			appConfig: $this->appConfig(),
			logger: $logger,
			mandate: new MandateEnforcer(container: $container, appConfig: $this->appConfig(), logger: $logger),
		);
		$requisition = ['administrationId' => 'adm-1', 'programme' => 'P1', 'financialYear' => 2026, 'statusCode' => 'approved'];

		self::assertTrue($blocker->canCommit(commitmentNumber: 'req-1', object: $requisition + ['total_amount_excl_vat' => 90100]));
		self::assertFalse($blocker->canCommit(commitmentNumber: 'req-2', object: $requisition + ['total_amount_excl_vat' => 100001]));
	}//end testBudgetBlockerReadsAnEntityBudget()

	/**
	 * The conversion guard finds a stored requisition by id among entity rows.
	 *
	 * @return void
	 */
	public function testConversionGuardLooksUpAnEntityRequisition(): void {
		$guard = $this->conversionGuard(requisitions: [['id' => 'req-1', 'statusCode' => 'approved'], ['id' => 'req-2', 'statusCode' => 'submitted']]);

		self::assertTrue($guard->canConvert(requisitionId: 'req-1'));
		self::assertFalse($guard->canConvert(requisitionId: 'req-2'));
		self::assertFalse($guard->canConvert(requisitionId: 'req-unknown'));
	}//end testConversionGuardLooksUpAnEntityRequisition()

	/**
	 * convertToPO is allowed while the STORED requisition is approved, though the incoming data says converted.
	 *
	 * @return void
	 */
	public function testTransitionGuardJudgesTheStoredRequisition(): void {
		$guard = new RequisitionConversionTransitionGuard(guard: $this->conversionGuard(requisitions: []));

		self::assertTrue($guard->checkTransition(context: $this->convertContext(storedStatus: 'approved'))->isAllowed());

		$refused = $guard->checkTransition(context: $this->convertContext(storedStatus: 'submitted'));
		self::assertFalse($refused->isAllowed());
		self::assertSame('Only an approved requisition can be converted to a purchase order.', $refused->getMessage());
	}//end testTransitionGuardJudgesTheStoredRequisition()

	/**
	 * Without the stored object the guard reads the requisition from the register by id.
	 *
	 * @return void
	 */
	public function testTransitionGuardWithoutStoredObjectReadsTheRegister(): void {
		$guard = new RequisitionConversionTransitionGuard(
			guard: $this->conversionGuard(requisitions: [['id' => 'req-1', 'statusCode' => 'approved'], ['id' => 'req-2', 'statusCode' => 'converted']])
		);

		self::assertTrue($guard->check(object: ['id' => 'req-1', 'statusCode' => 'converted'], action: 'convertToPO', userId: 'admin')->isAllowed());
		self::assertFalse($guard->check(object: ['id' => 'req-2', 'statusCode' => 'converted'], action: 'convertToPO', userId: 'admin')->isAllowed());
		self::assertFalse($guard->check(object: ['statusCode' => 'converted'], action: 'convertToPO', userId: 'admin')->isAllowed());
	}//end testTransitionGuardWithoutStoredObjectReadsTheRegister()
}//end class
