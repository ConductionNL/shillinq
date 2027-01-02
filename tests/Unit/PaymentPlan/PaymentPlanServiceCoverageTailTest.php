<?php

/**
 * Unusable store answers in the PaymentPlanService.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\PaymentPlan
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

namespace OCA\Shillinq\Tests\Unit\PaymentPlan;

use DateTime;
use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Contract\ObjectSaveOptions as PublishedObjectSaveOptions;
use OCA\Shillinq\Kernel\Exception\PaymentPlanRefusedException;
use OCA\Shillinq\PaymentPlan\PaymentPlanAllocator;
use OCA\Shillinq\PaymentPlan\PaymentPlanMailer;
use OCA\Shillinq\PaymentPlan\PaymentPlanSchedule;
use OCA\Shillinq\PaymentPlan\PaymentPlanService;
use OCA\Shillinq\Service\DunningRunService;
use OCA\Shillinq\Service\Lifecycle\ObjectTransitionRunner;
use OCA\Shillinq\Service\RegisterLocation;
use OCA\Shillinq\Tests\Unit\Service\Support\InMemoryObjectServiceStub;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * An empty monitor row is skipped; a save the store answers without a record is refused.
 */
#[CoversClass(\OCA\Shillinq\PaymentPlan\PaymentPlanService::class)]
#[UsesClass(\OCA\Shillinq\Util\ObjectIdentifier::class)]
#[UsesClass(\OCA\Shillinq\Kernel\Exception\PaymentPlanRefusedException::class)]
#[UsesClass(\OCA\Shillinq\Support\Cents::class)]
#[UsesClass(\OCA\Shillinq\PaymentPlan\PaymentPlanInvoiceChecks::class)]
final class PaymentPlanServiceCoverageTailTest extends TestCase {

	/**
	 * The service over a given object service.
	 *
	 * @param ObjectServiceInterface   $store     The object service.
	 * @param PaymentPlanSchedule|null $schedule  The schedule (a mock when null).
	 * @param PaymentPlanAllocator|null $allocator The allocator (a mock when null).
	 *
	 * @return PaymentPlanService
	 */
	private function service(ObjectServiceInterface $store, ?PaymentPlanSchedule $schedule = null, ?PaymentPlanAllocator $allocator = null): PaymentPlanService {
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getDateTime')->willReturnCallback(static fn (): DateTime => new DateTime('2026-10-15T09:00:00Z'));

		return new PaymentPlanService(
			$store,
			$this->createConfiguredMock(RegisterLocation::class, ['getRegisterSlug' => 'shillinq']),
			($schedule ?? $this->createMock(PaymentPlanSchedule::class)),
			($allocator ?? $this->createMock(PaymentPlanAllocator::class)),
			$this->createMock(DunningRunService::class),
			$this->createMock(ObjectTransitionRunner::class),
			$this->createMock(PaymentPlanMailer::class),
			$time,
			$this->createMock(LoggerInterface::class)
		);
	}//end service()

	/**
	 * A monitor row with no record is skipped without a lookup or a count.
	 *
	 * @return void
	 */
	public function testMonitorSkipsRowsWithoutARecord(): void {
		$store = $this->createMock(ObjectServiceInterface::class);
		$store->method('setRegister')->willReturn($store);
		$store->method('setSchema')->willReturn($store);
		$store->expects(self::once())->method('findAll')->willReturn([[], 'not-a-row']);
		$store->expects(self::never())->method('find');
		$store->expects(self::never())->method('saveObject');

		self::assertSame(
			['due' => 0, 'missed' => 0, 'broken' => 0, 'completed' => 0],
			$this->service($store)->monitor()
		);
	}//end testMonitorSkipsRowsWithoutARecord()

	/**
	 * A plan the store saves without returning a record is refused.
	 *
	 * @return void
	 */
	public function testDraftRefusesWhenThePlanSaveReturnsNoRecord(): void {
		$invoice = ['id' => 'ar-1', 'invoiceNumber' => '2026-0001', 'customerId' => 'cust-1', 'invoiceDate' => '2026-06-15', 'dueDate' => '2026-07-15', 'lifecycleState' => 'overdue', 'grossAmount' => 1200.00, 'amountDue' => 1200.00, 'paidAmount' => 0, 'administrationId' => 'adm-1'];
		$store = new class(
			[
				'Administration' => [['id' => 'adm-1', 'name' => 'Hoekstra', 'primaryIban' => 'NL20INGB0001234567']],
				'CustomerMaster' => [['id' => 'cust-1', 'legalName' => 'De Zwaan B.V.', 'administrationId' => 'adm-1']],
				'ARInvoice' => [$invoice],
				'PaymentPlan' => [],
			]
		) extends InMemoryObjectServiceStub {
			/**
			 * Answer every save with an entity carrying no record.
			 *
			 * @param array<string,mixed>                          $object        The object.
			 * @param ObjectSaveOptions|PublishedObjectSaveOptions $options       Options.
			 * @param bool                                         $_rbac         RBAC.
			 * @param bool                                         $_multitenancy Multitenancy.
			 *
			 * @return ObjectEntityInterface
			 */
			public function saveObject(
				array $object,
				ObjectSaveOptions|PublishedObjectSaveOptions $options = new ObjectSaveOptions(),
				bool $_rbac = true,
				bool $_multitenancy = true
			): ObjectEntityInterface {
				return new ObjectEntity();
			}//end saveObject()
		};

		$schedule = $this->createMock(PaymentPlanSchedule::class);
		$schedule->method('build')->willReturn(
			[
				['dueDate' => '2026-11-01', 'amount' => 600.00],
				['dueDate' => '2026-12-01', 'amount' => 600.00],
			]
		);

		$allocator = $this->createMock(PaymentPlanAllocator::class);
		$allocator->method('invoicesOldestFirst')->willReturn(['ar-1' => $invoice]);

		$this->expectException(PaymentPlanRefusedException::class);
		$this->expectExceptionMessage('The payment plan could not be saved.');

		$this->service($store, $schedule, $allocator)->draft(
			['administrationId' => 'adm-1', 'customerId' => 'cust-1', 'invoiceIds' => ['ar-1'], 'instalmentCount' => 2, 'frequency' => 'monthly', 'firstDueDate' => '2026-11-01'],
			'bookkeeper'
		);
	}//end testDraftRefusesWhenThePlanSaveReturnsNoRecord()
}//end class
