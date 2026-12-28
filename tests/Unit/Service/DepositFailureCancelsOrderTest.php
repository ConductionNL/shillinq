<?php

/**
 * Tests for the order cancellation a failed deposit causes.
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
 * @spec openspec/specs/bookings-deposits/spec.md (REQ-DP-004)
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Shillinq\Service\DepositReconciliationService;
use OCA\Shillinq\Service\Lifecycle\ObjectTransitionRunner;
use OCA\Shillinq\Tests\Unit\Service\Support\DuckObjectServiceAdapter;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * A deposit that fails cancels the booking Order that waits for it (REQ-DP-004).
 */
final class DepositFailureCancelsOrderTest extends TestCase {

	/**
	 * Build an ObjectService stub that answers per schema.
	 *
	 * @param array<int, array<string, mixed>> $deposits The DepositPayment records.
	 * @param array<int, array<string, mixed>> $orders   The BookingOrder records.
	 * @param array<int, array<string, mixed>> $orderQueries Reference sink for the BookingOrder filters asked for.
	 *
	 * @return object The stub.
	 */
	private function stub(array $deposits, array $orders, array &$orderQueries): object {
		return new class($deposits, $orders, $orderQueries) {
			/**
			 * The schema last set.
			 *
			 * @var string
			 */
			private string $schema = '';

			/**
			 * @param array<int, array<string, mixed>> $deposits Deposits.
			 * @param array<int, array<string, mixed>> $orders Orders.
			 * @param array<int, array<string, mixed>> $orderQueries Sink for the order filters.
			 */
			public function __construct(
				private array $deposits,
				private array $orders,
				private array &$orderQueries,
			) {
			}

			public function setRegister(string $register): static {
				return $this;
			}

			public function setSchema(string $schema): static {
				$this->schema = $schema;
				return $this;
			}

			/**
			 * @param array<string, mixed> $config Query config.
			 * @param bool $_rbac Whether RBAC applies.
			 *
			 * @return array<int, array<string, mixed>>
			 */
			public function findAll(array $config = [], bool $_rbac = true): array {
				if ($this->schema === 'BookingOrder') {
					$this->orderQueries[] = $config['filters'];
					return $this->orders;
				}

				return $this->deposits;
			}

			/**
			 * @param array<string, mixed> $object Object to persist.
			 * @param ObjectSaveOptions $options Save options.
			 * @param bool $_rbac Whether RBAC applies.
			 * @param bool $_multitenancy Whether multitenancy applies.
			 *
			 * @return array<string, mixed>
			 */
			public function saveObject(array $object, ObjectSaveOptions $options = new ObjectSaveOptions(), bool $_rbac = true, bool $_multitenancy = true): array {
				return $object;
			}
		};
	}//end stub()

	/**
	 * Build the service under test.
	 *
	 * @param object                       $stub        The ObjectService stub.
	 * @param ObjectTransitionRunner|null  $transitions The transition runner.
	 *
	 * @return DepositReconciliationService
	 */
	private function service(object $stub, ?ObjectTransitionRunner $transitions): DepositReconciliationService {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn('shillinq');

		return new DepositReconciliationService(
			appConfig: $appConfig,
			logger: $this->createMock(LoggerInterface::class),
			objectService: new DuckObjectServiceAdapter($stub),
			transitions: $transitions,
		);
	}//end service()

	/**
	 * A failed deposit cancels its order that is waiting for payment.
	 *
	 * @return void
	 */
	public function testAFailedDepositCancelsItsPendingPaymentOrder(): void {
		$queries = [];
		$stub = $this->stub(
			[['paymentIntentId' => 'pi_1', 'state' => 'pending', 'orderId' => 'ord-1001']],
			[['id' => 'order-uuid-1', 'orderId' => 'ord-1001', 'state' => 'pending_payment']],
			$queries
		);
		$transitions = $this->createMock(ObjectTransitionRunner::class);
		$transitions->expects($this->once())->method('runAsSystem')->with('order-uuid-1', 'cancelUnpaid');

		$result = $this->service($stub, $transitions)->reconcile(
			paymentIntentId: 'pi_1',
			outcome: DepositReconciliationService::OUTCOME_FAILED,
			gateway: 'mollie',
		);

		self::assertSame(DepositReconciliationService::RESULT_APPLIED, $result);
		self::assertSame([['orderId' => 'ord-1001', 'state' => 'pending_payment']], $queries);
	}//end testAFailedDepositCancelsItsPendingPaymentOrder()

	/**
	 * The order lookup stays inside the deposit's administration, because an orderId is unique only there.
	 *
	 * @return void
	 */
	public function testTheOrderLookupIsScopedToTheDepositsAdministration(): void {
		$queries = [];
		$stub = $this->stub(
			[['paymentIntentId' => 'pi_1', 'state' => 'pending', 'orderId' => 'ord-1001', 'administrationId' => 'adm-1']],
			[['id' => 'order-uuid-1', 'orderId' => 'ord-1001', 'state' => 'pending_payment']],
			$queries
		);
		$transitions = $this->createMock(ObjectTransitionRunner::class);
		$transitions->expects($this->once())->method('runAsSystem')->with('order-uuid-1', 'cancelUnpaid');

		$this->service($stub, $transitions)->reconcile(
			paymentIntentId: 'pi_1',
			outcome: DepositReconciliationService::OUTCOME_FAILED,
			gateway: 'mollie',
		);

		self::assertSame(
			[['orderId' => 'ord-1001', 'state' => 'pending_payment', 'administrationId' => 'adm-1']],
			$queries
		);
	}//end testTheOrderLookupIsScopedToTheDepositsAdministration()

	/**
	 * An authorised deposit leaves the order alone.
	 *
	 * @return void
	 */
	public function testAnAuthorisedDepositDoesNotCancelTheOrder(): void {
		$queries = [];
		$stub = $this->stub(
			[['paymentIntentId' => 'pi_1', 'state' => 'pending', 'orderId' => 'ord-1001']],
			[['id' => 'order-uuid-1', 'state' => 'pending_payment']],
			$queries
		);
		$transitions = $this->createMock(ObjectTransitionRunner::class);
		$transitions->expects($this->never())->method('runAsSystem');

		$this->service($stub, $transitions)->reconcile(
			paymentIntentId: 'pi_1',
			outcome: DepositReconciliationService::OUTCOME_AUTHORIZED,
			gateway: 'mollie',
		);

		self::assertSame([], $queries);
	}//end testAnAuthorisedDepositDoesNotCancelTheOrder()

	/**
	 * A replayed failure webhook, for a deposit already failed, cancels nothing a second time.
	 *
	 * @return void
	 */
	public function testAReplayedFailureDoesNotCancelAgain(): void {
		$queries = [];
		$stub = $this->stub(
			[['paymentIntentId' => 'pi_1', 'state' => 'failed', 'orderId' => 'ord-1001']],
			[['id' => 'order-uuid-1', 'state' => 'pending_payment']],
			$queries
		);
		$transitions = $this->createMock(ObjectTransitionRunner::class);
		$transitions->expects($this->never())->method('runAsSystem');

		$result = $this->service($stub, $transitions)->reconcile(
			paymentIntentId: 'pi_1',
			outcome: DepositReconciliationService::OUTCOME_FAILED,
			gateway: 'mollie',
		);

		self::assertSame(DepositReconciliationService::RESULT_NOOP, $result);
	}//end testAReplayedFailureDoesNotCancelAgain()

	/**
	 * An order no longer waiting for payment is not cancelled.
	 *
	 * @return void
	 */
	public function testAnOrderThatIsNotPendingPaymentIsLeftAlone(): void {
		$queries = [];
		$stub = $this->stub(
			[['paymentIntentId' => 'pi_1', 'state' => 'pending', 'orderId' => 'ord-1001']],
			[],
			$queries
		);
		$transitions = $this->createMock(ObjectTransitionRunner::class);
		$transitions->expects($this->never())->method('runAsSystem');

		$result = $this->service($stub, $transitions)->reconcile(
			paymentIntentId: 'pi_1',
			outcome: DepositReconciliationService::OUTCOME_FAILED,
			gateway: 'mollie',
		);

		self::assertSame(DepositReconciliationService::RESULT_APPLIED, $result);
		self::assertCount(1, $queries);
	}//end testAnOrderThatIsNotPendingPaymentIsLeftAlone()

	/**
	 * A refused transition is logged and the deposit still counts as reconciled.
	 *
	 * @return void
	 */
	public function testARefusedCancellationDoesNotUndoTheReconciliation(): void {
		$queries = [];
		$stub = $this->stub(
			[['paymentIntentId' => 'pi_1', 'state' => 'pending', 'orderId' => 'ord-1001']],
			[['id' => 'order-uuid-1', 'state' => 'pending_payment']],
			$queries
		);
		$transitions = $this->createMock(ObjectTransitionRunner::class);
		$transitions->method('runAsSystem')->willThrowException(new RuntimeException('refused'));

		$result = $this->service($stub, $transitions)->reconcile(
			paymentIntentId: 'pi_1',
			outcome: DepositReconciliationService::OUTCOME_FAILED,
			gateway: 'mollie',
		);

		self::assertSame(DepositReconciliationService::RESULT_APPLIED, $result);
	}//end testARefusedCancellationDoesNotUndoTheReconciliation()

	/**
	 * Without a transition runner a failed deposit still reconciles and asks for no order.
	 *
	 * @return void
	 */
	public function testWithoutARunnerTheOrderIsNotTouched(): void {
		$queries = [];
		$stub = $this->stub(
			[['paymentIntentId' => 'pi_1', 'state' => 'pending', 'orderId' => 'ord-1001']],
			[['id' => 'order-uuid-1', 'state' => 'pending_payment']],
			$queries
		);

		$result = $this->service($stub, null)->reconcile(
			paymentIntentId: 'pi_1',
			outcome: DepositReconciliationService::OUTCOME_FAILED,
			gateway: 'mollie',
		);

		self::assertSame(DepositReconciliationService::RESULT_APPLIED, $result);
		self::assertSame([], $queries);
	}//end testWithoutARunnerTheOrderIsNotTouched()
}//end class
