<?php

/**
 * Scenarios of invoice-from-time-and-expense that posting an invoice decides:
 * the obligation it opens and the journal it books.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Scenario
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

namespace OCA\Shillinq\Tests\Unit\Scenario;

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
use OCA\Shillinq\Tests\Support\BacksObjectService;
use OCA\Shillinq\Tests\Unit\Service\Support\DuckObjectServiceAdapter;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Posts invoices through the real service over a store that records every save.
 */
#[CoversClass(\OCA\Shillinq\Service\InvoiceGenerationService::class)]
#[UsesClass(\OCA\Shillinq\Service\BillableInvoiceRecords::class)]
#[UsesClass(\OCA\Shillinq\Support\RegisterSlug::class)]
#[UsesClass(\OCA\Shillinq\Service\BillableRateService::class)]
#[UsesClass(\OCA\Shillinq\Service\RateCardResolver::class)]
#[UsesClass(\OCA\Shillinq\Service\RetainerResolver::class)]
#[UsesClass(\OCA\Shillinq\Support\Cents::class)]
// phpcs:disable CustomSniffs.Functions.NamedParameters
final class InvoicePostingScenariosTest extends TestCase {
	use BacksObjectService;

	/**
	 * Every save the service made, as [schema, row].
	 *
	 * @var array<int,array{0:string,1:array<string,mixed>}>
	 */
	private array $saves = [];

	/**
	 * Build the service over a recording store.
	 *
	 * @return InvoiceGenerationService
	 */
	private function service(): InvoiceGenerationService {
		$this->saves = [];
		$saves       = &$this->saves;
		$duck        = new class($saves) {

			/**
			 * Current schema.
			 *
			 * @var string
			 */
			private string $schema = '';

			/**
			 * Constructor.
			 *
			 * @param array<int,mixed> $saves The shared save log.
			 */
			public function __construct(private array &$saves) {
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
			 * Record the row and echo it back with an id.
			 *
			 * @param array<string,mixed> $object Row.
			 *
			 * @return array<string,mixed>
			 */
			public function saveObject(array $object): array {
				$this->saves[] = [$this->schema, $object];
				if (isset($object['id']) === false) {
					$object['id'] = 'new-' . count($this->saves);
				}

				return $object;
			}//end saveObject()
		};
		$store = new DuckObjectServiceAdapter($duck);

		$container = $this->createMock(ContainerInterface::class);
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(static fn (string $app, string $key, string $default = ''): string => $default);
		$logger = $this->createMock(LoggerInterface::class);

		return new InvoiceGenerationService(
			$appConfig,
			$logger,
			new RateCardResolver($this->objectServiceBackedBy($container), $appConfig, $logger),
			new RetainerResolver($this->objectServiceBackedBy($container), $appConfig, $logger),
			new BillingModelEngine(),
			$this->createConfiguredMock(
				InvoiceDeduplicationService::class,
				['deduplicateSourceIds' => ['hasConflicts' => false, 'conflicts' => []]]
			),
			$this->createMock(VATCalculationService::class),
			new UsageRatingCalculator(),
			objectService: $store,
			billedReadings: $this->createMock(BilledReadings::class),
			passThrough: $this->createMock(PassThroughBilling::class),
			billableRates: new BillableRateService(
				objectService: $store,
				registerLocation: $this->createConfiguredMock(RegisterLocation::class, ['getRegisterSlug' => 'shillinq']),
				timeFactory: $this->createMock(ITimeFactory::class),
			),
		);

	}//end service()

	/**
	 * The rows saved to one schema.
	 *
	 * @param string $schema The schema.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function savedTo(string $schema): array {
		$rows = [];
		foreach ($this->saves as [$saved, $row]) {
			if ($saved === $schema) {
				$rows[] = $row;
			}
		}

		return $rows;

	}//end savedTo()

	/**
	 * Posting a draft marks it posted and opens one obligation for the gross amount.
	 *
	 * @return void
	 */
	public function testPostingADraftOpensAnObligationForTheGrossAmount(): void {
		$service = $this->service();

		$posted = $service->postInvoice(
			[
				'id' => 'inv-1',
				'administrationId' => 'adm-1',
				'invoiceNumber' => '2026-001',
				'status' => 'draft',
				'billingModel' => 't_and_m',
				'customerId' => 'client-bv',
				'grossAmount' => 10000,
				'dueDate' => '2026-06-20',
			]
		);

		self::assertSame('posted', $posted['status']);
		self::assertTrue($posted['posted']);
		$obligations = $this->savedTo('Obligation');
		self::assertCount(1, $obligations);
		self::assertSame('OBL-2026-001', $obligations[0]['obligationNumber']);
		self::assertSame(10000.0, $obligations[0]['amount']);
		self::assertSame('client-bv', $obligations[0]['customerId']);
		self::assertSame('2026-06-20', $obligations[0]['dueDate']);
		self::assertSame('inv-1', $obligations[0]['invoiceId']);
		self::assertSame($posted['obligationId'], 'new-1');

	}//end testPostingADraftOpensAnObligationForTheGrossAmount()

	/**
	 * The journal of a posted invoice: debit receivables, credit the model's revenue and the VAT.
	 *
	 * @return void
	 */
	public function testTheJournalDebitsReceivablesAndCreditsRevenueAndVat(): void {
		$cases = [
			't_and_m' => ['4100', 8000.0, 1680.0, 9680.0],
			'fixed_fee' => ['4200', 40000.0, 8400.0, 48400.0],
		];
		foreach ($cases as $model => [$revenue, $net, $vat, $gross]) {
			$service = $this->service();
			$service->postInvoice(
				[
					'id' => 'inv-' . $model,
					'administrationId' => 'adm-1',
					'invoiceNumber' => 'F-' . $model,
					'status' => 'draft',
					'billingModel' => $model,
					'netAmount' => $net,
					'vatAmount' => $vat,
					'grossAmount' => $gross,
				]
			);

			$journals = $this->savedTo('GLTransaction');
			self::assertCount(1, $journals, $model);
			self::assertTrue($journals[0]['isBalanced'], $model);
			self::assertSame(
				[
					['1130', (int) round($gross * 100), 0],
					[$revenue, 0, (int) round($net * 100)],
					['1150', 0, (int) round($vat * 100)],
				],
				array_map(
					static fn (array $line): array => [$line['accountNumber'], $line['debitCents'], $line['creditCents']],
					$journals[0]['postings']
				),
				$model
			);
		}

	}//end testTheJournalDebitsReceivablesAndCreditsRevenueAndVat()
}//end class
