<?php

/**
 * RuleTestDataSeedRunTest — one seed pass backfills ledger, purchase, invoice and provider data.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use JsonSerializable;
use OCA\Shillinq\Service\RuleTestDataSeedRun;
use OCA\Shillinq\Standards\Checks\AmlBankingChecks;
use OCA\Shillinq\Standards\Checks\CbcrChecks;
use OCA\Shillinq\Standards\Checks\ChartOfAccountsChecks;
use OCA\Shillinq\Standards\Checks\ComplianceTailChecks;
use OCA\Shillinq\Standards\Checks\FinalTailChecks;
use OCA\Shillinq\Standards\Checks\FinancialStatementsChecks;
use OCA\Shillinq\Standards\Checks\GirChecks;
use OCA\Shillinq\Standards\Checks\IfrsUsGaapChecks;
use OCA\Shillinq\Standards\Checks\InvoiceMentionsTailChecks;
use OCA\Shillinq\Standards\Checks\InvoicingExtraChecks;
use OCA\Shillinq\Standards\Checks\InvoicingTailChecks;
use OCA\Shillinq\Standards\Checks\LedgerIntegrityChecks;
use OCA\Shillinq\Standards\Checks\NationalExtraTailChecks;
use OCA\Shillinq\Standards\Checks\NationalReportingTailChecks;
use OCA\Shillinq\Standards\Checks\OssIossChecks;
use OCA\Shillinq\Standards\Checks\PublicSectorIpsasGasbChecks;
use OCA\Shillinq\Standards\Checks\RemainingVatChecks;
use OCA\Shillinq\Standards\Checks\RemainingVatReturnFilingChecks;
use OCA\Shillinq\Standards\Checks\SustainabilityChecks;
use OCA\Shillinq\Standards\Checks\VatBbvLedgerTailChecks;
use OCA\Shillinq\Standards\Checks\VatChargeAndRateChecks;
use OCA\Shillinq\Standards\Checks\VatChecks;
use OCA\Shillinq\Standards\Checks\VatReturnChecks;
use OCA\Shillinq\Standards\RuleEngine;
use OCA\Shillinq\Standards\Support\SustainabilitySeedRows;
use OCA\Shillinq\Support\Cents;
use OCP\IUser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Covers OCA\Shillinq\Service\RuleTestDataSeedRun.
 */
#[CoversClass(RuleTestDataSeedRun::class)]
#[UsesClass(Cents::class)]
#[UsesClass(AmlBankingChecks::class)]
#[UsesClass(CbcrChecks::class)]
#[UsesClass(ChartOfAccountsChecks::class)]
#[UsesClass(ComplianceTailChecks::class)]
#[UsesClass(FinalTailChecks::class)]
#[UsesClass(FinancialStatementsChecks::class)]
#[UsesClass(GirChecks::class)]
#[UsesClass(IfrsUsGaapChecks::class)]
#[UsesClass(InvoiceMentionsTailChecks::class)]
#[UsesClass(InvoicingExtraChecks::class)]
#[UsesClass(InvoicingTailChecks::class)]
#[UsesClass(LedgerIntegrityChecks::class)]
#[UsesClass(NationalExtraTailChecks::class)]
#[UsesClass(NationalReportingTailChecks::class)]
#[UsesClass(OssIossChecks::class)]
#[UsesClass(PublicSectorIpsasGasbChecks::class)]
#[UsesClass(RemainingVatChecks::class)]
#[UsesClass(RemainingVatReturnFilingChecks::class)]
#[UsesClass(SustainabilityChecks::class)]
#[UsesClass(VatBbvLedgerTailChecks::class)]
#[UsesClass(VatChargeAndRateChecks::class)]
#[UsesClass(VatChecks::class)]
#[UsesClass(VatReturnChecks::class)]
#[UsesClass(RuleEngine::class)]
#[UsesTrait(SustainabilitySeedRows::class)]
final class RuleTestDataSeedRunTest extends TestCase {

	/**
	 * Warnings logged by the run under test.
	 *
	 * @var array<int, string>
	 */
	private array $warnings = [];

	/**
	 * Build an object-service double serving fixed rows per schema.
	 *
	 * Schemas absent from $rows throw on read; schemas in $failing throw on save.
	 *
	 * @param array<string, array> $rows    Rows per schema.
	 * @param array<string, array> $lines   GLLine rows per transactionId filter.
	 * @param array<int, string>   $failing Schemas whose save throws.
	 *
	 * @return object
	 */
	private static function objectService(array $rows, array $lines=[], array $failing=[]): object {
		return new class ($rows, $lines, $failing) {
			/**
			 * Recorded saves.
			 *
			 * @var array<int, array<string, mixed>>
			 */
			public array $saves = [];

			/**
			 * The selected schema.
			 *
			 * @var string
			 */
			private string $schema = '';

			/**
			 * Constructor.
			 *
			 * @param array $rows    Rows per schema.
			 * @param array $lines   GLLine rows per transactionId.
			 * @param array $failing Schemas whose save throws.
			 */
			public function __construct(private readonly array $rows, private readonly array $lines, private readonly array $failing) {
			}//end __construct()

			/**
			 * Select the register.
			 *
			 * @param string $register The register slug.
			 *
			 * @return self
			 */
			public function setRegister(string $register): self {
				return $this;
			}//end setRegister()

			/**
			 * Select the schema.
			 *
			 * @param string $schema The schema.
			 *
			 * @return self
			 */
			public function setSchema(string $schema): self {
				$this->schema = $schema;
				return $this;
			}//end setSchema()

			/**
			 * Serve the rows for the selected schema, or throw for an unknown one.
			 *
			 * @param array $query The query.
			 *
			 * @return array
			 */
			public function findAll(array $query): array {
				if (isset($query['filters']['transactionId']) === true) {
					return $this->lines[$query['filters']['transactionId']] ?? [];
				}

				if (array_key_exists($this->schema, $this->rows) === false) {
					throw new RuntimeException('unknown schema ' . $this->schema);
				}

				return $this->rows[$this->schema];
			}//end findAll()

			/**
			 * Record a save, or throw for a failing schema.
			 *
			 * @param array  $object        The object.
			 * @param object $options       The save options.
			 * @param bool   $_rbac         RBAC flag.
			 * @param bool   $_multitenancy Multitenancy flag.
			 *
			 * @return void
			 */
			public function saveObject(array $object, object $options, bool $_rbac, bool $_multitenancy): void {
				if (in_array($options->target->schema, $this->failing, true) === true) {
					throw new RuntimeException('save refused');
				}

				$this->saves[] = [
					'register' => $options->target->register,
					'schema' => $options->target->schema,
					'uuid' => $options->uuid,
					'user' => $options->actor->currentUser,
					'rbac' => $_rbac,
					'multitenancy' => $_multitenancy,
					'object' => $object,
				];
			}//end saveObject()
		};
	}//end objectService()

	/**
	 * Run the seeder against an object-service double.
	 *
	 * @param object     $service The object-service double.
	 * @param IUser|null $admin   The acting admin.
	 *
	 * @return array<string, int>
	 */
	private function runSeed(object $service, ?IUser $admin=null): array {
		$logger = $this->createMock(type: LoggerInterface::class);
		$logger->method('warning')->willReturnCallback(
			function (string $message): void {
				$this->warnings[] = $message;
			}
		);

		return (new RuleTestDataSeedRun(register: 'books', admin: $admin, objectService: $service, logger: $logger))->run();
	}//end runSeed()

	/**
	 * The saves made to one schema.
	 *
	 * @param object $service The object-service double.
	 * @param string $schema  The schema.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function savesTo(object $service, string $schema): array {
		return array_values(array_filter($service->saves, static fn (array $save): bool => $save['schema'] === $schema));
	}//end savesTo()

	/**
	 * An empty register adds nothing and logs that provider types cannot be read.
	 *
	 * @return void
	 */
	public function testEmptyRegisterAddsNothing(): void {
		$service = self::objectService(rows: ['GLTransaction' => [], 'APTransaction' => [], 'ARInvoice' => []]);

		self::assertSame(
			expected: [
				'sourceReferencesAdded' => 0,
				'linesAdded' => 0,
				'invoiceLinesAdded' => 0,
				'providerObjectsCreated' => 0,
				'providerFieldsAdded' => 0,
				'alreadyCompliant' => 0,
			],
			actual: $this->runSeed(service: $service)
		);
		self::assertSame(expected: [], actual: $service->saves);
		self::assertContains(
			needle: 'RuleTestDataSeeder: cannot probe CashTransaction for object seeding: unknown schema CashTransaction',
			haystack: $this->warnings
		);
		self::assertContains(needle: 'RuleTestDataSeeder: cannot load Account for provider seeding: unknown schema Account', haystack: $this->warnings);
	}//end testEmptyRegisterAddsNothing()

	/**
	 * A bare GL transaction gets a source reference and two balancing lines, as the admin, without RBAC.
	 *
	 * @return void
	 */
	public function testBackfillsATransaction(): void {
		$admin   = $this->createMock(type: IUser::class);
		$service = self::objectService(
			rows: [
				'GLTransaction' => [
					['id' => 'abcdef123456', 'transactionNumber' => 'TX-1', 'administrationId' => 'adm-1', '@self' => ['id' => 'abcdef123456']],
				],
				'APTransaction' => [],
				'ARInvoice' => [],
			]
		);

		$result = $this->runSeed(service: $service, admin: $admin);

		self::assertSame(expected: 1, actual: $result['sourceReferencesAdded']);
		self::assertSame(expected: 2, actual: $result['linesAdded']);
		self::assertSame(expected: 0, actual: $result['alreadyCompliant']);

		$updates = self::savesTo(service: $service, schema: 'GLTransaction');
		self::assertSame(expected: 'DOC-TX-1', actual: $updates[0]['object']['sourceReference']);
		self::assertSame(expected: 'abcdef123456', actual: $updates[0]['uuid']);
		self::assertArrayNotHasKey(key: '@self', array: $updates[0]['object']);
		self::assertSame(expected: 'books', actual: $updates[0]['register']);
		self::assertSame(expected: $admin, actual: $updates[0]['user']);
		self::assertFalse(condition: $updates[0]['rbac']);
		self::assertFalse(condition: $updates[0]['multitenancy']);

		$lines = self::savesTo(service: $service, schema: 'GLLine');
		self::assertCount(expectedCount: 2, haystack: $lines);
		self::assertSame(
			expected: [
				'transactionId' => 'TX-1',
				'administrationId' => 'adm-1',
				'lineNumber' => 1,
				'accountNumber' => '1000',
				'side' => 'debit',
				'amount' => 100.00,
				'currency' => 'EUR',
				'description' => 'rules test-data seeder',
			],
			actual: $lines[0]['object']
		);
		self::assertNull(actual: $lines[0]['uuid']);
		self::assertSame(expected: '8000', actual: $lines[1]['object']['accountNumber']);
		self::assertSame(expected: 'credit', actual: $lines[1]['object']['side']);
		self::assertSame(expected: 2, actual: $lines[1]['object']['lineNumber']);
	}//end testBackfillsATransaction()

	/**
	 * Without a number the id prefix is the reference and the id names the lines.
	 *
	 * @return void
	 */
	public function testTransactionWithoutNumberFallsBackToTheId(): void {
		$service = self::objectService(
			rows: ['GLTransaction' => [['@self' => ['id' => 'abcdef123456'], 'currency' => 'USD']], 'APTransaction' => [], 'ARInvoice' => []]
		);

		$this->runSeed(service: $service);

		$updates = self::savesTo(service: $service, schema: 'GLTransaction');
		$lines   = self::savesTo(service: $service, schema: 'GLLine');
		self::assertSame(expected: 'DOC-abcdef12', actual: $updates[0]['object']['sourceReference']);
		self::assertSame(expected: 'abcdef123456', actual: $lines[0]['object']['transactionId']);
		self::assertSame(expected: 'USD', actual: $lines[0]['object']['currency']);
	}//end testTransactionWithoutNumberFallsBackToTheId()

	/**
	 * A referenced transaction with two lines under its number is already compliant,
	 * so a seeder run on compliant data adds nothing and reports it as such.
	 *
	 * @spec openspec/specs/bookkeeping-rule-engine/spec.md#scenario-seeder-is-idempotent
	 *
	 * @return void
	 */
	public function testCompliantTransactionIsLeftAlone(): void {
		$service = self::objectService(
			rows: [
				'GLTransaction' => [['id' => 'tx-uuid', 'transactionNumber' => 'TX-2', 'sourceReference' => 'INV-9']],
				'APTransaction' => [],
				'ARInvoice' => [],
			],
			lines: ['TX-2' => [['id' => 'l1'], ['id' => 'l2']]]
		);

		$result = $this->runSeed(service: $service);

		self::assertSame(expected: 0, actual: $result['sourceReferencesAdded']);
		self::assertSame(expected: 0, actual: $result['linesAdded']);
		self::assertSame(expected: 1, actual: $result['alreadyCompliant']);
		self::assertSame(expected: [], actual: self::savesTo(service: $service, schema: 'GLLine'));
	}//end testCompliantTransactionIsLeftAlone()

	/**
	 * Purchases without a document URI get one from the invoice number or the id prefix.
	 *
	 * @return void
	 */
	public function testBackfillsPurchaseUris(): void {
		$done    = new class () implements JsonSerializable {
			/**
			 * The row data.
			 *
			 * @return array
			 */
			public function jsonSerialize(): array {
				return ['id' => 'ap-0', 'sourceDocumentUri' => 'doc://ap/X'];
			}//end jsonSerialize()
		};
		$service = self::objectService(
			rows: [
				'GLTransaction' => [],
				'APTransaction' => [$done, ['id' => 'ap-1', 'invoiceNumber' => 'PINV-1'], ['id' => '12345678901']],
				'ARInvoice' => [],
			]
		);

		$result = $this->runSeed(service: $service);

		self::assertSame(expected: 2, actual: $result['sourceReferencesAdded']);
		self::assertSame(expected: 1, actual: $result['alreadyCompliant']);
		$uris = array_column(array_column(self::savesTo(service: $service, schema: 'APTransaction'), 'object'), 'sourceDocumentUri');
		self::assertSame(expected: 'doc://ap/PINV-1', actual: $uris[0]);
		self::assertSame(expected: 'doc://ap/12345678', actual: $uris[1]);
	}//end testBackfillsPurchaseUris()

	/**
	 * An invoice without structure gets one standard-rated line, breakdown and party defaults.
	 *
	 * @return void
	 */
	public function testStructuresAStandardRatedInvoice(): void {
		$service = self::objectService(
			rows: [
				'GLTransaction' => [],
				'APTransaction' => [],
				'ARInvoice' => [['id' => 'ar-1', 'netAmount' => 200, 'vatAmount' => 42, 'invoiceDate' => '2026-05-01', 'sellerName' => 'Own B.V.']],
			]
		);

		$result = $this->runSeed(service: $service);

		self::assertSame(expected: 1, actual: $result['invoiceLinesAdded']);
		$invoice = self::savesTo(service: $service, schema: 'ARInvoice')[0]['object'];
		self::assertSame(expected: 'S', actual: $invoice['invoiceLines'][0]['vatCategory']);
		self::assertSame(expected: 21.0, actual: $invoice['invoiceLines'][0]['vatRate']);
		self::assertSame(expected: 200.0, actual: $invoice['invoiceLines'][0]['netAmount']);
		self::assertSame(
			expected: ['category' => 'S', 'taxableAmount' => 200.0, 'taxAmount' => 42.0, 'rate' => 21.0],
			actual: $invoice['vatBreakdown'][0]
		);
		self::assertSame(expected: 200.0, actual: $invoice['lineNetTotal']);
		self::assertSame(expected: 0, actual: $invoice['allowancesTotal']);
		self::assertSame(expected: '380', actual: $invoice['invoiceTypeCode']);
		self::assertSame(expected: '2026-05-01', actual: $invoice['supplyDate']);
		self::assertSame(expected: 'Own B.V.', actual: $invoice['sellerName']);
		self::assertSame(expected: 'NL123456789B01', actual: $invoice['sellerVatId']);
	}//end testStructuresAStandardRatedInvoice()

	/**
	 * A zero-VAT invoice is zero-rated, and a fully structured invoice is left alone.
	 *
	 * @return void
	 */
	public function testZeroRatedAndCompliantInvoices(): void {
		$full    = [
			'id' => 'ar-0',
			'invoiceLines' => [['vatRate' => 21]],
			'allowancesTotal' => 0,
			'sellerVatId' => 'NL1',
			'invoiceTypeCode' => '380',
		];
		$service = self::objectService(rows: ['GLTransaction' => [], 'APTransaction' => [], 'ARInvoice' => [$full, ['id' => 'ar-2', 'netAmount' => 50]]]);

		$result = $this->runSeed(service: $service);

		self::assertSame(expected: 1, actual: $result['invoiceLinesAdded']);
		self::assertSame(expected: 1, actual: $result['alreadyCompliant']);
		$invoice = self::savesTo(service: $service, schema: 'ARInvoice')[0]['object'];
		self::assertSame(expected: 'ar-2', actual: $invoice['id']);
		self::assertSame(expected: ['Z', 0.0], actual: [$invoice['invoiceLines'][0]['vatCategory'], $invoice['invoiceLines'][0]['vatRate']]);
		self::assertSame(expected: '2026-06-21', actual: $invoice['supplyDate']);
	}//end testZeroRatedAndCompliantInvoices()

	/**
	 * A failed save adds nothing and logs the failure.
	 *
	 * @return void
	 */
	public function testFailedSaveIsLoggedAndNotCounted(): void {
		$service = self::objectService(
			rows: ['GLTransaction' => [['id' => 'tx-1', 'transactionNumber' => 'TX-1']], 'APTransaction' => [], 'ARInvoice' => []],
			failing: ['GLTransaction', 'GLLine']
		);

		$result = $this->runSeed(service: $service);

		self::assertSame(expected: 0, actual: $result['sourceReferencesAdded']);
		self::assertSame(expected: 0, actual: $result['linesAdded']);
		self::assertSame(expected: 1, actual: $result['alreadyCompliant'], message: 'a transaction with nothing added counts as compliant');
		self::assertContains(needle: 'RuleTestDataSeeder: sourceReference update failed for tx-1: save refused', haystack: $this->warnings);
		self::assertContains(needle: 'RuleTestDataSeeder: GLLine create failed for TX-1: save refused', haystack: $this->warnings);
	}//end testFailedSaveIsLoggedAndNotCounted()

	/**
	 * An empty provider object type gets the provider's sample objects.
	 *
	 * @return void
	 */
	public function testSeedsSamplesForAnEmptyProviderType(): void {
		$samples = (RuleEngine::providerSeedObjects()['CashTransaction'] ?? []);
		self::assertNotSame(expected: [], actual: $samples);
		$service = self::objectService(rows: ['GLTransaction' => [], 'APTransaction' => [], 'ARInvoice' => [], 'CashTransaction' => []]);

		$result = $this->runSeed(service: $service);

		self::assertSame(expected: count($samples), actual: $result['providerObjectsCreated']);
		self::assertSame(expected: $samples, actual: array_column(self::savesTo(service: $service, schema: 'CashTransaction'), 'object'));
	}//end testSeedsSamplesForAnEmptyProviderType()

	/**
	 * Provider fields are filled only where blank; a row with every field set is not saved.
	 *
	 * @return void
	 */
	public function testBackfillsBlankProviderFields(): void {
		$fields = (RuleEngine::providerSeedSpecs()['Account'] ?? []);
		self::assertNotSame(expected: [], actual: $fields);
		$field    = array_key_first($fields);
		$complete = ['id' => 'acc-2'] + array_fill_keys(array_keys($fields), 'set');
		$service  = self::objectService(
			rows: [
				'GLTransaction' => [],
				'APTransaction' => [],
				'ARInvoice' => [],
				'Account' => [['id' => 'acc-1', $field => '  ', '@self' => ['id' => 'acc-1']], $complete],
			]
		);

		$result = $this->runSeed(service: $service);

		self::assertSame(expected: 1, actual: $result['providerFieldsAdded']);
		$saved = self::savesTo(service: $service, schema: 'Account')[0];
		self::assertSame(expected: 'acc-1', actual: $saved['uuid']);
		self::assertSame(expected: $fields[$field], actual: $saved['object'][$field]);
		self::assertArrayNotHasKey(key: '@self', array: $saved['object']);
	}//end testBackfillsBlankProviderFields()
}//end class
