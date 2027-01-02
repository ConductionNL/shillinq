<?php

/**
 * Branch tests for CommitmentMaterialisationService: source guards, contract
 * kind/year mapping, and the fail-soft lookup, finding and dispatch paths.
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
 * @spec openspec/specs/bookkeeping-verplichtingenadministratie/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service\Commitment;

use OCA\Shillinq\Kernel\Contracts\BudgetBlockerInterface;
use OCA\Shillinq\Kernel\Contracts\MandateEnforcerInterface;
use OCA\Shillinq\Service\Commitment\CommitmentMaterialisationService;
use OCA\Shillinq\Tests\Unit\Service\Support\DuckObjectServiceAdapter;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Branch tests for CommitmentMaterialisationService.
 */
#[CoversClass(\OCA\Shillinq\Service\Commitment\CommitmentMaterialisationService::class)]
#[UsesClass(\OCA\Shillinq\Service\Commitment\CommitmentSource::class)]
#[UsesClass(\OCA\Shillinq\Support\RegisterSlug::class)]
#[UsesClass(\OCA\Shillinq\Support\Cents::class)]
// phpcs:disable CustomSniffs.Functions.NamedParameters
final class CommitmentMaterialisationBranchesTest extends TestCase {

	/**
	 * Mock logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * Mock dispatcher.
	 *
	 * @var IEventDispatcher&MockObject
	 */
	private IEventDispatcher&MockObject $dispatcher;

	/**
	 * Mock mandate enforcer.
	 *
	 * @var MandateEnforcerInterface&MockObject
	 */
	private MandateEnforcerInterface&MockObject $mandate;

	/**
	 * Mock budget blocker.
	 *
	 * @var BudgetBlockerInterface&MockObject
	 */
	private BudgetBlockerInterface&MockObject $budget;

	/**
	 * Scriptable ObjectService double.
	 *
	 * @var object
	 */
	private object $store;

	/**
	 * Service under test.
	 *
	 * @var CommitmentMaterialisationService
	 */
	private CommitmentMaterialisationService $service;

	/**
	 * Current UTC year.
	 *
	 * @var integer
	 */
	private int $year;

	/**
	 * Set up a service whose mandate and budget both allow.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->year = (int)gmdate('Y');
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->dispatcher = $this->createMock(IEventDispatcher::class);
		$this->mandate = $this->createMock(MandateEnforcerInterface::class);
		$this->budget = $this->createMock(BudgetBlockerInterface::class);
		$this->mandate->method('hasSufficientMandate')->willReturn(true);
		$this->budget->method('canCommit')->willReturn(true);
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn('shillinq');

		// phpcs:disable Generic.Commenting.DocComment,Squiz.Commenting,PEAR.Commenting
		$this->store = new class {

			public string $schema = '';

			/** @var array<string,array<int,array<string,mixed>>> */
			public array $rows = [];

			/** @var array<string,bool> */
			public array $throwSave = [];

			public bool $throwFind = false;

			/** @var array<int,array{0:string,1:array<string,mixed>}> */
			public array $saved = [];

			public function setRegister(string $register): static {
				return $this;
			}

			public function setSchema(string $schema): static {
				$this->schema = $schema;
				return $this;
			}

			public function findAll(array $params = []): array {
				if ($this->throwFind === true) {
					throw new RuntimeException('lookup down');
				}

				return ($this->rows[$this->schema] ?? []);
			}

			public function saveObject(array $object): array {
				if (isset($this->throwSave[$this->schema]) === true) {
					throw new RuntimeException($this->schema . ' save down');
				}

				$this->saved[] = [$this->schema, $object];
				$object['id'] = 'id-' . count($this->saved);
				return $object;
			}
		};
		// phpcs:enable Generic.Commenting.DocComment,Squiz.Commenting,PEAR.Commenting

		$this->service = new CommitmentMaterialisationService(
			appConfig: $appConfig,
			mandate: $this->mandate,
			budget: $this->budget,
			dispatcher: $this->dispatcher,
			logger: $this->logger,
			objectService: new DuckObjectServiceAdapter($this->store),
		);

	}//end setUp()

	/**
	 * The saved rows of one schema.
	 *
	 * @param string $schema Schema slug.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function savedOf(string $schema): array {
		return array_values(
			array_map(
				static fn (array $pair): array => $pair[1],
				array_filter($this->store->saved, static fn (array $pair): bool => $pair[0] === $schema)
			)
		);

	}//end savedOf()

	/**
	 * Sources without a business key materialise nothing.
	 *
	 * @return void
	 */
	public function testEmptySourceReferenceReturnsNull(): void {
		$this->mandate->expects(self::never())->method('hasSufficientMandate');
		self::assertNull($this->service->materialiseFromPurchaseOrder(['poNumber' => '  ']));
		self::assertNull($this->service->materialiseFromContract(['contractNumber' => '']));
		self::assertSame([], $this->store->saved);

	}//end testEmptySourceReferenceReturnsNull()

	/**
	 * An inbound lease without dates or cost centre commits one current-year
	 * rule with a supplier counterparty and no programme lookup.
	 *
	 * @return void
	 */
	public function testInboundLeaseWithoutDatesCommitsCurrentYear(): void {
		$this->mandate->method('resolveApplicableMandate')->willReturn(null);

		$saved = $this->service->materialiseFromContract(
			['contractNumber' => 'C-1', 'administrationId' => 'adm', 'direction' => 'inbound', 'contractType' => 'lease', 'totalContractValue' => 12.34, 'counterpartyReference' => 'sup-1']
		);

		self::assertSame('leasing', $saved['kind']);
		self::assertSame('committed', $saved['status']);
		self::assertSame(['kind' => 'supplier', 'contactId' => 'sup-1'], $saved['counterparty']);
		self::assertArrayNotHasKey('mandate_applied', $saved);
		self::assertSame(
			[['costCentre' => '', 'generalLedgerAccount' => '', 'financialYear' => $this->year, 'amount_excl_vat' => 1234, 'programme' => '']],
			$saved['rules']
		);

	}//end testInboundLeaseWithoutDatesCommitsCurrentYear()

	/**
	 * An unparsable start date falls back to the current year; employment
	 * maps to employment_contract and an outbound contract to `other`.
	 *
	 * @return void
	 */
	public function testUnparsableStartDateFallsBackToCurrentYear(): void {
		$saved = $this->service->materialiseFromContract(
			['contractNumber' => 'C-2', 'contractType' => 'employment', 'startDate' => 'not-a-date', 'totalContractValue' => 1]
		);

		self::assertSame('employment_contract', $saved['kind']);
		self::assertSame('other', $saved['counterparty']['kind']);
		self::assertSame($this->year, $saved['rules'][0]['financialYear']);

	}//end testUnparsableStartDateFallsBackToCurrentYear()

	/**
	 * An unparsable or earlier end date collapses the span to the start year.
	 *
	 * @return void
	 */
	public function testBadOrEarlierEndDateCollapsesToStartYear(): void {
		$bad = $this->service->materialiseFromContract(
			['contractNumber' => 'C-3', 'contractType' => 'service', 'startDate' => '2025-02-01', 'endDate' => 'garbage', 'totalContractValue' => 3]
		);
		$earlier = $this->service->materialiseFromContract(
			['contractNumber' => 'C-4', 'startDate' => '2025-02-01', 'endDate' => '2023-01-01', 'totalContractValue' => 3]
		);

		self::assertSame('other', $bad['kind']);
		self::assertSame([2025], array_column($bad['rules'], 'financialYear'));
		self::assertSame([2025], array_column($earlier['rules'], 'financialYear'));
		self::assertSame(300, $earlier['rules'][0]['amount_excl_vat']);

	}//end testBadOrEarlierEndDateCollapsesToStartYear()

	/**
	 * A throwing persist on the contract path is caught fail-soft.
	 *
	 * @return void
	 */
	public function testContractPersistFailureIsFailSoft(): void {
		$this->store->throwSave['Commitment'] = true;
		$this->logger->expects(self::once())->method('warning')->with(
			'CommitmentMaterialisationService: contract materialisation failed — fail-soft',
			['sourceReference' => 'C-5', 'exception' => 'Commitment save down']
		);

		self::assertNull($this->service->materialiseFromContract(['contractNumber' => 'C-5', 'totalContractValue' => 1]));

	}//end testContractPersistFailureIsFailSoft()

	/**
	 * A failing override finding save and a failing dispatch are both
	 * fail-soft: the commitment is still returned.
	 *
	 * @return void
	 */
	public function testOverrideFindingAndDispatchFailuresAreFailSoft(): void {
		$this->mandate->method('resolveApplicableMandate')->willReturn(['mandateCode' => 'M-9', 'is_override' => true]);
		$this->store->throwSave['Rechtmatigheidsbevinding'] = true;
		$this->dispatcher->method('dispatch')->willThrowException(new RuntimeException('bus down'));
		$this->logger->expects(self::once())->method('warning')->with(
			'CommitmentMaterialisationService: recording override afwijking failed — fail-soft',
			['commitmentNumber' => 'C-6', 'exception' => 'Rechtmatigheidsbevinding save down']
		);
		$this->logger->expects(self::once())->method('info')->with(
			'CommitmentMaterialisationService: rechtmatigheid trigger dispatch failed — fail-soft',
			['exception' => 'bus down']
		);

		$saved = $this->service->materialiseFromContract(['contractNumber' => 'C-6', 'totalContractValue' => 1]);

		self::assertSame('M-9', $saved['mandate_applied']);
		self::assertStringContainsString('override-mandaat M-9', $saved['override_reason']);

	}//end testOverrideFindingAndDispatchFailuresAreFailSoft()

	/**
	 * A failing lookup is treated as absent: no existing commitment and no
	 * lines, so the purchase order materialises nothing.
	 *
	 * @return void
	 */
	public function testLookupFailureIsTreatedAsAbsent(): void {
		$this->store->throwFind = true;
		$debug = [];
		$this->logger->method('debug')->willReturnCallback(
			static function (string $message, array $context) use (&$debug): void {
				$debug[] = $context['schema'];
			}
		);

		self::assertNull($this->service->materialiseFromPurchaseOrder(['poNumber' => 'PO-1', 'id' => 'po-1']));
		self::assertSame(['PurchaseOrderLine', 'Commitment'], $debug);

	}//end testLookupFailureIsTreatedAsAbsent()

	/**
	 * Purchase-order lines with an unparsable or missing delivery date fall
	 * in the current year and are grouped into one rule.
	 *
	 * @return void
	 */
	public function testPurchaseOrderLinesWithoutUsableDateUseCurrentYear(): void {
		$this->store->rows['PurchaseOrderLine'] = [
			['poId' => 'po-2', 'costCenter' => 'KP', 'glAccount' => '4000', 'expectedDeliveryDate' => 'nope', 'lineTotal' => 100],
			['poId' => 'po-2', 'costCenter' => 'KP', 'glAccount' => '4000', 'lineTotal' => 50],
		];
		$this->store->rows['CommitmentBudget'] = [['programmeCode' => 'P1']];

		$saved = $this->service->materialiseFromPurchaseOrder(['poNumber' => 'PO-2', 'id' => 'po-2']);

		self::assertSame(
			[['costCentre' => 'KP', 'generalLedgerAccount' => '4000', 'financialYear' => $this->year, 'amount_excl_vat' => 150, 'programme' => 'P1']],
			$saved['rules']
		);
		self::assertCount(1, $this->savedOf('CommitmentLine'));

	}//end testPurchaseOrderLinesWithoutUsableDateUseCurrentYear()
}//end class
