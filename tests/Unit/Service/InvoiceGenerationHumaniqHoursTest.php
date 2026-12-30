<?php

/**
 * Unit tests for billing hours humaniq keeps: the generate page ticks humaniq
 * TimeEntry uuids, the server resolves them on the customer's project, and the
 * draft prices them like UrenRegistratie hours; an unresolved uuid is skipped.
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
 * @spec openspec/changes/hours-to-humaniq/tasks.md#4-repoint-each-consumer-statutory-ones-last
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\Shillinq\Request\InvoiceGenerationRequest;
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
use OCA\Shillinq\Tests\Unit\Service\Support\InMemoryObjectServiceStub;
use OCA\Shillinq\Tests\Unit\Service\Support\SeededVatTariffs;
use OCA\Shillinq\Tests\Support\BacksObjectService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;

/**
 * The generator over an in-memory register with hours in humaniq.
 */
#[CoversClass(\OCA\Shillinq\Service\InvoiceGenerationService::class)]
#[UsesClass(\OCA\Shillinq\Service\BillableRateService::class)]
#[UsesClass(\OCA\Shillinq\Service\RateCardResolver::class)]
#[UsesClass(\OCA\Shillinq\Service\RetainerResolver::class)]
#[UsesClass(\OCA\Shillinq\Service\BillingModelEngine::class)]
#[UsesClass(\OCA\Shillinq\Service\InvoiceDeduplicationService::class)]
#[UsesClass(\OCA\Shillinq\Service\VATCalculationService::class)]
#[UsesClass(\OCA\Shillinq\Service\UsageRatingCalculator::class)]
#[UsesClass(\OCA\Shillinq\Request\InvoiceGenerationRequest::class)]
#[UsesClass(\OCA\Shillinq\Service\BillableInvoiceRecords::class)]
#[UsesClass(\OCA\Shillinq\Service\InvoiceDraft::class)]
#[UsesClass(\OCA\Shillinq\Service\PaymentTerm::class)]
#[UsesClass(\OCA\Shillinq\Service\RegisterRecordFinder::class)]
#[UsesClass(\OCA\Shillinq\Util\ObjectRows::class)]
#[UsesClass(\OCA\Shillinq\Service\RateQuery::class)]
#[UsesClass(\OCA\Shillinq\Service\EffectiveVersionPicker::class)]
#[UsesClass(\OCA\Shillinq\Service\StoredMoney::class)]
#[UsesClass(\OCA\Shillinq\Util\ObjectIdentifier::class)]
#[UsesClass(\OCA\Shillinq\Service\Tax\VatTariffResolver::class)]
#[UsesClass(\OCA\Shillinq\Support\RegisterSlug::class)]
#[UsesClass(\OCA\Shillinq\Support\Cents::class)]
final class InvoiceGenerationHumaniqHoursTest extends TestCase {
	use BacksObjectService;

	use SeededVatTariffs;

	/**
	 * The administration.
	 *
	 * @var string
	 */
	private const ADMIN = 'adm-1';

	/**
	 * The customer's project.
	 *
	 * @var string
	 */
	private const PROJECT = 'proj-kade-12';

	/**
	 * The customer.
	 *
	 * @var string
	 */
	private const CUSTOMER = 'cust-het-anker';

	/**
	 * The register.
	 *
	 * @var InMemoryObjectServiceStub
	 */
	private InMemoryObjectServiceStub $store;

	/**
	 * The generator over the example register.
	 *
	 * @return InvoiceGenerationService
	 */
	private function service(): InvoiceGenerationService {
		$schedule = static fn (string $id, string $tier, ?string $entity, float $rate): array => [
			'id' => $id, 'versionId' => 'rcv-std', 'tier' => $tier, 'entityId' => $entity, 'rate' => $rate, 'unit' => 'hourly',
			'status' => 'active', 'effectiveDate' => '2026-01-01', 'expiryDate' => '2026-12-31', 'administrationId' => self::ADMIN,
		];
		$assignment = static fn (string $person, ?string $role): array => [
			'id' => 'pa-' . $person, 'administrationId' => self::ADMIN, 'personId' => $person, 'projectId' => self::PROJECT,
			'rateCardId' => 'RCT-STD', 'billingRoleId' => $role, 'startDate' => '2026-09-01',
		];

		$this->store = new InMemoryObjectServiceStub(
			[
				'CustomerMaster' => [['id' => self::CUSTOMER, 'administrationId' => self::ADMIN, 'legalName' => 'Woningcorporatie Het Anker']],
				'UrenRegistratie' => [
					[
						'id' => 'ur-bram', 'administrationId' => self::ADMIN, 'personId' => 'user-bram',
						'projectId' => self::PROJECT, 'hours' => 4.5, 'date' => '2026-10-14',
					],
				],
				'ProjectAssignment' => [$assignment('user-alice', 'role-senior'), $assignment('user-bram', 'role-senior')],
				'RateCardTemplate' => [['id' => 'rct-std', 'templateId' => 'RCT-STD', 'administrationId' => self::ADMIN]],
				'RateCardVersion' => [
					['id' => 'rcv-std', 'templateId' => 'RCT-STD', 'status' => 'active', 'effectiveDate' => '2026-01-01', 'administrationId' => self::ADMIN],
				],
				'RateSchedule' => [
					$schedule('rs-senior', 'role', 'role-senior', 120),
					$schedule('rs-alice', 'user', 'user-alice', 130),
				],
			]
		);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($this->store);
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(static fn (string $app, string $key, string $default = ''): string => $default);
		$logger = new NullLogger();

		return new InvoiceGenerationService(
			$appConfig,
			$logger,
			new RateCardResolver($this->objectServiceBackedBy($container), $appConfig, $logger),
			new RetainerResolver($this->objectServiceBackedBy($container), $appConfig, $logger),
			new BillingModelEngine(),
			new InvoiceDeduplicationService($container, $appConfig, $logger),
			$this->seededVat(),
			new UsageRatingCalculator(),
			objectService: $this->store,
			billedReadings: $this->createMock(BilledReadings::class),
			billableRates: new BillableRateService(
				$this->store,
				$this->createConfiguredMock(RegisterLocation::class, ['getRegisterSlug' => 'shillinq']),
				$this->createMock(ITimeFactory::class)
			),
			passThrough: $this->createMock(PassThroughBilling::class),
		);
	}//end service()

	/**
	 * Alice's 6 hours in humaniq, as the server resolved them on the project.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function aliceInHumaniq(): array {
		return [
			'te-uuid-alice' => [
				'id' => 'te-uuid-alice', 'administrationId' => self::ADMIN, 'personId' => 'user-alice', 'projectId' => self::PROJECT,
				'date' => '2026-10-14', 'hours' => 6.0, 'description' => 'Kade 12 survey',
			],
		];
	}//end aliceInHumaniq()

	/**
	 * A time and material request for the given hours on the project.
	 *
	 * @param array<int, string> $timeEntryIds The ticked hours.
	 *
	 * @return InvoiceGenerationRequest
	 */
	private static function request(array $timeEntryIds): InvoiceGenerationRequest {
		return new InvoiceGenerationRequest(
			administrationId: self::ADMIN,
			billingModel: 't_and_m',
			customerId: self::CUSTOMER,
			fromDate: '2026-10-01',
			toDate: '2026-10-31',
			timeEntryIds: $timeEntryIds,
			projectId: self::PROJECT,
		);
	}//end request()

	/**
	 * The written invoice lines.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function lines(): array {
		return array_values(
			array_map(
				static fn (array $save): array => $save['object'],
				array_filter($this->store->saved, static fn (array $save): bool => $save['schema'] === 'BillableInvoiceLine')
			)
		);
	}//end lines()

	/**
	 * A ticked humaniq hour is billed at the person's own rate, next to an
	 * UrenRegistratie hour, and the invoice keeps the humaniq uuid as a source.
	 *
	 * @return void
	 */
	public function testATickedHumaniqHourIsBilledAtItsAssignmentRate(): void {
		$invoice = $this->service()->draftInvoice(self::request(['te-uuid-alice', 'ur-bram']), self::aliceInHumaniq());

		// 6 h x EUR 130 (Alice's own rate) + 4.5 h x EUR 120 (senior role).
		self::assertSame(1320.0, $invoice['netAmount']);
		$lines = $this->lines();
		self::assertCount(2, $lines);
		self::assertSame([6.0, 4.5], array_map(static fn (array $line): float => (float)$line['billableUnits'], $lines));
		self::assertSame(['rs-alice', 'rs-senior'], array_map(static fn (array $line): string => $line['rateApplied']['scheduleId'], $lines));
		self::assertContains('te-uuid-alice', $invoice['timeEntryIds']);
	}//end testATickedHumaniqHourIsBilledAtItsAssignmentRate()

	/**
	 * A uuid the server did not resolve is skipped, as an unknown id always was.
	 *
	 * @return void
	 */
	public function testAnUnresolvedUuidIsSkipped(): void {
		$invoice = $this->service()->draftInvoice(self::request(['te-uuid-alice', 'ur-bram']));

		self::assertSame(540.0, $invoice['netAmount']);
		$lines = $this->lines();
		self::assertCount(1, $lines);
		self::assertSame(4.5, (float)$lines[0]['billableUnits']);
	}//end testAnUnresolvedUuidIsSkipped()

	/**
	 * A resolved hour that is not ticked is not billed.
	 *
	 * @return void
	 */
	public function testAResolvedHourThatIsNotTickedIsNotBilled(): void {
		$this->service()->draftInvoice(self::request(['ur-bram']), self::aliceInHumaniq());

		self::assertCount(1, $this->lines());
	}//end testAResolvedHourThatIsNotTickedIsNotBilled()
}//end class
