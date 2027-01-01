<?php

/**
 * Unit tests for CommitmentMaterialisationService.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service\Commitment
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bookkeeping-verplichtingenadministratie/spec.md#req-vpl-010
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service\Commitment;

use OCA\Shillinq\Lifecycle\BudgetBlocker;
use OCA\Shillinq\Lifecycle\MandateEnforcer;
use OCA\Shillinq\Service\Commitment\CommitmentMaterialisationService;
use OCA\Shillinq\Kernel\Exception\InsufficientCommitmentBudgetException;
use OCA\Shillinq\Tests\Unit\Service\Support\DuckObjectServiceAdapter;
use OCA\Shillinq\Tests\Support\BacksObjectService;
use OCP\EventDispatcher\GenericEvent;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Tests for CommitmentMaterialisationService per REQ-VPL-010/011/012.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
class CommitmentMaterialisationServiceTest extends TestCase {
	use BacksObjectService;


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
	 * Mock IEventDispatcher.
	 *
	 * @var IEventDispatcher&MockObject
	 */
	private IEventDispatcher&MockObject $dispatcher;

	/**
	 * The in-memory ObjectService stub instance used by the current test.
	 *
	 * @var object
	 */
	private object $objectServiceStub;

	/**
	 * Set up test fixtures.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->appConfig = $this->createMock(IAppConfig::class);
		$this->appConfig->method('getValueString')->willReturn('shillinq');

		$this->logger = $this->createMock(LoggerInterface::class);
		$this->dispatcher = $this->createMock(IEventDispatcher::class);
		$this->container = $this->createMock(ContainerInterface::class);

	}//end setUp()

	/**
	 * Build the service under test, wired to a fresh in-memory ObjectService
	 * stub seeded with the given records.
	 *
	 * @param array<string, array<int, array<string, mixed>>> $recordsBySchema Seed records by schema.
	 *
	 * @return CommitmentMaterialisationService
	 */
	private function buildService(array $recordsBySchema): CommitmentMaterialisationService {
		$this->objectServiceStub = $this->buildObjectServiceStub(recordsBySchema: $recordsBySchema);
		$this->container->method('get')->willReturn($this->objectServiceStub);

		$mandate = new MandateEnforcer(objectService: $this->objectServiceBackedBy($this->container), appConfig: $this->appConfig, logger: $this->logger);
		$budget = new BudgetBlocker(objectService: $this->objectServiceBackedBy($this->container), appConfig: $this->appConfig, logger: $this->logger, mandate: $mandate);

		return new CommitmentMaterialisationService(
			appConfig: $this->appConfig,
			mandate: $mandate,
			budget: $budget,
			dispatcher: $this->dispatcher,
			logger: $this->logger,
			objectService: new DuckObjectServiceAdapter($this->objectServiceStub),
		);

	}//end buildService()

	/**
	 * Build a filter-aware, save-recording ObjectService stub.
	 *
	 * @param array<string, array<int, array<string, mixed>>> $recordsBySchema Records by schema.
	 *
	 * @return object
	 */
	private function buildObjectServiceStub(array $recordsBySchema): object {
		return new class($recordsBySchema) {
			/**
			 * Map of schema name → record arrays (seed + saved).
			 *
			 * @var array<string, array<int, array<string, mixed>>>
			 */
			public array $recordsBySchema;

			/**
			 * Every saveObject() call, in order, as [schema, object].
			 *
			 * @var array<int, array{0: string, 1: array<string,mixed>}>
			 */
			public array $saved = [];

			/**
			 * Currently active schema name.
			 *
			 * @var string
			 */
			private string $currentSchema = '';

			/**
			 * Constructor.
			 *
			 * @param array<string, array<int, array<string, mixed>>> $recordsBySchema Records by schema.
			 */
			public function __construct(array $recordsBySchema) {
				$this->recordsBySchema = $recordsBySchema;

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
			 * @param string $schema Schema name.
			 *
			 * @return static
			 */
			public function setSchema(string $schema): static {
				$this->currentSchema = $schema;
				return $this;
			}//end setSchema()

			/**
			 * Return stubbed records matching the exact-match filters.
			 *
			 * @param array<string, mixed> $params Query parameters.
			 *
			 * @return array<int, array<string, mixed>>
			 */
			public function findAll(array $params = []): array {
				$records = ($this->recordsBySchema[$this->currentSchema] ?? []);
				$filters = ($params['filters'] ?? []);

				return array_values(
					array_filter(
						$records,
						static function (array $record) use ($filters): bool {
							foreach ($filters as $key => $value) {
								if (($record[$key] ?? null) !== $value) {
									return false;
								}
							}

							return true;
						}
					)
				);

			}//end findAll()

			/**
			 * Record a write on the active schema and echo it back.
			 *
			 * @param array<string, mixed> $object Object body.
			 *
			 * @return array<string, mixed>
			 */
			public function saveObject(array $object): array {
				$this->saved[] = [$this->currentSchema, $object];
				$this->recordsBySchema[$this->currentSchema][] = $object;
				return $object;
			}//end saveObject()
		};

	}//end buildObjectServiceStub()

	/**
	 * A Budget row scoped by kostenplaats (used to resolve programma).
	 *
	 * @param array<string,mixed> $overrides Field overrides.
	 *
	 * @return array<string,mixed>
	 */
	private function budget(array $overrides = []): array {
		return array_merge(
			[
				'administrationId' => 'adm-1',
				'programmeCode' => '5.1',
				'costCentre' => 'FAC-2026',
				'financialYear' => 2026,
				'authorised_amount' => 50000000,
				'realised_amount' => 20000000,
				'outstanding_commitments' => 0,
			],
			$overrides
		);

	}//end budget()

	/**
	 * A minimal approved PurchaseOrder payload.
	 *
	 * @param array<string,mixed> $overrides Field overrides.
	 *
	 * @return array<string,mixed>
	 */
	private function purchaseOrder(array $overrides = []): array {
		return array_merge(
			[
				'id' => 'po-uuid-1',
				'poNumber' => 'PO-2026-0207',
				'administrationId' => 'adm-1',
				'costCenter' => 'FAC-2026',
				'supplierId' => 'vendor-1',
				'expectedDeliveryDate' => '2026-05-01',
				'statusCode' => 'approved',
			],
			$overrides
		);

	}//end purchaseOrder()

	/**
	 * A PurchaseOrderLine for the demo PO.
	 *
	 * @param array<string,mixed> $overrides Field overrides.
	 *
	 * @return array<string,mixed>
	 */
	private function purchaseOrderLine(array $overrides = []): array {
		return array_merge(
			[
				'poId' => 'po-uuid-1',
				'administrationId' => 'adm-1',
				'lineNumber' => 1,
				'costCenter' => 'FAC-2026',
				'glAccount' => '4400',
				'expectedDeliveryDate' => '2026-05-01',
				'lineTotal' => 7500000,
			],
			$overrides
		);

	}//end purchaseOrderLine()

	/**
	 * REQ-VPL-010: an approved PO with sufficient budget materialises a
	 * Commitment + regel and reserves budget via the existing guards.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bookkeeping-verplichtingenadministratie/spec.md#scenario-po-approval-materialises-a-commitment-and-reserves-budget
	 */
	public function testPurchaseOrderApprovalMaterialisesCommitment(): void {
		$service = $this->buildService(
			[
				'Commitment' => [],
				'CommitmentLine' => [],
				'CommitmentBudget' => [$this->budget()],
				'SpendingMandate' => [
					[
						'administrationId' => 'adm-1',
						'mandateCode' => 'M-INKOOP-50K',
						'maximumAmount' => 10000000,
						'kind_commitment' => ['purchase_order'],
						'is_override' => false,
						'valid_from' => '2020-01-01',
						'valid_to' => '2999-12-31',
					],
				],
				'PurchaseOrderLine' => [$this->purchaseOrderLine()],
			]
		);

		$this->dispatcher->expects(self::once())->method('dispatch');

		$result = $service->materialiseFromPurchaseOrder(purchaseOrder: $this->purchaseOrder());

		self::assertNotNull($result);
		self::assertSame('PO-2026-0207', $result['sourceReference']);
		self::assertSame('committed', $result['status']);
		self::assertSame(7500000, $result['total_amount_excl_vat']);

		$ruleSaves = array_values(array_filter($this->objectServiceStub->saved, static fn ($s) => $s[0] === 'CommitmentLine'));
		self::assertCount(1, $ruleSaves);
		self::assertSame('5.1', $ruleSaves[0][1]['programme']);
		self::assertSame(2026, $ruleSaves[0][1]['financialYear']);
		self::assertSame(7500000, $ruleSaves[0][1]['amount_excl_vat']);

	}//end testPurchaseOrderApprovalMaterialisesCommitment()

	/**
	 * A commitment materialised from an approved order triggers the rechtmatigheid
	 * toetsing at once, for the same source reference as the order.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bookkeeping-verplichtingenadministratie/spec.md#scenario-toetsing-fires-on-a-system-materialised-commitment
	 */
	public function testMaterialisationTriggersTheToetsingForTheOrdersSourceReference(): void {
		$service = $this->buildService(
			[
				'Commitment' => [],
				'CommitmentLine' => [],
				'CommitmentBudget' => [$this->budget()],
				'SpendingMandate' => [
					[
						'administrationId' => 'adm-1',
						'mandateCode' => 'M-INKOOP-50K',
						'maximumAmount' => 10000000,
						'kind_commitment' => ['purchase_order'],
						'is_override' => false,
						'valid_from' => '2020-01-01',
						'valid_to' => '2999-12-31',
					],
				],
				'PurchaseOrderLine' => [$this->purchaseOrderLine()],
			]
		);

		$dispatched = [];
		$this->dispatcher->method('dispatch')->willReturnCallback(
			static function (string $name, GenericEvent $event) use (&$dispatched): void {
				$dispatched[] = [$name, $event->getArguments()];
			}
		);

		$service->materialiseFromPurchaseOrder(purchaseOrder: $this->purchaseOrder());

		self::assertCount(expectedCount: 1, haystack: $dispatched);
		self::assertSame(expected: CommitmentMaterialisationService::EVENT_COMMITMENT_CREATED, actual: $dispatched[0][0]);
		self::assertSame(expected: 'PO-2026-0207', actual: $dispatched[0][1]['sourceReference']);
		self::assertSame(expected: 'adm-1', actual: $dispatched[0][1]['administrationId']);

	}//end testMaterialisationTriggersTheToetsingForTheOrdersSourceReference()

	/**
	 * REQ-VPL-010: materialisation is idempotent — a repeated approval for
	 * the same bronReferentie does not create a duplicate.
	 *
	 * @return void
	 */
	public function testMaterialisationIsIdempotent(): void {
		$existing = [
			'administrationId' => 'adm-1',
			'commitmentNumber' => 'PO-2026-0207',
			'sourceReference' => 'PO-2026-0207',
			'status' => 'committed',
		];

		$service = $this->buildService(
			[
				'Commitment' => [$existing],
				'CommitmentBudget' => [$this->budget()],
				'SpendingMandate' => [],
				'PurchaseOrderLine' => [$this->purchaseOrderLine()],
			]
		);

		$this->dispatcher->expects(self::never())->method('dispatch');

		$result = $service->materialiseFromPurchaseOrder(purchaseOrder: $this->purchaseOrder());

		self::assertSame($existing, $result);
		$commitmentSaves = array_filter($this->objectServiceStub->saved, static fn ($s) => $s[0] === 'Commitment');
		self::assertCount(0, $commitmentSaves);

	}//end testMaterialisationIsIdempotent()

	/**
	 * REQ-VPL-010: insufficient budget and no override-mandate denies the
	 * approval (fail-closed) rather than materialising an unfunded commitment.
	 *
	 * @return void
	 */
	public function testInsufficientBudgetBlocksPurchaseOrderApproval(): void {
		$tightBudget = $this->budget(['authorised_amount' => 8000000, 'realised_amount' => 7000000]);

		$service = $this->buildService(
			[
				'Commitment' => [],
				'CommitmentBudget' => [$tightBudget],
				'SpendingMandate' => [
					[
						'administrationId' => 'adm-1',
						'mandateCode' => 'M-DIRECTEUR-250K',
						// Ceiling comfortably covers the EUR 300.000 commitment amount
						// so the mandate-sufficiency check passes and the flow reaches
						// the budget check (this test is specifically about budget
						// denial, not mandate denial).
						'maximumAmount' => 100000000,
						'kind_commitment' => ['purchase_order'],
						'is_override' => false,
						'valid_from' => '2020-01-01',
						'valid_to' => '2999-12-31',
					],
				],
				// EUR 300.000 line, free room only EUR 10.000.
				'PurchaseOrderLine' => [$this->purchaseOrderLine(['lineTotal' => 30000000])],
			]
		);

		$this->expectException(InsufficientCommitmentBudgetException::class);

		try {
			$service->materialiseFromPurchaseOrder(purchaseOrder: $this->purchaseOrder());
		} finally {
			$commitmentSaves = array_filter($this->objectServiceStub->saved, static fn ($s) => $s[0] === 'Commitment');
			self::assertCount(0, $commitmentSaves, 'No Commitment must be persisted when budget denies');
		}

	}//end testInsufficientBudgetBlocksPurchaseOrderApproval()

	/**
	 * REQ-VPL-010 / REQ-VPL-012: a budget-exceeding PO materialises under an
	 * override-mandate, records the override reason, and raises a
	 * Rechtmatigheidsbevinding afwijking (REQ-RV-005 aggregation target).
	 *
	 * @return void
	 */
	public function testOverrideMandateMaterialisesAndRecordsAfwijking(): void {
		$tightBudget = $this->budget(['authorised_amount' => 8000000, 'realised_amount' => 7000000]);

		$service = $this->buildService(
			[
				'Commitment' => [],
				'CommitmentLine' => [],
				'Rechtmatigheidsbevinding' => [],
				'CommitmentBudget' => [$tightBudget],
				'SpendingMandate' => [
					[
						'administrationId' => 'adm-1',
						'mandateCode' => 'M-CFO-OVERRIDE',
						'maximumAmount' => 1000000000,
						'kind_commitment' => ['purchase_order'],
						'is_override' => true,
						'valid_from' => '2020-01-01',
						'valid_to' => '2999-12-31',
					],
				],
				'PurchaseOrderLine' => [$this->purchaseOrderLine(['lineTotal' => 30000000])],
			]
		);

		$result = $service->materialiseFromPurchaseOrder(purchaseOrder: $this->purchaseOrder());

		self::assertNotNull($result);
		self::assertSame('committed', $result['status']);
		self::assertNotEmpty($result['override_reason']);
		self::assertSame('M-CFO-OVERRIDE', $result['mandate_applied']);

		$bevindingSaves = array_values(array_filter($this->objectServiceStub->saved, static fn ($s) => $s[0] === 'Rechtmatigheidsbevinding'));
		self::assertCount(1, $bevindingSaves);
		self::assertSame('error', $bevindingSaves[0][1]['kind']);
		self::assertSame('begroting', $bevindingSaves[0][1]['criterium']);

	}//end testOverrideMandateMaterialisesAndRecordsAfwijking()

	/**
	 * REQ-VPL-002 parity: no sufficient mandate routes the auto-materialised
	 * commitment to in_approval without a budget check (mirrors the
	 * existing manual `indienen` semantics).
	 *
	 * @return void
	 */
	public function testNoSufficientMandateRoutesToInApproval(): void {
		$service = $this->buildService(
			[
				'Commitment' => [],
				'CommitmentLine' => [],
				'CommitmentBudget' => [],
				'SpendingMandate' => [],
				'PurchaseOrderLine' => [$this->purchaseOrderLine()],
			]
		);

		$result = $service->materialiseFromPurchaseOrder(purchaseOrder: $this->purchaseOrder());

		self::assertNotNull($result);
		self::assertSame('in_approval', $result['status']);

	}//end testNoSufficientMandateRoutesToInApproval()

	/**
	 * REQ-VPL-010: a multi-year framework PO (lines dated across boekjaren)
	 * materialises one regel per boekjaar, each reserving budget independently.
	 *
	 * @return void
	 */
	public function testMultiYearFrameworkMaterialisesOneRegelPerBoekjaar(): void {
		$budget2026 = $this->budget(['financialYear' => 2026, 'authorised_amount' => 20000000, 'realised_amount' => 0]);
		$budget2027 = $this->budget(['financialYear' => 2027, 'authorised_amount' => 20000000, 'realised_amount' => 0]);

		$mandate = [
			'administrationId' => 'adm-1',
			'mandateCode' => 'M-DIRECTEUR-250K',
			'maximumAmount' => 25000000,
			'kind_commitment' => ['purchase_order'],
			'is_override' => false,
			'valid_from' => '2020-01-01',
			'valid_to' => '2999-12-31',
		];

		$service = $this->buildService(
			[
				'Commitment' => [],
				'CommitmentLine' => [],
				'CommitmentBudget' => [$budget2026, $budget2027],
				'SpendingMandate' => [$mandate],
				'PurchaseOrderLine' => [
					$this->purchaseOrderLine(['lineNumber' => 1, 'expectedDeliveryDate' => '2026-03-01', 'lineTotal' => 10000000]),
					$this->purchaseOrderLine(['lineNumber' => 2, 'expectedDeliveryDate' => '2027-03-01', 'lineTotal' => 10000000]),
				],
			]
		);

		$result = $service->materialiseFromPurchaseOrder(purchaseOrder: $this->purchaseOrder(['poNumber' => 'PO-2026-0231']));

		self::assertNotNull($result);
		self::assertSame('committed', $result['status']);

		$ruleSaves = array_values(array_filter($this->objectServiceStub->saved, static fn ($s) => $s[0] === 'CommitmentLine'));
		self::assertCount(2, $ruleSaves);
		$boekjaren = array_map(static fn ($s) => $s[1]['financialYear'], $ruleSaves);
		sort($boekjaren);
		self::assertSame([2026, 2027], $boekjaren);

	}//end testMultiYearFrameworkMaterialisesOneRegelPerBoekjaar()

	/**
	 * Contract path is fail-soft: budget denial does not throw, just logs
	 * and returns null.
	 *
	 * @return void
	 */
	public function testContractActivationIsFailSoftOnBudgetDenial(): void {
		$tightBudget = $this->budget(['authorised_amount' => 1000000, 'realised_amount' => 900000]);

		$service = $this->buildService(
			[
				'Commitment' => [],
				'CommitmentBudget' => [$tightBudget],
				'SpendingMandate' => [
					[
						'administrationId' => 'adm-1',
						'mandateCode' => 'M-DIRECTEUR-250K',
						'maximumAmount' => 25000000,
						'kind_commitment' => ['leasing', 'other', 'lease_agreement'],
						'is_override' => false,
						'valid_from' => '2020-01-01',
						'valid_to' => '2999-12-31',
					],
				],
			]
		);

		$contract = [
			'id' => 'contract-uuid-1',
			'contractNumber' => 'C-2026-007',
			'administrationId' => 'adm-1',
			'costCenter' => 'FAC-2026',
			'contractType' => 'service',
			'totalContractValue' => 48000.0,
			'startDate' => '2026-01-01',
			'endDate' => '2026-12-31',
			'status' => 'active',
		];

		$result = $service->materialiseFromContract(contract: $contract);

		self::assertNull($result);
		$commitmentSaves = array_filter($this->objectServiceStub->saved, static fn ($s) => $s[0] === 'Commitment');
		self::assertCount(0, $commitmentSaves);

	}//end testContractActivationIsFailSoftOnBudgetDenial()

	/**
	 * A multi-year Contract splits its totalContractValue evenly per
	 * boekjaar (REQ-VPL-004 parity).
	 *
	 * @return void
	 */
	public function testContractSpanningYearsSplitsPerBoekjaar(): void {
		$budget2026 = $this->budget(['financialYear' => 2026, 'authorised_amount' => 5000000, 'realised_amount' => 0]);
		$budget2027 = $this->budget(['financialYear' => 2027, 'authorised_amount' => 5000000, 'realised_amount' => 0]);

		$mandate = [
			'administrationId' => 'adm-1',
			'mandateCode' => 'M-DIRECTEUR-250K',
			'maximumAmount' => 25000000,
			'kind_commitment' => ['other'],
			'is_override' => false,
			'valid_from' => '2020-01-01',
			'valid_to' => '2999-12-31',
		];

		$service = $this->buildService(
			[
				'Commitment' => [],
				'CommitmentLine' => [],
				'CommitmentBudget' => [$budget2026, $budget2027],
				'SpendingMandate' => [$mandate],
			]
		);

		$contract = [
			'id' => 'contract-uuid-2',
			'contractNumber' => 'C-2026-020',
			'administrationId' => 'adm-1',
			'costCenter' => 'FAC-2026',
			'contractType' => 'service',
			'totalContractValue' => 20000.0,
			'startDate' => '2026-06-01',
			'endDate' => '2027-05-31',
			'status' => 'active',
		];

		$result = $service->materialiseFromContract(contract: $contract);

		self::assertNotNull($result);
		self::assertSame('other', $result['kind']);
		$ruleSaves = array_values(array_filter($this->objectServiceStub->saved, static fn ($s) => $s[0] === 'CommitmentLine'));
		self::assertCount(2, $ruleSaves);
		// EUR 20.000,00 = 2.000.000 cents, split evenly across 2026 + 2027.
		$totalCents = array_sum(array_map(static fn ($s) => $s[1]['amount_excl_vat'], $ruleSaves));
		self::assertSame(2000000, $totalCents);
		foreach ($ruleSaves as $save) {
			self::assertSame(1000000, $save[1]['amount_excl_vat']);
		}

	}//end testContractSpanningYearsSplitsPerBoekjaar()
	/**
	 * A PO without budget-coded lines logs and materialises nothing.
	 *
	 * @return void
	 */
	public function testNoBudgetCodedLinesLogsAndSkips(): void {
		$infos = [];
		$this->logger->method('info')->willReturnCallback(
			static function (string $message, array $context = []) use (&$infos): void {
				$infos[] = [$message, $context];
			}
		);

		$empty = $this->buildService(['Commitment' => [], 'PurchaseOrderLine' => []]);
		self::assertNull($empty->materialiseFromPurchaseOrder($this->purchaseOrder()));
		self::assertContains(
			['CommitmentMaterialisationService: no budget-coded lines — skipping materialisation', ['sourceReference' => 'PO-2026-0207']],
			$infos
		);
		self::assertSame([], $this->objectServiceStub->saved);

	}//end testNoBudgetCodedLinesLogsAndSkips()

	/**
	 * An override commitment carries its exact reason and the saved draft
	 * keeps its field order.
	 *
	 * @return void
	 */
	public function testOverrideDraftShape(): void {
		$service = $this->buildService(
			[
				'Commitment' => [],
				'CommitmentLine' => [],
				'Rechtmatigheidsbevinding' => [],
				'CommitmentBudget' => [$this->budget(['authorised_amount' => 8000000, 'realised_amount' => 7000000])],
				'SpendingMandate' => [
					[
						'administrationId' => 'adm-1',
						'mandateCode' => 'M-CFO-OVERRIDE',
						'maximumAmount' => 1000000000,
						'kind_commitment' => ['purchase_order'],
						'is_override' => true,
						'valid_from' => '2020-01-01',
						'valid_to' => '2999-12-31',
					],
				],
				'PurchaseOrderLine' => [
					$this->purchaseOrderLine(['lineTotal' => 20000000]),
					$this->purchaseOrderLine(['lineNumber' => 2, 'lineTotal' => 10000000]),
				],
			]
		);

		$result = $service->materialiseFromPurchaseOrder($this->purchaseOrder());

		self::assertSame(
			'Automatisch aangegaan onder override-mandaat M-CFO-OVERRIDE bij materialisatie van PO-2026-0207 (budget ontoereikend).',
			$result['override_reason']
		);
		self::assertSame(30000000, $result['total_amount_excl_vat']);
		$commitmentSaves = array_values(array_filter($this->objectServiceStub->saved, static fn ($s) => $s[0] === 'Commitment'));
		self::assertSame(
			[
				'administrationId',
				'commitmentNumber',
				'sourceReference',
				'kind',
				'status',
				'total_amount_excl_vat',
				'counterparty',
				'rules',
				'commencementDate',
				'mandate_applied',
				'override_reason',
			],
			array_slice(array_keys($commitmentSaves[0][1]), 0, 11)
		);
		self::assertSame(['kind' => 'supplier', 'contactId' => 'vendor-1'], $commitmentSaves[0][1]['counterparty']);
		self::assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}$/', $commitmentSaves[0][1]['commencementDate']);

		$lineSaves = array_values(array_filter($this->objectServiceStub->saved, static fn ($s) => $s[0] === 'CommitmentLine'));
		self::assertSame(
			[
				[
					'CommitmentLine',
					[
						'administrationId' => 'adm-1',
						'commitment' => 'PO-2026-0207',
						'ruleNumber' => 1,
						'financialYear' => 2026,
						'amount_excl_vat' => 30000000,
						'generalLedgerAccount' => '4400',
						'costCentre' => 'FAC-2026',
						'programme' => '5.1',
						'remaining_committed' => 30000000,
					],
				],
			],
			$lineSaves
		);

		$findingSaves = array_values(array_filter($this->objectServiceStub->saved, static fn ($s) => $s[0] === 'Rechtmatigheidsbevinding'));
		self::assertSame(
			[
				'administrationId' => 'adm-1',
				'findingNumber' => 'RV-PO-2026-0207-OVERRIDE',
				'kind' => 'error',
				'criterium' => 'begroting',
				'financialYear' => 2026,
				'programme' => '5.1',
				'amount_error' => 300000.0,
				'description' => 'Automatisch aangegaan onder override-mandaat M-CFO-OVERRIDE bij materialisatie van PO-2026-0207 (budget ontoereikend).',
				'cause' => 'Commitment PO-2026-0207 automatisch aangegaan onder override-mandaat wegens ontoereikende vrije_ruimte.',
				'status' => 'open',
			],
			$findingSaves[0][1]
		);

	}//end testOverrideDraftShape()
}//end class
