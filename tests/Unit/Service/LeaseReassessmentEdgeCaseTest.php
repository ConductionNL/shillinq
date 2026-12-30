<?php

/**
 * Edge-case tests for LeaseReassessmentService: impairment reversal and
 * no-op, source-lease fallbacks and fail-soft persistence.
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
 * @spec openspec/specs/bookkeeping-lease-reassessment/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Shillinq\Service\ExemptLeaseReclassificationBooking;
use OCA\Shillinq\Service\LeaseAmortizationCalculator;
use OCA\Shillinq\Service\LeaseDecideskWebhookService;
use OCA\Shillinq\Service\LeaseReassessmentService;
use OCA\Shillinq\Tests\Unit\Service\Support\DuckObjectServiceAdapter;
use OCP\IAppConfig;
use OCA\Shillinq\Service\LeaseTermsChange;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Pins the LeaseReassessmentService branches the main suite does not reach.
 */
#[CoversClass(\OCA\Shillinq\Service\LeaseReassessmentService::class)]
#[UsesClass(\OCA\Shillinq\Service\LeaseAmortizationCalculator::class)]
#[UsesClass(\OCA\Shillinq\Service\LeaseEventRequest::class)]
#[UsesClass(\OCA\Shillinq\Service\LeaseRouSubtype::class)]
#[UsesClass(\OCA\Shillinq\Service\LeaseRemeasurementRun::class)]
#[UsesClass(\OCA\Shillinq\Service\LeaseRecords::class)]
#[UsesClass(\OCA\Shillinq\Support\RegisterSlug::class)]
#[UsesClass(\OCA\Shillinq\Util\ObjectRows::class)]
#[UsesClass(\OCA\Shillinq\Support\Cents::class)]
// phpcs:disable CustomSniffs.Functions.NamedParameters
#[UsesClass(LeaseTermsChange::class)]
final class LeaseReassessmentEdgeCaseTest extends TestCase {

	/**
	 * Logger mock.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * Build the service over a stub store.
	 *
	 * @param array<int,array<string,mixed>> $leases       Seeded leases.
	 * @param bool                           $failCount    Throw when counting prior events.
	 * @param bool                           $failSave     Throw on save.
	 * @param LeaseDecideskWebhookService|null $webhook   Optional decidesk webhook.
	 * @param ExemptLeaseReclassificationBooking|null $reclassification Optional exempt-lease reclassification.
	 *
	 * @return array{0:LeaseReassessmentService,1:object}
	 */
	private function buildService(array $leases, bool $failCount = false, bool $failSave = false, ?LeaseDecideskWebhookService $webhook = null, ?ExemptLeaseReclassificationBooking $reclassification = null): array {
		$stub = new class($leases, $failCount, $failSave) {

			/**
			 * Last schema set.
			 *
			 * @var string
			 */
			private string $schema = '';

			/**
			 * Saved rows.
			 *
			 * @var array<int,array<string,mixed>>
			 */
			public array $saved = [];

			/**
			 * Constructor.
			 *
			 * @param array<int,array<string,mixed>> $leases    Leases.
			 * @param bool                           $failCount Fail the event count.
			 * @param bool                           $failSave  Fail saves.
			 */
			public function __construct(private array $leases, private bool $failCount, private bool $failSave) {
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
			 * Find rows.
			 *
			 * @param array<string,mixed> $params Params.
			 *
			 * @return array<int,array<string,mixed>>
			 */
			public function findAll(array $params = []): array {
				if ($this->schema === 'LeaseReassessmentEvent') {
					if ($this->failCount === true) {
						throw new \RuntimeException('count down');
					}

					return $this->saved;
				}

				return $this->leases;
			}//end findAll()

			/**
			 * Save a row.
			 *
			 * @param array<string,mixed> $object  Row.
			 * @param ObjectSaveOptions   $options Options.
			 *
			 * @return array<string,mixed>
			 */
			public function saveObject(array $object, ObjectSaveOptions $options = new ObjectSaveOptions()): array {
				if ($this->failSave === true) {
					throw new \RuntimeException('db gone');
				}

				$this->saved[] = $object;
				return $object;
			}//end saveObject()
		};

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn('shillinq');
		$this->logger = $this->createMock(LoggerInterface::class);

		$service = new LeaseReassessmentService(
			appConfig: $appConfig,
			calculator: new LeaseAmortizationCalculator(),
			logger: $this->logger,
			objectService: new DuckObjectServiceAdapter($stub),
			decideskWebhook: $webhook,
			exemptReclassification: $reclassification,
		);

		return [$service, $stub];

	}//end buildService()

	/**
	 * A capitalised lease fixture.
	 *
	 * @param array<string,mixed> $overrides Overrides.
	 *
	 * @return array<string,mixed>
	 */
	private function lease(array $overrides = []): array {
		return array_merge(
			[
				'@self' => ['slug' => 'lease-v', 'id' => 'lease-v'],
				'leaseNumber' => 'VH-1',
				'classification' => 'IFRS16-capitalised',
				'status' => 'active',
				'commencementDate' => '2024-01-01',
				'endDate' => '2026-12-31',
				'nonCancellableTermMonths' => 36,
				'paymentFrequency' => 'monthly',
				'paymentTiming' => 'in-arrears',
				'basePaymentAmount' => 1000.0,
				'paymentCurrency' => 'EUR',
				'ibrPercent' => 4.0,
				'administrationId' => 'adm-1',
				'extensionOptions' => [],
			],
			$overrides
		);

	}//end lease()

	/**
	 * The opening RoU asset of a lease.
	 *
	 * @param array<string,mixed> $lease Lease.
	 *
	 * @return float
	 */
	private function rou(array $lease): float {
		return (float)(new LeaseAmortizationCalculator())->openingBalances(lease: $lease)['rouAsset'];

	}//end rou()

	/**
	 * Recoverable value above the RoU reverses an impairment; equal to it emits no GL lines.
	 *
	 * @return void
	 */
	public function testImpairmentReversalAndNoOp(): void {
		$lease = $this->lease();
		[$service, ] = $this->buildService([$lease]);
		$rou = $this->rou($lease);

		$reversal = $service->recordImpairment('lease-v', 'adm-1', ($rou + 100.0));
		self::assertSame(['debit', 'credit'], array_column($reversal['glLines'], 'side'));
		self::assertSame(['rou-asset', 'lease-modification-gain-loss'], array_column($reversal['glLines'], 'leaseAccountSubtype'));
		self::assertSame(
			['IFRS 16 RoU write-up on impairment reversal', 'IFRS 16 impairment reversal gain'],
			array_column($reversal['glLines'], 'narrative')
		);
		self::assertEqualsWithDelta(100.0, (float)$reversal['glLines'][0]['amount'], 0.01);

		$noop = $service->recordImpairment('lease-v', 'adm-1', $rou);
		self::assertSame([], $noop['glLines']);

	}//end testImpairmentReversalAndNoOp()

	/**
	 * The source lease falls back from @self.slug to @self.id, then the lease
	 * number, then the bare id.
	 *
	 * @return void
	 */
	public function testSourceLeaseFallbackChain(): void {
		$cases = [
			['lease' => $this->lease(['@self' => ['id' => 'self-id']]), 'lookup' => 'self-id', 'source' => 'self-id', 'number' => 'VH-1-reassess-001'],
			['lease' => array_diff_key($this->lease(['id' => 'plain-1']), ['@self' => 1]), 'lookup' => 'plain-1', 'source' => 'VH-1', 'number' => 'VH-1-reassess-001'],
			['lease' => array_diff_key($this->lease(['id' => 'plain-2']), ['@self' => 1, 'leaseNumber' => 1]), 'lookup' => 'plain-2', 'source' => 'plain-2', 'number' => 'plain-2-reassess-001'],
		];
		foreach ($cases as $case) {
			[$service, ] = $this->buildService([$case['lease']]);
			$event = $service->recordImpairment($case['lookup'], 'adm-1', 1.0);
			self::assertSame($case['source'], $event['sourceLease'], $case['lookup']);
			self::assertSame($case['number'], $event['reassessmentNumber'], $case['lookup']);
		}

	}//end testSourceLeaseFallbackChain()

	/**
	 * A failing prior-event count is logged and numbering restarts at 001.
	 *
	 * @return void
	 */
	public function testFailedCountFallsBackToFirstNumber(): void {
		[$service, ] = $this->buildService([$this->lease()], failCount: true);
		$this->logger->expects(self::once())->method('warning')->with(
			'LeaseReassessmentService: failed to count prior events',
			['sourceLease' => 'lease-v', 'exception' => 'count down']
		);

		$event = $service->recordImpairment('lease-v', 'adm-1', 1.0);

		self::assertSame('VH-1-reassess-001', $event['reassessmentNumber']);

	}//end testFailedCountFallsBackToFirstNumber()

	/**
	 * A failing save is logged and the computed row is still returned.
	 *
	 * @return void
	 */
	public function testFailedSaveReturnsComputedRow(): void {
		[$service, ] = $this->buildService([$this->lease()], failSave: true);
		$this->logger->expects(self::once())->method('warning')->with(
			'LeaseReassessmentService: failed to persist reassessment event',
			['leaseContractId' => 'lease-v', 'eventType' => 'impairment', 'exception' => 'db gone']
		);

		$event = $service->recordImpairment('lease-v', 'adm-1', 1.0);

		self::assertSame('impairment', $event['eventType']);
		self::assertSame('lease-v', $event['sourceLease']);

	}//end testFailedSaveReturnsComputedRow()

	/**
	 * A saved event is handed to the decidesk webhook.
	 *
	 * @return void
	 */
	public function testSavedEventIsDeliveredToDecideskWebhook(): void {
		$webhook = $this->createMock(LeaseDecideskWebhookService::class);
		$webhook->expects(self::once())->method('deliver')->with(
			self::callback(static fn (array $event): bool => $event['eventType'] === 'impairment' && $event['sourceLease'] === 'lease-v')
		);
		[$service, ] = $this->buildService([$this->lease()], webhook: $webhook);

		$event = $service->recordImpairment('lease-v', 'adm-1', 1.0);

		self::assertSame('impairment', $event['eventType']);

	}//end testSavedEventIsDeliveredToDecideskWebhook()

	/**
	 * A throwing decidesk webhook is suppressed at debug level and the saved row still returns.
	 *
	 * @return void
	 */
	public function testThrowingDecideskWebhookIsSuppressed(): void {
		$webhook = $this->createMock(LeaseDecideskWebhookService::class);
		$webhook->method('deliver')->willThrowException(new \RuntimeException('hook down'));
		[$service, $stub] = $this->buildService([$this->lease()], webhook: $webhook);
		$this->logger->expects(self::once())->method('debug')->with(
			'LeaseReassessmentService: decidesk webhook helper raised — suppressed',
			['message' => 'hook down']
		);
		$this->logger->expects(self::never())->method('warning');

		$event = $service->recordImpairment('lease-v', 'adm-1', 1.0);

		self::assertSame('impairment', $event['eventType']);
		self::assertCount(1, $stub->saved);

	}//end testThrowingDecideskWebhookIsSuppressed()

	/**
	 * Extending an exempt lease past 12 months reclassifies it instead of remeasuring it.
	 *
	 * @return void
	 */
	public function testExtendingAnExemptLeasePastTwelveMonthsReclassifiesIt(): void {
		$lease = $this->lease(['classification' => 'short-term-exempt', 'nonCancellableTermMonths' => 12]);
		$booking = $this->createMock(ExemptLeaseReclassificationBooking::class);
		$booking->expects(self::once())->method('reclassify')
			->with($lease, ['months' => 24, 'from' => '2024-03-01'])
			->willReturn(true);
		[$service, $stub] = $this->buildService(leases: [$lease], reclassification: $booking);

		$event = $service->recordModification('lease-v', 'adm-1', ['nonCancellableTermMonths' => 24, 'effectiveDate' => '2024-03-01']);

		self::assertSame('exempt-lease-reclassification', $event['eventType']);
		self::assertSame('IFRS16-capitalised', $event['classification']);
		self::assertSame([], $stub->saved);
	}//end testExtendingAnExemptLeasePastTwelveMonthsReclassifiesIt()

	/**
	 * A modification that does not end an exemption is remeasured as before.
	 *
	 * @return void
	 */
	public function testAModificationThatKeepsTheLeaseIsStillRemeasured(): void {
		$booking = $this->createMock(ExemptLeaseReclassificationBooking::class);
		$booking->method('reclassify')->willReturn(false);
		[$service, $stub] = $this->buildService(leases: [$this->lease()], reclassification: $booking);

		$event = $service->recordModification('lease-v', 'adm-1', ['nonCancellableTermMonths' => 48]);

		self::assertNotSame('exempt-lease-reclassification', $event['eventType'] ?? '');
		self::assertCount(1, $stub->saved);
	}//end testAModificationThatKeepsTheLeaseIsStillRemeasured()
}//end class
