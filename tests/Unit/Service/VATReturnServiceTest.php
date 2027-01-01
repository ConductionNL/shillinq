<?php

/**
 * Unit tests for VATReturnService.
 *
 * Exercises the GL-derivation, lifecycle, and totals roll-up paths for
 * the bookkeeping-vat-btw-filing change (issue #127). Uses an inline
 * fake ObjectService stub so the real OR-API call shape (find /
 * findAll / saveObject / deleteObject) stays honest.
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
 * @spec openspec/changes/archive/2026-06-14-bookkeeping-vat-btw-filing/tasks.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\OpenRegister\Lifecycle\LifecycleActionContext;
use OCA\Shillinq\Lifecycle\Action\MaterialiseGlTransactionAction;
use OCA\Shillinq\Service\Vat\VatFiscalUnityMemberException;
use OCA\Shillinq\Kernel\Contracts\ObjectTransitionRunnerInterface;
use OCA\Shillinq\Service\VATReturnService;
use OCA\Shillinq\Tests\Unit\Service\Support\CallbackTransitionRunner;
use OCA\Shillinq\Tests\Unit\Lifecycle\Action\InMemoryObjectStore;
use OCA\Shillinq\Tests\Unit\Service\Support\RegisterSchema;
use OCA\Shillinq\Tests\Unit\Service\Support\DuckObjectServiceAdapter;
use OCP\IAppConfig;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;

/**
 * Tests VATReturnService against an inline ObjectService fake.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
final class VATReturnServiceTest extends TestCase {

	/**
	 * Mock container.
	 *
	 * @var ContainerInterface&MockObject
	 */
	private ContainerInterface&MockObject $container;

	/**
	 * Mock app config.
	 *
	 * @var IAppConfig&MockObject
	 */
	private IAppConfig&MockObject $appConfig;

	/**
	 * Mock logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * Set up fixtures.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->container = $this->createMock(ContainerInterface::class);
		$this->appConfig = $this->createMock(IAppConfig::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->appConfig->method('getValueString')->willReturn('shillinq');

	}//end setUp()

	/**
	 * Build the service wired against the given fake ObjectService.
	 *
	 * @param object                               $stub        The ObjectService fake.
	 * @param ObjectTransitionRunnerInterface|null $transitions The transition engine seam, when the test runs one.
	 *
	 * @return VATReturnService
	 */
	private function buildService(object $stub, ?ObjectTransitionRunnerInterface $transitions=null): VATReturnService {
		$this->container->method('get')->willReturn($stub);

		return new VATReturnService(
			appConfig: $this->appConfig,
			logger: $this->logger,
			objectService: new DuckObjectServiceAdapter($stub),
			transitions: $transitions,
		);

	}//end buildService()

	/**
	 * Build the inline ObjectService stub seeded with rows per schema.
	 *
	 * @param array<string,array<int,array<string,mixed>>> $seed Rows keyed by schema slug.
	 *
	 * @return object
	 */
	private function fakeObjectService(array $seed = []): object {
		return new class($seed) {
			/**
			 * Records keyed by schema slug.
			 *
			 * @var array<string,array<int,array<string,mixed>>>
			 */
			private array $data;

			/**
			 * Auto-increment counter for synthetic ids.
			 *
			 * @var int
			 */
			private int $idCounter = 0;

			/**
			 * Active schema (set via setSchema()).
			 *
			 * @var string
			 */
			private string $schema = '';

			/**
			 * Constructor.
			 *
			 * @param array<string,array<int,array<string,mixed>>> $seed Rows keyed by schema slug.
			 */
			public function __construct(array $seed) {
				$this->data = array_merge(
					[
						'GLTransaction' => [],
						'GLLine' => [],
						'VatTariff' => [],
						'BtwAangifte' => [],
						'VATDeclaration' => [],
						'VATLine' => [],
					],
					$seed
				);
			}//end __construct()

			/**
			 * Fluent register setter (no-op).
			 *
			 * @param string $register Register slug.
			 *
			 * @return static
			 */
			public function setRegister(string $register): static {
				return $this;
			}//end setRegister()

			/**
			 * Fluent schema setter; records the active schema.
			 *
			 * @param string $schema Schema slug.
			 *
			 * @return static
			 */
			public function setSchema(string $schema): static {
				$this->schema = $schema;
				return $this;
			}//end setSchema()

			/**
			 * Return the data set for the active schema, applying simple equality filters.
			 *
			 * @param array<string,mixed> $params Query parameters.
			 *
			 * @return array<int,array<string,mixed>>
			 */
			public function findAll(array $params = []): array {
				$rows = ($this->data[$this->schema] ?? []);
				$filters = ($params['filters'] ?? []);
				if ($filters === []) {
					return $rows;
				}

				return array_values(
					array_filter(
						$rows,
						static function (array $row) use ($filters): bool {
							foreach ($filters as $key => $value) {
								if (($row[$key] ?? null) !== $value) {
									return false;
								}
							}

							return true;
						}
					)
				);
			}//end findAll()

			/**
			 * Find a single record by id.
			 *
			 * @param string $id Record id.
			 *
			 * @return array<string,mixed>|null
			 */
			public function find(string $id): ?array {
				foreach (($this->data[$this->schema] ?? []) as $row) {
					if (((string)($row['id'] ?? '')) === $id) {
						return $row;
					}
				}

				return null;
			}//end find()

			/**
			 * Save a record (insert or update) and return the persisted shape.
			 *
			 * @param array<string,mixed> $data Record body.
			 *
			 * @return array<string,mixed>
			 */
			public function saveObject(array $data): array {
				if (isset($data['id']) === false || $data['id'] === '') {
					$this->idCounter++;
					$data['id'] = $this->schema . '-' . $this->idCounter;
				}

				foreach (($this->data[$this->schema] ?? []) as $idx => $row) {
					if (((string)($row['id'] ?? '')) === ((string)$data['id'])) {
						$this->data[$this->schema][$idx] = $data;
						return $data;
					}
				}

				$this->data[$this->schema][] = $data;
				return $data;
			}//end saveObject()

			/**
			 * Delete a record by id.
			 *
			 * @param string $id Record id.
			 *
			 * @return void
			 */
			public function deleteObject(ObjectDeletion $deletion, bool $_rbac = true, bool $_multitenancy = true, bool $_retentionSweep = false): void {
				$id = $deletion->uuid;
				foreach (($this->data[$this->schema] ?? []) as $idx => $row) {
					if (((string)($row['id'] ?? '')) === $id) {
						unset($this->data[$this->schema][$idx]);
					}
				}

				$this->data[$this->schema] = array_values($this->data[$this->schema] ?? []);
			}//end deleteObject()

			/**
			 * Expose the live data set (for assertions).
			 *
			 * @param string $schema Schema slug.
			 *
			 * @return array<int,array<string,mixed>>
			 */
			public function dump(string $schema): array {
				return ($this->data[$schema] ?? []);
			}//end dump()
		};

	}//end fakeObjectService()

	/**
	 * Post documents through the real posting mapper and return the rows it
	 * wrote, so the return is prepared from ledger lines as they are booked.
	 *
	 * @param list<array{0: array<string,mixed>, 1: string}> $documents Each document and its source schema.
	 *
	 * @return array<string,list<array<string,mixed>>> GLTransaction, GLLine and VatTariff rows.
	 */
	private function postedByTheMapper(array $documents): array {
		$store = new InMemoryObjectStore();
		$seed = json_decode((string)file_get_contents(__DIR__ . '/../../../lib/Settings/seeds/btw-tariffs-2026.json'), true);
		$store->rows['VatTariff'] = $seed['tariffs'];

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => $default
		);
		$action = new MaterialiseGlTransactionAction($store->mock($this), $appConfig, $this->createMock(LoggerInterface::class));
		foreach ($documents as [$document, $sourceSchema]) {
			$action->execute(
				new LifecycleActionContext(
					objectData: $document,
					previousData: [],
					parameters: ['sourceSchema' => $sourceSchema],
					actionName: MaterialiseGlTransactionAction::class
				)
			);
		}

		return [
			'GLTransaction' => $store->savedOf('GLTransaction'),
			'GLLine' => $store->savedOf('GLLine'),
			'VatTariff' => $seed['tariffs'],
		];
	}//end postedByTheMapper()

	/**
	 * The design's Korenbloem quarter: a sale of EUR 10,000 at the low tariff
	 * with EUR 900 VAT, and purchases of EUR 4,000 at the high tariff and
	 * EUR 2,000 at the low tariff with EUR 1,020 input VAT.
	 *
	 * @return list<array{0: array<string,mixed>, 1: string}>
	 */
	private function korenbloemQ3(): array {
		return [
			[
				[
					'id' => 'ar-kb-1', 'invoiceNumber' => '2026-0301', 'invoiceDate' => '2026-08-14',
					'administrationId' => 'adm-kb', 'currency' => 'EUR', 'grossAmount' => 10900.0, 'netAmount' => 10000.0, 'vatAmount' => 900.0,
					'invoiceLines' => [['itemName' => 'Brood en banket', 'netAmount' => 10000.0, 'vatCategory' => 'S', 'vatRate' => 9]],
					'lifecycleState' => 'issued',
				],
				'ARInvoice',
			],
			[
				[
					'id' => 'ap-kb-1', 'invoiceNumber' => 'INK-301', 'invoiceDate' => '2026-08-02', 'administrationId' => 'adm-kb',
					'totalAmount' => 7020.0, 'taxAmount' => 1020.0,
					'lines' => [
						['accountNumber' => '7000', 'amount' => 4000.0, 'description' => 'Oven', 'taxCode' => 'high'],
						['accountNumber' => '7010', 'amount' => 2000.0, 'description' => 'Meel', 'taxCode' => 'low'],
					],
					'state' => 'posted',
				],
				'APInvoice',
			],
		];
	}//end korenbloemQ3()

	/**
	 * Declarations of a prepared return keyed by box.
	 *
	 * @param object $stub The ObjectService fake.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	private function declarationsByBox(object $stub): array {
		$byBox = [];
		foreach ($stub->dump('VATDeclaration') as $declaration) {
			$byBox[(string)($declaration['returnBox'] ?? '')] = $declaration;
		}

		ksort($byBox);
		return $byBox;
	}//end declarationsByBox()

	/**
	 * REQ-VBTW-004 scenario "A quarterly return aggregates the period's
	 * postings": box 1b shows EUR 10,000 and EUR 900, box 5b EUR 1,020, the
	 * amount payable is EUR -120. Lines outside the period, on a draft
	 * transaction or without a box are not in the return, and what is
	 * written validates against the merged register.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-20-tax-vat-return-from-books/tasks.md#task-2.1
	 */
	public function testTheKorenbloemQuarterSumsTheBookedLinesPerBox(): void {
		$documents = $this->korenbloemQ3();
		$documents[] = [
			[
				'id' => 'ar-kb-0', 'invoiceNumber' => '2026-0201', 'invoiceDate' => '2026-06-30',
				'administrationId' => 'adm-kb', 'currency' => 'EUR', 'grossAmount' => 1210.0, 'netAmount' => 1000.0, 'vatAmount' => 210.0,
				'invoiceLines' => [['itemName' => 'Juni', 'netAmount' => 1000.0, 'vatCategory' => 'S', 'vatRate' => 21]],
				'lifecycleState' => 'issued',
			],
			'ARInvoice',
		];
		$rows = $this->postedByTheMapper($documents);

		// A draft transaction in the period, with a stamped line: not booked, so not declared.
		$rows['GLTransaction'][] = [
			'id' => 'gl-draft', 'transactionNumber' => 'D-1', 'postingDate' => '2026-09-01', 'periodId' => '2026-09',
			'currency' => 'EUR', 'description' => 'Concept', 'state' => 'draft', 'administrationId' => 'adm-kb',
		];
		$rows['GLLine'][] = [
			'id' => 'gl-draft-1', 'transactionId' => 'gl-draft', 'lineNumber' => 1, 'accountNumber' => '8000', 'side' => 'credit',
			'amount' => 500.0, 'currency' => 'EUR', 'administrationId' => 'adm-kb', 'vatTariffCode' => 'high', 'vatReturnBox' => '1a',
			'vatAmountKind' => 'base',
		];

		$stub = $this->fakeObjectService($rows);
		$created = $this->buildService($stub)->createReturn(
			administrationId: 'adm-kb',
			span: ['period' => 'quarter', 'periodYear' => 2026, 'periodNumber' => 3],
			regime: 'standard'
		);

		$byBox = $this->declarationsByBox($stub);
		self::assertSame(['1b', '5b'], array_keys($byBox));
		self::assertSame(10000.0, $byBox['1b']['totalTaxableAmount']);
		self::assertSame(900.0, $byBox['1b']['totalVATAmount']);
		self::assertSame('collected', $byBox['1b']['type']);
		self::assertSame(0.0, $byBox['5b']['totalTaxableAmount']);
		self::assertSame(1020.0, $byBox['5b']['totalVATAmount']);
		self::assertSame('paid', $byBox['5b']['type']);

		self::assertSame(900.0, (float)$created['totalVATCollected']);
		self::assertSame(1020.0, (float)$created['totalVATPaid']);
		self::assertSame(-120.0, round((float)$created['totalVATCollected'] - (float)$created['totalVATPaid'], 2));
		self::assertSame(10000.0, (float)$created['totalTaxableAmount']);

		// One VAT line per contributing ledger line: the revenue line, the output VAT line and two input VAT lines.
		$lines = $stub->dump('VATLine');
		self::assertSame(['1b', '1b', '5b', '5b'], array_map(static fn (array $l): string => $l['returnBox'], $lines));
		self::assertSame([10000.0, 0.0, 0.0, 0.0], array_map(static fn (array $l): float => $l['taxableAmount'], $lines));
		self::assertSame([0.0, 900.0, 840.0, 180.0], array_map(static fn (array $l): float => $l['vatAmount'], $lines));

		foreach ($stub->dump('VATDeclaration') as $declaration) {
			self::assertSame([], RegisterSchema::errors(slug: 'VATDeclaration', object: $declaration));
		}

		foreach ($lines as $line) {
			self::assertSame([], RegisterSchema::errors(slug: 'VATLine', object: $line));
		}
	}//end testTheKorenbloemQuarterSumsTheBookedLinesPerBox()

	/**
	 * A return with EUR 2,100 of VAT collected and EUR 600 paid has a balance of -1,500: an amount to pay.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bookkeeping-vat-btw-filing/spec.md#scenario-collected-vat-exceeds-paid-vat
	 */
	public function testCollectedVatAboveVatPaidGivesAnAmountToPay(): void {
		$documents = [
			[
				[
					'id' => 'ar-cp-1', 'invoiceNumber' => '2026-0401', 'invoiceDate' => '2026-08-14',
					'administrationId' => 'adm-kb', 'currency' => 'EUR', 'grossAmount' => 12100.0, 'netAmount' => 10000.0, 'vatAmount' => 2100.0,
					'invoiceLines' => [['itemName' => 'Levering', 'netAmount' => 10000.0, 'vatCategory' => 'S', 'vatRate' => 21]],
					'lifecycleState' => 'issued',
				],
				'ARInvoice',
			],
			[
				[
					'id' => 'ap-cp-1', 'invoiceNumber' => 'INK-401', 'invoiceDate' => '2026-08-02', 'administrationId' => 'adm-kb',
					'totalAmount' => 3600.0, 'taxAmount' => 600.0,
					'lines' => [['accountNumber' => '7000', 'amount' => 3000.0, 'description' => 'Grondstof', 'taxCode' => 'high']],
					'state' => 'posted',
				],
				'APInvoice',
			],
		];
		$stub = $this->fakeObjectService($this->postedByTheMapper($documents));

		$created = $this->buildService($stub)->createReturn(
			administrationId: 'adm-kb',
			span: ['period' => 'quarter', 'periodYear' => 2026, 'periodNumber' => 3],
			regime: 'standard'
		);

		self::assertSame(
			[2100.0, 600.0, -1500.0],
			[(float)$created['totalVATCollected'], (float)$created['totalVATPaid'], (float)$created['vatBalance']]
		);
	}//end testCollectedVatAboveVatPaidGivesAnAmountToPay()

	/**
	 * Pins the declaration rows, the stamped lines and the return totals a
	 * derivation writes, field for field, so the split of the persistence
	 * helpers keeps every record as it was.
	 *
	 * @return void
	 */
	public function testTheDerivationWritesDeclarationLineAndTotalsRecordsFieldForField(): void {
		$stub = $this->fakeObjectService($this->postedByTheMapper($this->korenbloemQ3()));
		$created = $this->buildService($stub)->createReturn(
			administrationId: 'adm-kb',
			span: ['period' => 'quarter', 'periodYear' => 2026, 'periodNumber' => 3],
			regime: 'standard'
		);

		$returnId = (string)$created['id'];
		$declarations = $stub->dump('VATDeclaration');
		self::assertSame(
			[
				[
					'declarationNumber' => 'VAT-' . $returnId . '-1B',
					'returnId' => $returnId,
					'returnBox' => '1b',
					'type' => 'collected',
					'taxRate' => 9.0,
					'totalVATAmount' => 900.0,
					'totalTaxableAmount' => 10000.0,
					'lineCount' => 2,
					'administrationId' => 'adm-kb',
					'id' => $declarations[0]['id'],
				],
				[
					'declarationNumber' => 'VAT-' . $returnId . '-5B',
					'returnId' => $returnId,
					'returnBox' => '5b',
					'type' => 'paid',
					'taxRate' => 0.0,
					'totalVATAmount' => 1020.0,
					'totalTaxableAmount' => 0.0,
					'lineCount' => 2,
					'administrationId' => 'adm-kb',
					'id' => $declarations[1]['id'],
				],
			],
			$declarations
		);

		$lines = $stub->dump('VATLine');
		self::assertSame(
			[$declarations[0]['id'], $declarations[0]['id'], $declarations[1]['id'], $declarations[1]['id']],
			array_map(static fn (array $l): string => (string)$l['declarationId'], $lines)
		);
		foreach ($lines as $line) {
			self::assertSame($returnId, $line['returnId']);
			self::assertSame('adm-kb', $line['administrationId']);
		}

		self::assertSame(
			[900.0, 1020.0, 120.0, 10000.0],
			[$created['totalVATCollected'], $created['totalVATPaid'], $created['vatBalance'], $created['totalTaxableAmount']]
		);
	}//end testTheDerivationWritesDeclarationLineAndTotalsRecordsFieldForField()

	/**
	 * Pins the zero totals a KOR derivation writes onto the return and returns.
	 *
	 * @return void
	 */
	public function testAKorDerivationWritesZeroTotalsOntoTheReturn(): void {
		$stub = $this->fakeObjectService();
		$stub->setSchema('BtwAangifte')->saveObject(['id' => 'ret-kor', 'statusCode' => 'draft']);

		$totals = $this->buildService($stub)->deriveVATLines(
			returnId: 'ret-kor',
			administrationId: 'adm-1',
			startDate: '2026-01-01',
			endDate: '2026-03-31',
			regime: 'kor'
		);

		self::assertSame(
			['lineCount' => 0, 'totalVATCollected' => 0.0, 'totalVATPaid' => 0.0, 'vatBalance' => 0.0, 'totalTaxableAmount' => 0.0],
			$totals
		);
		self::assertSame(
			['id' => 'ret-kor', 'statusCode' => 'draft', 'totalVATCollected' => 0.0, 'totalVATPaid' => 0.0, 'vatBalance' => 0.0, 'totalTaxableAmount' => 0.0],
			$stub->dump('BtwAangifte')[0]
		);
	}//end testAKorDerivationWritesZeroTotalsOntoTheReturn()

	/**
	 * The VAT is taken as booked, not recalculated: an invoice that charged
	 * EUR 7.01 on EUR 33.33 at 21 percent (the stray cent of its breakdown)
	 * declares EUR 7.01 in box 1a, where base times rate gives EUR 7.00.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-20-tax-vat-return-from-books/tasks.md#task-2.1
	 */
	public function testTheVatIsTakenAsBookedAndNotRecalculatedFromARate(): void {
		$rows = $this->postedByTheMapper(
			[
				[
					[
						'id' => 'ar-10', 'invoiceNumber' => '2026-0091', 'invoiceDate' => '2026-08-12', 'periodId' => '2026-08',
						'administrationId' => 'adm-1', 'currency' => 'EUR', 'grossAmount' => 76.67, 'netAmount' => 66.66, 'vatAmount' => 10.01,
						'invoiceLines' => [
							['itemName' => 'A', 'netAmount' => 33.33, 'vatCategory' => 'S', 'vatRate' => 21],
							['itemName' => 'B', 'netAmount' => 33.33, 'vatCategory' => 'S', 'vatRate' => 9],
						],
						'vatBreakdown' => [['category' => 'S', 'rate' => 21, 'taxableAmount' => 33.33, 'taxAmount' => 7.0]],
						'lifecycleState' => 'issued',
					],
					'ARInvoice',
				],
			]
		);
		$stub = $this->fakeObjectService($rows);
		$stub->setSchema('BtwAangifte')->saveObject(
			['id' => 'ret-q3', 'administrationId' => 'adm-1', 'startDate' => '2026-07-01', 'endDate' => '2026-09-30', 'statusCode' => 'draft']
		);

		$totals = $this->buildService($stub)->deriveVATLines(
			returnId: 'ret-q3',
			administrationId: 'adm-1',
			startDate: '2026-07-01',
			endDate: '2026-09-30',
			regime: 'standard'
		);

		$byBox = $this->declarationsByBox($stub);
		self::assertSame(7.01, $byBox['1a']['totalVATAmount']);
		self::assertSame(21.0, $byBox['1a']['taxRate']);
		self::assertSame(3.0, $byBox['1b']['totalVATAmount']);
		self::assertSame(10.01, $totals['totalVATCollected']);
		self::assertSame(4, $totals['lineCount']);
	}//end testTheVatIsTakenAsBookedAndNotRecalculatedFromARate()

	/**
	 * A reverse-charged purchase declares its base and its VAT in the box of
	 * its tariff (2a domestic, 4b from the EU) and the same VAT in 5b, and its
	 * VAT lines say reverse charge.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-20-tax-vat-return-from-books/tasks.md#task-2.1
	 */
	public function testAReverseChargedPurchaseDeclaresItsBaseInTheBoxOfItsTariff(): void {
		$rows = $this->postedByTheMapper(
			[
				[
					[
						'id' => 'ap-10', 'invoiceNumber' => 'INK-91', 'invoiceDate' => '2026-08-03', 'administrationId' => 'adm-1',
						'totalAmount' => 3000.0, 'taxAmount' => 0,
						'lines' => [
							['accountNumber' => '7100', 'amount' => 2000.0, 'description' => 'Onderaanneming', 'taxCode' => 'reverse-charge'],
							['accountNumber' => '7110', 'amount' => 1000.0, 'description' => 'Machine uit Duitsland', 'taxCode' => 'intra-eu-acquisition'],
						],
						'state' => 'posted',
					],
					'APInvoice',
				],
			]
		);
		$stub = $this->fakeObjectService($rows);
		$stub->setSchema('BtwAangifte')->saveObject(
			['id' => 'ret-rc', 'administrationId' => 'adm-1', 'startDate' => '2026-07-01', 'endDate' => '2026-09-30', 'statusCode' => 'draft']
		);

		$totals = $this->buildService($stub)->deriveVATLines(
			returnId: 'ret-rc',
			administrationId: 'adm-1',
			startDate: '2026-07-01',
			endDate: '2026-09-30',
			regime: 'standard'
		);

		$byBox = $this->declarationsByBox($stub);
		ksort($byBox);
		self::assertSame(['2a', '4b', '5b'], array_keys($byBox));
		self::assertSame(2000.0, $byBox['2a']['totalTaxableAmount']);
		self::assertSame(1000.0, $byBox['4b']['totalTaxableAmount']);
		self::assertSame('reverse-charge', $byBox['2a']['type']);
		// Task 1.2: the VAT is owed next to the base and deducted in 5b, so the net is nil.
		self::assertSame(420.0, $byBox['2a']['totalVATAmount']);
		self::assertSame(210.0, $byBox['4b']['totalVATAmount']);
		self::assertSame(630.0, $byBox['5b']['totalVATAmount']);
		self::assertSame(630.0, $totals['totalVATCollected']);
		self::assertSame(630.0, $totals['totalVATPaid']);
		self::assertSame(3000.0, $totals['totalTaxableAmount']);
		foreach ($stub->dump('VATLine') as $line) {
			self::assertTrue($line['reverseChargeApplicable']);
		}
	}//end testAReverseChargedPurchaseDeclaresItsBaseInTheBoxOfItsTariff()

	/**
	 * A credit note books its sale lines on the opposite side, so it lowers
	 * the box instead of adding to it.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-20-tax-vat-return-from-books/tasks.md#task-2.1
	 */
	public function testALineBookedOnTheOppositeSideLowersItsBox(): void {
		$rows = $this->postedByTheMapper($this->korenbloemQ3());
		$rows['GLTransaction'][] = [
			'id' => 'gl-cn', 'transactionNumber' => 'CN-1', 'postingDate' => '2026-09-10', 'periodId' => '2026-09',
			'currency' => 'EUR', 'description' => 'Creditnota', 'state' => 'posted', 'administrationId' => 'adm-kb',
		];
		foreach ([['8000', 1000.0, 'base'], ['2110', 90.0, 'vat']] as $index => [$account, $amount, $kind]) {
			$rows['GLLine'][] = [
				'id' => 'gl-cn-' . $index, 'transactionId' => 'gl-cn', 'lineNumber' => ($index + 1), 'accountNumber' => $account,
				'side' => 'debit', 'amount' => $amount, 'currency' => 'EUR', 'administrationId' => 'adm-kb',
				'vatTariffCode' => 'low', 'vatReturnBox' => '1b', 'vatAmountKind' => $kind,
			];
		}

		$stub = $this->fakeObjectService($rows);
		$this->buildService($stub)->createReturn(
			administrationId: 'adm-kb',
			span: ['period' => 'quarter', 'periodYear' => 2026, 'periodNumber' => 3],
			regime: 'standard'
		);

		$byBox = $this->declarationsByBox($stub);
		self::assertSame(9000.0, $byBox['1b']['totalTaxableAmount']);
		self::assertSame(810.0, $byBox['1b']['totalVATAmount']);
	}//end testALineBookedOnTheOppositeSideLowersItsBox()

	/**
	 * KOR regime short-circuits to zero totals (REQ-VAT-004).
	 *
	 * @return void
	 */
	public function testDeriveVATLinesKorRegimeZeroes(): void {
		$stub = $this->fakeObjectService();
		$service = $this->buildService($stub);
		$stub->setSchema('BtwAangifte')->saveObject(['id' => 'ret-kor', 'statusCode' => 'draft']);

		$totals = $service->deriveVATLines(
			returnId: 'ret-kor',
			administrationId: 'adm-1',
			startDate: '2026-01-01',
			endDate: '2026-03-31',
			regime: 'kor'
		);

		self::assertSame(0, $totals['lineCount']);
		self::assertSame(0.0, $totals['totalVATCollected']);
		self::assertSame(0.0, $totals['totalVATPaid']);
		self::assertSame([], $stub->dump('VATLine'));

	}//end testDeriveVATLinesKorRegimeZeroes()

	/**
	 * Empty GL produces zero totals and no lines.
	 *
	 * @return void
	 */
	public function testDeriveVATLinesEmptyGL(): void {
		$stub = $this->fakeObjectService();
		$service = $this->buildService($stub);
		$stub->setSchema('BtwAangifte')->saveObject(['id' => 'ret-empty', 'statusCode' => 'draft']);

		$totals = $service->deriveVATLines(
			returnId: 'ret-empty',
			administrationId: 'adm-1',
			startDate: '2026-01-01',
			endDate: '2026-03-31',
			regime: 'standard'
		);

		self::assertSame(0, $totals['lineCount']);
		self::assertSame(0.0, $totals['totalVATCollected']);
		self::assertSame(0.0, $totals['totalVATPaid']);

	}//end testDeriveVATLinesEmptyGL()

	/**
	 * submitReturn() runs the return's declared `submit` transition, never a
	 * direct statusCode write (OpenRegister refuses draft → submitted: the
	 * lifecycle takes `submit` to handed-off through FileVatReturnAction),
	 * and answers the return as the transition left it.
	 *
	 * @return void
	 */
	public function testSubmitReturnRunsTheSubmitTransition(): void {
		$stub = $this->fakeObjectService();
		$row = [
			'id' => 'ret-sub',
			'statusCode' => 'draft',
			'totalVATCollected' => 100.0,
			'totalVATPaid' => 50.0,
		];
		$runner = new CallbackTransitionRunner(
			static function (string $objectId, string $action) use ($stub, $row): void {
				$stub->setSchema('BtwAangifte')->saveObject(array_merge($row, ['statusCode' => 'handed-off', 'xbrlInstanceId' => 'xbrl-1']));
			}
		);
		$service = $this->buildService($stub, $runner);
		$stub->setSchema('BtwAangifte')->saveObject($row);

		$result = $service->submitReturn(returnId: 'ret-sub', userId: 'alice');

		self::assertSame([['ret-sub', 'submit']], $runner->runs);
		self::assertSame('handed-off', $result['statusCode']);
		self::assertSame('xbrl-1', $result['xbrlInstanceId']);

	}//end testSubmitReturnRunsTheSubmitTransition()

	/**
	 * Without a transition engine submitReturn() refuses and writes nothing.
	 *
	 * @return void
	 */
	public function testSubmitReturnWithoutATransitionEngineRefuses(): void {
		$stub = $this->fakeObjectService();
		$service = $this->buildService($stub);
		$stub->setSchema('BtwAangifte')->saveObject(['id' => 'ret-sub-0', 'statusCode' => 'draft']);

		try {
			$service->submitReturn(returnId: 'ret-sub-0', userId: 'alice');
			self::fail('submitReturn() ran without a transition engine.');
		} catch (\RuntimeException $e) {
			self::assertStringContainsString('transition engine', $e->getMessage());
		}

		self::assertSame('draft', $service->findReturn(returnId: 'ret-sub-0')['statusCode']);

		}//end testSubmitReturnWithoutATransitionEngineRefuses()

	/**
	 * submitReturn() rejects non-draft returns with a RuntimeException.
	 *
	 * @return void
	 */
	public function testSubmitReturnRejectsNonDraft(): void {
		$stub = $this->fakeObjectService();
		$service = $this->buildService($stub);
		$stub->setSchema('BtwAangifte')->saveObject(['id' => 'ret-sub-2', 'statusCode' => 'submitted']);

		$this->expectException(\RuntimeException::class);
		$service->submitReturn(returnId: 'ret-sub-2', userId: 'alice');

	}//end testSubmitReturnRejectsNonDraft()

	/**
	 * rebaseReturn() transitions submitted → draft, clears stamps, re-derives.
	 *
	 * @return void
	 */
	public function testRebaseReturnClearsAndRederives(): void {
		$stub = $this->fakeObjectService();
		$service = $this->buildService($stub);
		$stub->setSchema('BtwAangifte')->saveObject(
			[
				'id' => 'ret-reb',
				'administrationId' => 'adm-1',
				'startDate' => '2026-01-01',
				'endDate' => '2026-03-31',
				'regime' => 'standard',
				'statusCode' => 'submitted',
				'submissionDate' => '2026-04-25T10:00:00Z',
				'filingReference' => 'TBD-12345',
			]
		);
		$stub->setSchema('VATLine')->saveObject(['id' => 'line-old', 'returnId' => 'ret-reb', 'type' => 'collected', 'vatAmount' => 100.0]);

		$result = $service->rebaseReturn(returnId: 'ret-reb', userId: 'bob');

		self::assertSame('draft', $result['statusCode']);
		self::assertNull($result['submissionDate']);
		self::assertNull($result['filingReference']);
		self::assertCount(0, $stub->dump('VATLine'));

	}//end testRebaseReturnClearsAndRederives()
	/**
	 * The design's fiscal unity: Holding Voorbeeld B.V. represents Voorbeeld
	 * Bouw B.V. and Voorbeeld Installatie B.V. from 2026-01-01.
	 *
	 * @return array<string,mixed>
	 */
	private static function holdingUnity(): array {
		return [
			'id' => 'vfu-1', 'name' => 'Fiscale eenheid Holding Voorbeeld', 'administrationId' => 'adm-holding',
			'memberAdministrationIds' => ['adm-bouw', 'adm-installatie'], 'vatNumber' => 'NL001234567B01',
			'startDate' => '2026-01-01', 'endDate' => null,
		];
	}//end holdingUnity()

	/**
	 * Q3 2026 postings of the holding and its two members: a sale of the
	 * holding, a sale of Bouw and a purchase of Installatie, all at 21 percent.
	 *
	 * @return array<string,list<array<string,mixed>>>
	 */
	private function unityQ3(): array {
		$sale = static fn (string $id, string $administration, float $net): array => [
			[
				'id' => $id, 'invoiceNumber' => $id, 'invoiceDate' => '2026-08-14', 'administrationId' => $administration,
				'currency' => 'EUR', 'grossAmount' => ($net * 1.21), 'netAmount' => $net, 'vatAmount' => ($net * 0.21),
				'invoiceLines' => [['itemName' => 'Werk', 'netAmount' => $net, 'vatCategory' => 'S', 'vatRate' => 21]],
				'lifecycleState' => 'issued',
			],
			'ARInvoice',
		];
		$rows = $this->postedByTheMapper(
			[
				$sale('ar-h-1', 'adm-holding', 1000.0),
				$sale('ar-b-1', 'adm-bouw', 2000.0),
				[
					[
						'id' => 'ap-i-1', 'invoiceNumber' => 'INK-I-1', 'invoiceDate' => '2026-08-20', 'administrationId' => 'adm-installatie',
						'totalAmount' => 1210.0, 'taxAmount' => 210.0,
						'lines' => [['accountNumber' => '7000', 'amount' => 1000.0, 'description' => 'Materiaal', 'taxCode' => 'high']],
						'state' => 'posted',
					],
					'APInvoice',
				],
			]
		);
		$rows['VatFiscalUnity'] = [self::holdingUnity()];

		return $rows;
	}//end unityQ3()

	/**
	 * REQ-TVRB-003 "A holding files for two subsidiaries": the holding's
	 * return reads the lines of both members, every VAT line names the
	 * administration it came from, and the return carries the unity, its VAT
	 * number and a subtotal per administration that add up to the total.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-20-tax-vat-return-from-books/tasks.md#task-5.1
	 */
	public function testTheRepresentativesReturnIncludesEveryMemberWithASubtotalEach(): void {
		$stub = $this->fakeObjectService($this->unityQ3());

		$created = $this->buildService($stub)->createReturn(
			administrationId: 'adm-holding',
			span: ['period' => 'quarter', 'periodYear' => 2026, 'periodNumber' => 3],
			regime: 'standard'
		);

		self::assertSame('vfu-1', $created['fiscalUnityId']);
		self::assertSame('NL001234567B01', $created['vatNumber']);
		self::assertSame(630.0, (float)$created['totalVATCollected']);
		self::assertSame(210.0, (float)$created['totalVATPaid']);
		self::assertSame(
			[
				[
					'administrationId' => 'adm-holding',
					'totalVATCollected' => 210.0,
					'totalVATPaid' => 0.0,
					'vatBalance' => -210.0,
					'totalTaxableAmount' => 1000.0,
				],
				[
					'administrationId' => 'adm-bouw',
					'totalVATCollected' => 420.0,
					'totalVATPaid' => 0.0,
					'vatBalance' => -420.0,
					'totalTaxableAmount' => 2000.0,
				],
				[
					'administrationId' => 'adm-installatie',
					'totalVATCollected' => 0.0,
					'totalVATPaid' => 210.0,
					'vatBalance' => 210.0,
					'totalTaxableAmount' => 0.0,
				],
			],
			$created['memberSubtotals']
		);

		$sources = array_map(static fn (array $l): string => $l['sourceAdministrationId'], $stub->dump('VATLine'));
		self::assertSame(['adm-holding', 'adm-holding', 'adm-bouw', 'adm-bouw', 'adm-installatie'], $sources);
		foreach ($stub->dump('VATLine') as $line) {
			self::assertSame('adm-holding', $line['administrationId']);
			self::assertSame([], RegisterSchema::errors(slug: 'VATLine', object: $line));
		}

		self::assertSame([], RegisterSchema::errors(slug: 'BtwAangifte', object: $stub->dump('BtwAangifte')[0]));
		self::assertSame([], RegisterSchema::errors(slug: 'VatFiscalUnity', object: self::holdingUnity()));
	}//end testTheRepresentativesReturnIncludesEveryMemberWithASubtotalEach()

	/**
	 * Preparing a return for a member in a period the unity covers is refused
	 * and names the unity; nothing is written.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-20-tax-vat-return-from-books/tasks.md#task-5.1
	 */
	public function testAMemberCannotPrepareItsOwnReturnWhileTheUnityRuns(): void {
		$stub = $this->fakeObjectService($this->unityQ3());

		try {
			$this->buildService($stub)->createReturn(
				administrationId: 'adm-bouw',
				span: ['period' => 'quarter', 'periodYear' => 2026, 'periodNumber' => 3],
				regime: 'standard'
			);
			self::fail('A member prepared its own return.');
		} catch (VatFiscalUnityMemberException $e) {
			self::assertSame('Fiscale eenheid Holding Voorbeeld', $e->unityName);
			self::assertStringContainsString('Fiscale eenheid Holding Voorbeeld', $e->getMessage());
		}

		self::assertSame([], $stub->dump('BtwAangifte'));
		self::assertSame([], $stub->dump('VATLine'));
	}//end testAMemberCannotPrepareItsOwnReturnWhileTheUnityRuns()

	/**
	 * Before the unity starts, a member files its own return of its own
	 * lines, and the holding's return reads only the holding.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-20-tax-vat-return-from-books/tasks.md#task-5.1
	 */
	public function testAPeriodOutsideTheUnityIsPreparedPerAdministration(): void {
		$rows = $this->unityQ3();
		$rows['VatFiscalUnity'][0]['startDate'] = '2026-10-01';
		$stub = $this->fakeObjectService($rows);

		$member = $this->buildService($stub)->createReturn(
			administrationId: 'adm-bouw',
			span: ['period' => 'quarter', 'periodYear' => 2026, 'periodNumber' => 3],
			regime: 'standard'
		);

		self::assertArrayNotHasKey('fiscalUnityId', $member);
		self::assertArrayNotHasKey('memberSubtotals', $member);
		self::assertSame(420.0, (float)$member['totalVATCollected']);
		self::assertSame(['adm-bouw', 'adm-bouw'], array_map(static fn (array $l): string => $l['sourceAdministrationId'], $stub->dump('VATLine')));
	}//end testAPeriodOutsideTheUnityIsPreparedPerAdministration()
	/**
	 * A monthly KOR return covers its calendar month and is numbered -KOR.
	 *
	 * @return void
	 */
	public function testAMonthlyKorReturnCoversItsMonth(): void {
		$stub = $this->fakeObjectService();

		$return = $this->buildService($stub)->createReturn(
			administrationId: 'adm-1',
			span: ['period' => 'month', 'periodYear' => 2028, 'periodNumber' => 2],
			regime: 'kor'
		);

		self::assertSame('NL-2028-M02-KOR', $return['returnNumber']);
		self::assertSame('2028-02-01', $return['startDate']);
		self::assertSame('2028-02-29', $return['endDate']);
	}//end testAMonthlyKorReturnCoversItsMonth()

	/**
	 * A yearly reverse-charge return covers the calendar year and is numbered -RC.
	 *
	 * @return void
	 */
	public function testAYearlyReverseChargeReturnCoversTheYear(): void {
		$stub = $this->fakeObjectService();

		$return = $this->buildService($stub)->createReturn(
			administrationId: 'adm-1',
			span: ['period' => 'year', 'periodYear' => 2026, 'periodNumber' => 1],
			regime: 'reverse-charge'
		);

		self::assertSame('NL-2026-Y-RC', $return['returnNumber']);
		self::assertSame('2026-01-01', $return['startDate']);
		self::assertSame('2026-12-31', $return['endDate']);
	}//end testAYearlyReverseChargeReturnCoversTheYear()

	/**
	 * A save that hands back no identifier aborts the return.
	 *
	 * @return void
	 */
	public function testCreateReturnRefusesASaveWithoutIdentifier(): void {
		$stub = new class {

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
				return $this;
			}//end setSchema()

			/**
			 * Nothing stored.
			 *
			 * @param array<string,mixed> $params Query.
			 *
			 * @return array<int,mixed>
			 */
			public function findAll(array $params = []): array {
				return [];
			}//end findAll()

			/**
			 * Echo the record without an id.
			 *
			 * @param array<string,mixed> $data Record.
			 *
			 * @return array<string,mixed>
			 */
			public function saveObject(array $data): array {
				return $data;
			}//end saveObject()
		};

		$this->expectException(\RuntimeException::class);
		$this->expectExceptionMessage('VATReturn save did not return an identifier.');
		$this->buildService($stub)->createReturn(
			administrationId: 'adm-1',
			span: ['period' => 'quarter', 'periodYear' => 2026, 'periodNumber' => 1],
			regime: 'standard'
		);
	}//end testCreateReturnRefusesASaveWithoutIdentifier()

	/**
	 * A draft with negative totals is not submitted.
	 *
	 * @return void
	 */
	public function testSubmitReturnRejectsNegativeTotals(): void {
		$stub = $this->fakeObjectService();
		$transitions = $this->createMock(ObjectTransitionRunnerInterface::class);
		$transitions->expects(self::never())->method('run');
		$service = $this->buildService($stub, $transitions);
		$stub->setSchema('BtwAangifte')->saveObject(['id' => 'ret-neg', 'statusCode' => 'draft', 'totalVATPaid' => -1]);

		$this->expectException(\RuntimeException::class);
		$this->expectExceptionMessage('VATReturn totals must be non-negative before submission.');
		$service->submitReturn(returnId: 'ret-neg', userId: 'alice');
	}//end testSubmitReturnRejectsNegativeTotals()

	/**
	 * An unknown return is reported as not found.
	 *
	 * @return void
	 */
	public function testSubmitReturnOfAnUnknownReturnIsNotFound(): void {
		$service = $this->buildService($this->fakeObjectService());

		$this->expectException(\RuntimeException::class);
		$this->expectExceptionMessage('BtwAangifte ret-missing not found');
		$service->submitReturn(returnId: 'ret-missing', userId: 'alice');
	}//end testSubmitReturnOfAnUnknownReturnIsNotFound()

	/**
	 * Only a submitted return can be rebased.
	 *
	 * @return void
	 */
	public function testRebaseReturnRejectsADraft(): void {
		$stub = $this->fakeObjectService();
		$service = $this->buildService($stub);
		$stub->setSchema('BtwAangifte')->saveObject(['id' => 'ret-d', 'statusCode' => 'draft']);

		$this->expectException(\RuntimeException::class);
		$this->expectExceptionMessage('VATReturn ret-d is draft, only submitted returns can be rebased.');
		$service->rebaseReturn(returnId: 'ret-d', userId: 'bob');
	}//end testRebaseReturnRejectsADraft()

	/**
	 * Rebasing drops the return's declarations along with its lines and
	 * leaves other returns' declarations alone.
	 *
	 * @return void
	 */
	public function testRebaseReturnPurgesItsDeclarations(): void {
		$stub = $this->fakeObjectService();
		$service = $this->buildService($stub);
		$stub->setSchema('BtwAangifte')->saveObject(
			['id' => 'ret-reb2', 'administrationId' => 'adm-1', 'startDate' => '2026-01-01', 'endDate' => '2026-03-31', 'statusCode' => 'submitted']
		);
		$stub->setSchema('VATDeclaration')->saveObject(['id' => 'decl-old', 'returnId' => 'ret-reb2', 'box' => '1a']);
		$stub->setSchema('VATDeclaration')->saveObject(['id' => 'decl-other', 'returnId' => 'ret-other', 'box' => '1a']);

		$service->rebaseReturn(returnId: 'ret-reb2', userId: 'bob');

		$ids = array_column($stub->dump('VATDeclaration'), 'id');
		self::assertNotContains('decl-old', $ids);
		self::assertContains('decl-other', $ids);
	}//end testRebaseReturnPurgesItsDeclarations()

	/**
	 * An entity whose jsonSerialize() is not an array is read via getObject().
	 *
	 * @return void
	 */
	public function testFindReturnReadsAnEntityThroughGetObject(): void {
		$entity = $this->createMock(\OCA\OpenRegister\Contract\ObjectEntityInterface::class);
		$entity->method('jsonSerialize')->willReturn(null);
		$entity->method('getObject')->willReturn(['id' => 'ret-e', 'statusCode' => 'draft']);
		$objectService = $this->createMock(\OCA\OpenRegister\Contract\ObjectServiceInterface::class);
		$objectService->method('setRegister')->willReturnSelf();
		$objectService->method('setSchema')->with('BtwAangifte')->willReturnSelf();
		$objectService->expects(self::once())->method('find')->with('ret-e')->willReturn($entity);
		$service = new VATReturnService(appConfig: $this->appConfig, logger: $this->logger, objectService: $objectService);

		self::assertSame(['id' => 'ret-e', 'statusCode' => 'draft'], $service->findReturn(returnId: 'ret-e'));
	}//end testFindReturnReadsAnEntityThroughGetObject()

	/**
	 * deleteReturn() deletes the BtwAangifte with that id in the configured register.
	 *
	 * @return void
	 */
	public function testDeleteReturnDeletesTheReturnInTheConfiguredRegister(): void {
		$objectService = $this->createMock(\OCA\OpenRegister\Contract\ObjectServiceInterface::class);
		$objectService->expects(self::once())->method('setRegister')->with('shillinq')->willReturnSelf();
		$objectService->expects(self::once())->method('setSchema')->with('BtwAangifte')->willReturnSelf();
		$objectService->expects(self::once())->method('deleteObject')
			->with(self::callback(static fn (ObjectDeletion $deletion): bool => $deletion->uuid === 'ret-del'));
		$service = new VATReturnService(appConfig: $this->appConfig, logger: $this->logger, objectService: $objectService);

		$service->deleteReturn(returnId: 'ret-del');
	}//end testDeleteReturnDeletesTheReturnInTheConfiguredRegister()
}//end class
