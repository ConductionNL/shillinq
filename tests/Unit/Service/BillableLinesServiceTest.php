<?php

/**
 * Tests for the billable lines one customer can be invoiced for.
 *
 * @category Tests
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

// phpcs:disable CustomSniffs.Functions.NamedParameters

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\Shillinq\Service\BillableRateService;
use OCA\Shillinq\Service\RegisterLocation;
use OCP\AppFramework\Utility\ITimeFactory;
use OCA\Shillinq\Request\InvoiceGenerationRequest;
use OCA\Shillinq\Service\BillableLinesService;
use OCA\Shillinq\Service\Billing\BillableHoursSource;
use OCA\Shillinq\Tests\Unit\Service\Support\InMemoryObjectServiceStub;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;

/**
 * Time entries are a customer's through their project; expense claims through
 * the customers they are passed on to. Both stay inside one administration.
 */
final class BillableLinesServiceTest extends TestCase {

	/**
	 * The service over a store with two customers in one administration and a
	 * second administration.
	 *
	 * @param BillableHoursSource|null $hoursSource The hours humaniq keeps, when the test needs them.
	 *
	 * @return BillableLinesService
	 */
	private function service(?BillableHoursSource $hoursSource = null): BillableLinesService {
		$store = new InMemoryObjectServiceStub(
			data: [
				'engagement' => [
					['id' => 'p-a1', 'administrationId' => 'adm-1', 'customerId' => 'cust-a'],
					['id' => 'p-a2', 'administrationId' => 'adm-1', 'customerId' => 'cust-a'],
					['id' => 'p-b', 'administrationId' => 'adm-1', 'customerId' => 'cust-b'],
					['id' => 'p-x', 'administrationId' => 'adm-2', 'customerId' => 'cust-a'],
				],
				'UrenRegistratie' => [
					['id' => 't-late', 'administrationId' => 'adm-1', 'projectId' => 'p-a1', 'date' => '2026-09-20', 'personId' => 'user-alice', 'hours' => 2],
					['id' => 't-early', 'administrationId' => 'adm-1', 'projectId' => 'p-a2', 'date' => '2026-09-02'],
					['id' => 't-other-customer', 'administrationId' => 'adm-1', 'projectId' => 'p-b', 'date' => '2026-09-05'],
					['id' => 't-other-admin', 'administrationId' => 'adm-2', 'projectId' => 'p-x', 'date' => '2026-09-05'],
					['id' => 't-out-of-period', 'administrationId' => 'adm-1', 'projectId' => 'p-a1', 'date' => '2026-10-01'],
					['id' => 't-no-project', 'administrationId' => 'adm-1', 'date' => '2026-09-06'],
				],
				// Alice is on p-a1 under a card whose client rate for cust-a is EUR 95.
				'ProjectAssignment' => [
					[
						'id' => 'pa-1', 'administrationId' => 'adm-1', 'personId' => 'user-alice', 'projectId' => 'p-a1',
						'rateCardId' => 'rct-1', 'startDate' => '2026-01-01',
					],
				],
				'RateCardTemplate' => [['id' => 'rct-1', 'administrationId' => 'adm-1']],
				'RateCardVersion' => [
					['id' => 'rcv-1', 'templateId' => 'rct-1', 'status' => 'active', 'effectiveDate' => '2026-01-01', 'administrationId' => 'adm-1'],
				],
				'RateSchedule' => [
					[
						'id' => 'rs-1', 'versionId' => 'rcv-1', 'tier' => 'client', 'entityId' => 'cust-a', 'rate' => 95, 'unit' => 'hourly',
						'status' => 'active', 'effectiveDate' => '2026-01-01', 'administrationId' => 'adm-1',
					],
				],
				'ExpenseClaimEntry' => [
					['id' => 'c-a', 'administrationId' => 'adm-1', 'passThroughCustomerIds' => ['cust-a'], 'submittedDate' => '2026-09-14'],
					['id' => 'c-b', 'administrationId' => 'adm-1', 'passThroughCustomerIds' => ['cust-b'], 'submittedDate' => '2026-09-14'],
					['id' => 'c-none', 'administrationId' => 'adm-1', 'submittedDate' => '2026-09-14'],
					['id' => 'c-other-admin', 'administrationId' => 'adm-2', 'passThroughCustomerIds' => ['cust-a'], 'submittedDate' => '2026-09-14'],
					['id' => 'c-late', 'administrationId' => 'adm-1', 'passThroughCustomerIds' => ['cust-a'], 'submittedDate' => '2026-08-01'],
				],
			]
		);
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => $key === 'register' ? 'shillinq' : $default
		);

		return new BillableLinesService(
			objectService: $store,
			appConfig: $appConfig,
			billableRates: new BillableRateService(
				$store,
				$this->createConfiguredMock(RegisterLocation::class, ['getRegisterSlug' => 'shillinq']),
				$this->createMock(ITimeFactory::class)
			),
			hoursSource: $hoursSource
		);
	}//end service()

	/**
	 * A humaniq source answering the given hours, counting how often it is read.
	 *
	 * @param array{available: bool, reason: string, hours: list<array<string, mixed>>} $answer What humaniq answers.
	 * @param array<int, string>                                                         $asked  The reads, appended.
	 *
	 * @return BillableHoursSource
	 */
	private function humaniq(array $answer, array &$asked): BillableHoursSource {
		$source = $this->createMock(BillableHoursSource::class);
		$source->method('unbilled')->willReturnCallback(
			static function (string $projectId, string $from, string $to) use ($answer, &$asked): array {
				$asked[] = $projectId . ' ' . $from . '..' . $to;
				return $answer;
			}
		);

		return $source;
	}//end humaniq()

	/**
	 * A generation request ticking the given hours on a project of cust-a.
	 *
	 * @param array<int, string> $ids       The ticked hours.
	 * @param string             $projectId The project.
	 *
	 * @return InvoiceGenerationRequest
	 */
	private static function generation(array $ids, string $projectId = 'p-a1'): InvoiceGenerationRequest {
		return new InvoiceGenerationRequest(
			administrationId: 'adm-1',
			billingModel: 't_and_m',
			customerId: 'cust-a',
			fromDate: '2026-09-01',
			toDate: '2026-09-30',
			timeEntryIds: $ids,
			projectId: $projectId,
		);
	}//end generation()

	/**
	 * Humaniq's answer for p-a1: two approved hours of Alice, one without a number.
	 *
	 * @return array{available: bool, reason: string, hours: list<array<string, mixed>>}
	 */
	private static function aliceHours(): array {
		return [
			'available' => true,
			'reason' => '',
			'hours' => [
				['id' => 'te-1', 'person' => 'user-alice', 'date' => '2026-09-10', 'hours' => 3.0, 'description' => 'Survey'],
				['id' => 'te-2', 'person' => 'user-alice', 'date' => '2026-09-11', 'hours' => 1.5, 'description' => 'Report'],
				['id' => 'te-3', 'person' => 'user-alice', 'date' => '2026-09-12', 'hours' => null, 'description' => 'No number'],
			],
		];
	}//end aliceHours()

	/**
	 * Only the ticked humaniq hours of the customer's own project come back,
	 * shaped as the hour rows the draft prices; an entry without hours is left out.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/hours-to-humaniq/tasks.md#4-repoint-each-consumer-statutory-ones-last
	 */
	public function testTheTickedHumaniqHoursOfTheCustomersProject(): void {
		$asked = [];
		$hours = $this->service(hoursSource: $this->humaniq(answer: self::aliceHours(), asked: $asked))
			->tickedHumaniqHours(request: self::generation(ids: ['te-1', 'te-3', 't-late']));

		self::assertSame(['p-a1 2026-09-01..2026-09-30'], $asked);
		self::assertSame(['te-1'], array_keys($hours));
		self::assertSame(
			[
				'id' => 'te-1', 'administrationId' => 'adm-1', 'personId' => 'user-alice', 'projectId' => 'p-a1',
				'date' => '2026-09-10', 'hours' => 3.0, 'description' => 'Survey',
			],
			$hours['te-1']
		);
	}//end testTheTickedHumaniqHoursOfTheCustomersProject()

	/**
	 * A project of another customer, or of another administration, offers no
	 * humaniq hours, and humaniq is not read.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/hours-to-humaniq/tasks.md#4-repoint-each-consumer-statutory-ones-last
	 */
	public function testAnotherCustomersProjectOffersNoHumaniqHours(): void {
		$asked = [];
		$service = $this->service(hoursSource: $this->humaniq(answer: self::aliceHours(), asked: $asked));

		self::assertSame([], $service->tickedHumaniqHours(request: self::generation(ids: ['te-1'], projectId: 'p-b')));
		self::assertSame([], $service->tickedHumaniqHours(request: self::generation(ids: ['te-1'], projectId: 'p-x')));
		self::assertSame([], $asked);
	}//end testAnotherCustomersProjectOffersNoHumaniqHours()

	/**
	 * While humaniq does not answer, or is not wired, no hour comes back.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/hours-to-humaniq/tasks.md#4-repoint-each-consumer-statutory-ones-last
	 */
	public function testNoHumaniqHoursWhileHumaniqDoesNotAnswer(): void {
		$asked = [];
		$unavailable = ['available' => false, 'reason' => 'humaniq-unreadable', 'hours' => []];

		self::assertSame(
			[],
			$this->service(hoursSource: $this->humaniq(answer: $unavailable, asked: $asked))->tickedHumaniqHours(request: self::generation(ids: ['te-1']))
		);
		self::assertSame([], $this->service()->tickedHumaniqHours(request: self::generation(ids: ['te-1'])));
	}//end testNoHumaniqHoursWhileHumaniqDoesNotAnswer()

	/**
	 * Only the customer's hours and passed-on claims of the period, inside the
	 * administration, are offered; hours oldest first.
	 *
	 * @return void
	 */
	public function testOffersOnlyTheCustomersLinesInTheAdministration(): void {
		$lines = $this->service()->forCustomer(
			administrationId: 'adm-1',
			customerId: 'cust-a',
			filter: ['projectId' => '', 'fromDate' => '2026-09-01', 'toDate' => '2026-09-30']
		);

		self::assertSame(['t-early', 't-late'], array_column($lines['timeEntries'], 'id'));
		self::assertSame(['c-a'], array_column($lines['expenses'], 'id'));
	}//end testOffersOnlyTheCustomersLinesInTheAdministration()

	/**
	 * Each offered hour carries what it is worth, or why it has no rate
	 * (sales-billable-rate-per-hour REQ-BRPH-005).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-24-sales-billable-rate-per-hour/tasks.md#task-3.2
	 */
	public function testEachHourCarriesItsRate(): void {
		$lines = $this->service()->forCustomer(
			administrationId: 'adm-1',
			customerId: 'cust-a',
			filter: ['projectId' => '', 'fromDate' => '2026-09-01', 'toDate' => '2026-09-30']
		);
		$byId = array_combine(array_column($lines['timeEntries'], 'id'), array_column($lines['timeEntries'], 'rate'));

		self::assertSame(
			['status' => 'rated', 'rate' => 95.0, 'unit' => 'hourly', 'tier' => 'client', 'scheduleId' => 'rs-1', 'value' => 190.0],
			$byId['t-late']
		);
		self::assertSame(['status' => 'no-rate', 'reason' => 'no-assignment'], array_intersect_key($byId['t-early'], ['status' => 1, 'reason' => 1]));
	}//end testEachHourCarriesItsRate()

	/**
	 * A project narrows the hours; a project of another customer offers none.
	 *
	 * @return void
	 */
	public function testAProjectNarrowsAndAForeignProjectOffersNothing(): void {
		$service = $this->service();

		$own = $service->forCustomer(administrationId: 'adm-1', customerId: 'cust-a', filter: ['projectId' => 'p-a1', 'fromDate' => '2026-09-01', 'toDate' => '2026-09-30']);
		self::assertSame(['t-late'], array_column($own['timeEntries'], 'id'));

		$foreign = $service->forCustomer(administrationId: 'adm-1', customerId: 'cust-a', filter: ['projectId' => 'p-b', 'fromDate' => '2026-09-01', 'toDate' => '2026-09-30']);
		self::assertSame([], $foreign['timeEntries']);
	}//end testAProjectNarrowsAndAForeignProjectOffersNothing()

	/**
	 * Ids that are not the customer's billable lines in the administration are
	 * named; the customer's own are not.
	 *
	 * @return void
	 */
	public function testNamesTheLinesThatAreNotTheCustomers(): void {
		$foreign = $this->service()->foreignLineIds(
			administrationId: 'adm-1',
			customerId: 'cust-a',
			timeEntryIds: ['t-late', 't-other-customer', 't-other-admin', 't-no-project', 't-unknown'],
			expenseIds: ['c-a', 'c-b', 'c-none', 'c-other-admin']
		);

		self::assertSame(
			['t-other-customer', 't-other-admin', 't-no-project', 't-unknown', 'c-b', 'c-none', 'c-other-admin'],
			$foreign
		);
	}//end testNamesTheLinesThatAreNotTheCustomers()

	/**
	 * No customer, no lines.
	 *
	 * @return void
	 */
	public function testWithoutACustomerNothingIsOffered(): void {
		$lines = $this->service()->forCustomer(administrationId: 'adm-1', customerId: '', filter: ['projectId' => '', 'fromDate' => '2026-09-01', 'toDate' => '2026-09-30']);

		self::assertSame(['timeEntries' => [], 'expenses' => []], $lines);
	}//end testWithoutACustomerNothingIsOffered()
	/**
	 * Without a customer every given line is foreign: no projects, no passed-on claim.
	 *
	 * @return void
	 */
	public function testWithoutACustomerEveryLineIsForeign(): void {
		$foreign = $this->service()->foreignLineIds(
			administrationId: 'adm-1',
			customerId: '',
			timeEntryIds: ['t-late'],
			expenseIds: ['c-a']
		);

		self::assertSame(['t-late', 'c-a'], $foreign);
	}//end testWithoutACustomerEveryLineIsForeign()

	/**
	 * Both bounds of the period hold for hours and for passed-on claims alike.
	 *
	 * @return void
	 */
	public function testThePeriodCutsHoursAndClaimsOnBothSides(): void {
		$store = new InMemoryObjectServiceStub(
			data: [
				'engagement' => [['id' => 'p-1', 'administrationId' => 'adm-1', 'customerId' => 'cust-a']],
				'UrenRegistratie' => [
					['id' => 't-before', 'administrationId' => 'adm-1', 'projectId' => 'p-1', 'date' => '2026-08-31'],
					['id' => 't-in', 'administrationId' => 'adm-1', 'projectId' => 'p-1', 'date' => '2026-09-15'],
					['id' => 't-after', 'administrationId' => 'adm-1', 'projectId' => 'p-1', 'date' => '2026-10-01'],
				],
				'ExpenseClaimEntry' => [
					['id' => 'c-before', 'administrationId' => 'adm-1', 'passThroughCustomerIds' => ['cust-a'], 'submittedDate' => '2026-08-31'],
					['id' => 'c-in', 'administrationId' => 'adm-1', 'passThroughCustomerIds' => ['cust-a'], 'submittedDate' => '2026-09-15'],
					['id' => 'c-after', 'administrationId' => 'adm-1', 'passThroughCustomerIds' => ['cust-a'], 'submittedDate' => '2026-10-01'],
				],
			]
		);

		$lines = $this->serviceOver($store)->forCustomer(
			administrationId: 'adm-1',
			customerId: 'cust-a',
			filter: ['projectId' => '', 'fromDate' => '2026-09-01', 'toDate' => '2026-09-30']
		);

		self::assertSame(['t-in'], array_column($lines['timeEntries'], 'id'));
		self::assertSame(['c-in'], array_column($lines['expenses'], 'id'));
	}//end testThePeriodCutsHoursAndClaimsOnBothSides()

	/**
	 * A time entry without a date is never in the period.
	 *
	 * @return void
	 */
	public function testAnUndatedEntryIsNotOffered(): void {
		$store = new InMemoryObjectServiceStub(
			data: [
				'engagement' => [['id' => 'p-1', 'administrationId' => 'adm-1', 'customerId' => 'cust-a']],
				'UrenRegistratie' => [
					['id' => 't-undated', 'administrationId' => 'adm-1', 'projectId' => 'p-1'],
				],
			]
		);

		$lines = $this->serviceOver($store)->forCustomer(administrationId: 'adm-1', customerId: 'cust-a', filter: ['projectId' => '', 'fromDate' => '', 'toDate' => '']);

		self::assertSame(['timeEntries' => [], 'expenses' => []], $lines);
	}//end testAnUndatedEntryIsNotOffered()

	/**
	 * While the store throws, nothing is offered and every given line is foreign.
	 *
	 * @return void
	 */
	public function testAFailingStoreOffersNothing(): void {
		$store = new class () extends InMemoryObjectServiceStub {
			/**
			 * Always fails.
			 *
			 * @param string|int $register Register slug.
			 *
			 * @return static
			 */
			public function setRegister(string|int $register): static {
				throw new \RuntimeException('store down');
			}//end setRegister()
		};
		$service = $this->serviceOver($store);

		self::assertSame(
			['timeEntries' => [], 'expenses' => []],
			$service->forCustomer(administrationId: 'adm-1', customerId: 'cust-a', filter: ['projectId' => '', 'fromDate' => '', 'toDate' => ''])
		);
		self::assertSame(
			['t-1', 'c-1'],
			$service->foreignLineIds(administrationId: 'adm-1', customerId: 'cust-a', timeEntryIds: ['t-1'], expenseIds: ['c-1'])
		);
	}//end testAFailingStoreOffersNothing()

	/**
	 * The service over the given store.
	 *
	 * @param InMemoryObjectServiceStub $store The store.
	 *
	 * @return BillableLinesService
	 */
	private function serviceOver(InMemoryObjectServiceStub $store): BillableLinesService {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => $key === 'register' ? 'shillinq' : $default
		);

		return new BillableLinesService(
			objectService: $store,
			appConfig: $appConfig,
			billableRates: new BillableRateService(
				$store,
				$this->createConfiguredMock(RegisterLocation::class, ['getRegisterSlug' => 'shillinq']),
				$this->createMock(ITimeFactory::class)
			)
		);
	}//end serviceOver()
}//end class
