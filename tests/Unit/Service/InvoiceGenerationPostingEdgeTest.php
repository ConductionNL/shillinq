<?php

/**
 * Edge-case tests for InvoiceGenerationService validation, posting and net
 * amount totals.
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
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\Shillinq\Service\Billing\PassThroughBilling;
use OCA\Shillinq\Service\BillableRateService;
use OCA\Shillinq\Service\BillingModelEngine;
use OCA\Shillinq\Service\InvoiceDeduplicationService;
use OCA\Shillinq\Service\InvoiceGenerationService;
use OCA\Shillinq\Service\RateCardResolver;
use OCA\Shillinq\Service\RegisterLocation;
use OCA\Shillinq\Service\RetainerResolver;
use OCA\Shillinq\Service\Usage\BilledReadings;
use OCA\Shillinq\Service\UsageRatingCalculator;
use OCA\Shillinq\Service\VATCalculationService;
use OCA\Shillinq\Tests\Unit\Service\Support\DuckObjectServiceAdapter;
use OCA\Shillinq\Tests\Support\BacksObjectService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Pins validateInvoice() conflict messages, the fail-soft obligation and
 * journal saves of postInvoice(), and calculateNetAmount().
 */
#[CoversClass(\OCA\Shillinq\Service\InvoiceGenerationService::class)]
#[UsesClass(\OCA\Shillinq\Service\BillableInvoiceRecords::class)]
#[UsesClass(\OCA\Shillinq\Support\RegisterSlug::class)]
#[UsesClass(\OCA\Shillinq\Service\BillableRateService::class)]
#[UsesClass(\OCA\Shillinq\Service\RateCardResolver::class)]
#[UsesClass(\OCA\Shillinq\Service\RetainerResolver::class)]
#[UsesClass(\OCA\Shillinq\Support\Cents::class)]
// phpcs:disable CustomSniffs.Functions.NamedParameters
final class InvoiceGenerationPostingEdgeTest extends TestCase {
	use BacksObjectService;


	/**
	 * Deduplication mock.
	 *
	 * @var InvoiceDeduplicationService&MockObject
	 */
	private InvoiceDeduplicationService&MockObject $deduper;

	/**
	 * Logger mock.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * Pass-through billing mock.
	 *
	 * @var PassThroughBilling&MockObject
	 */
	private PassThroughBilling&MockObject $passThrough;

	/**
	 * Build the service over a store that fails saves on the given schemas.
	 *
	 * @param array<int,string> $failingSchemas Schemas whose save throws.
	 *
	 * @return InvoiceGenerationService
	 */
	private function service(array $failingSchemas = []): InvoiceGenerationService {
		$duck = new class($failingSchemas) {

			/**
			 * Current schema.
			 *
			 * @var string
			 */
			private string $schema = '';

			/**
			 * Constructor.
			 *
			 * @param array<int,string> $failing Failing schemas.
			 */
			public function __construct(private array $failing) {
			}//end __construct()

			/**
			 * Set register.
			 *
			 * @param string $register Register.
			 *
			 * @return static
			 */
			public function setRegister(string $register): static {
				return $this;
			}//end setRegister()

			/**
			 * Set schema.
			 *
			 * @param string $schema Schema.
			 *
			 * @return static
			 */
			public function setSchema(string $schema): static {
				$this->schema = $schema;
				return $this;
			}//end setSchema()

			/**
			 * Throw for a failing schema, else echo the row back.
			 *
			 * @param array<string,mixed> $object Row.
			 *
			 * @return array<string,mixed>
			 */
			public function saveObject(array $object): array {
				if (in_array($this->schema, $this->failing, true) === true) {
					throw new RuntimeException($this->schema . ' unavailable');
				}

				return $object;
			}//end saveObject()
		};
		$store = new DuckObjectServiceAdapter($duck);

		$container = $this->createMock(ContainerInterface::class);
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(static fn (string $app, string $key, string $default = ''): string => $default);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->deduper = $this->createMock(InvoiceDeduplicationService::class);
		$this->passThrough = $this->createMock(PassThroughBilling::class);

		return new InvoiceGenerationService(
			$appConfig,
			$this->logger,
			new RateCardResolver($this->objectServiceBackedBy($container), $appConfig, $this->logger),
			new RetainerResolver($this->objectServiceBackedBy($container), $appConfig, $this->logger),
			new BillingModelEngine(),
			$this->deduper,
			$this->createMock(VATCalculationService::class),
			new UsageRatingCalculator(),
			objectService: $store,
			billedReadings: $this->createMock(BilledReadings::class),
			passThrough: $this->passThrough,
			billableRates: new BillableRateService(
				objectService: $store,
				registerLocation: $this->createConfiguredMock(RegisterLocation::class, ['getRegisterSlug' => 'shillinq']),
				timeFactory: $this->createMock(ITimeFactory::class),
			),
		);

	}//end service()

	/**
	 * Every conflict reported by the deduplicator becomes a readable error,
	 * with the invoice's own id excluded from the lookup.
	 *
	 * @return void
	 */
	public function testConflictsBecomeValidationErrors(): void {
		$service = $this->service();
		$this->deduper->expects(self::once())->method('deduplicateSourceIds')
			->with('adm-1', ['te-1', '7'], ['ex-1'], 'inv-1')
			->willReturn(
				[
					'hasConflicts' => true,
					'conflicts' => [
						['invoiceId' => 'i-2', 'invoiceNumber' => 'F-2', 'status' => 'posted', 'timeEntryIds' => ['te-1', '7'], 'expenseIds' => []],
						['invoiceId' => 'i-3', 'invoiceNumber' => 'F-3', 'status' => 'draft', 'timeEntryIds' => [], 'expenseIds' => ['ex-1']],
					],
				]
			);

		$result = $service->validateInvoice(
			['@self' => ['id' => 'inv-1'], 'administrationId' => 'adm-1', 'timeEntryIds' => ['te-1', 7], 'expenseIds' => ['ex-1']]
		);

		self::assertSame(
			[
				'valid' => false,
				'errors' => [
					'Conflict with invoice F-2 (posted): 2 time + 0 expense overlap',
					'Conflict with invoice F-3 (draft): 0 time + 1 expense overlap',
				],
			],
			$result
		);

	}//end testConflictsBecomeValidationErrors()

	/**
	 * A failing Obligation and GLTransaction save are logged and posting
	 * still completes, without an obligation id.
	 *
	 * @return void
	 */
	public function testPostingSurvivesFailingObligationAndJournalSaves(): void {
		$service = $this->service(['Obligation', 'GLTransaction']);
		$this->deduper->method('deduplicateSourceIds')->willReturn(['hasConflicts' => false, 'conflicts' => []]);
		$warnings = [];
		$this->logger->method('warning')->willReturnCallback(
			static function (string $message) use (&$warnings): void {
				$warnings[] = $message;
			}
		);
		$this->passThrough->expects(self::once())->method('markBilledClaims')
			->with(self::callback(static fn (array $invoice): bool => $invoice['status'] === 'posted' && $invoice['obligationId'] === null));

		$posted = $service->postInvoice(
			['id' => 'inv-1', 'administrationId' => 'adm-1', 'invoiceNumber' => 'F-1', 'status' => 'draft', 'grossAmount' => 12100]
		);

		self::assertSame('posted', $posted['status']);
		self::assertTrue($posted['posted']);
		self::assertNull($posted['obligationId']);
		self::assertSame(
			[
				'Obligation save failed (schema may not be present yet): Obligation unavailable',
				'GL posting failed (continuing): GLTransaction unavailable',
			],
			$warnings
		);

	}//end testPostingSurvivesFailingObligationAndJournalSaves()

	/**
	 * Net amount sums integer cents, falling back to the decimal cost amount.
	 *
	 * @return void
	 */
	public function testCalculateNetAmountSumsCents(): void {
		self::assertSame(0, $this->service()->calculateNetAmount([]));
		self::assertSame(
			150 + 256 + 0,
			$this->service()->calculateNetAmount([['costAmountCents' => 150], ['costAmount' => '2.555'], ['description' => 'free']])
		);

	}//end testCalculateNetAmountSumsCents()
}//end class
