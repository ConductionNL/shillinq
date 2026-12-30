<?php

/**
 * Unit tests for DepositOrderCancellation.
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

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Shillinq\Service\DepositOrderCancellation;
use OCA\Shillinq\Service\Lifecycle\ObjectTransitionRunner;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * A failed deposit cancels the booking order that waits for it, and nothing else.
 */
final class DepositOrderCancellationTest extends TestCase {

	/**
	 * The lookups the fake object service received: register, schema and findAll config.
	 *
	 * @var list<array<string, mixed>>
	 */
	private array $lookups = [];

	/**
	 * An object service that answers every BookingOrder lookup with `$orders`.
	 *
	 * @param list<array<string, mixed>> $orders The orders it finds.
	 *
	 * @return ObjectServiceInterface The fake.
	 */
	private function objects(array $orders): ObjectServiceInterface {
		$this->lookups = [];
		$lookup        = [];
		$service       = $this->createMock(ObjectServiceInterface::class);
		$service->method('setRegister')->willReturnCallback(function (string|int $register) use ($service, &$lookup): ObjectServiceInterface {
			$lookup = ['register' => $register];
			return $service;
		});
		$service->method('setSchema')->willReturnCallback(function (string|int $schema) use ($service, &$lookup): ObjectServiceInterface {
			$lookup['schema'] = $schema;
			return $service;
		});
		$service->method('findAll')->willReturnCallback(function (...$args) use ($orders, &$lookup): array {
			$lookup['config'] = ($args[0] ?? null);
			$lookup['rbac']   = ($args[1] ?? null);
			$this->lookups[]  = $lookup;
			return $orders;
		});

		return $service;
	}//end objects()

	/**
	 * A deposit for an order looks up that order, pending payment, and cancels it as the system.
	 *
	 * @return void
	 */
	public function testAFailedDepositCancelsItsPendingOrder(): void {
		$transitions = $this->createMock(ObjectTransitionRunner::class);
		$transitions->expects($this->once())->method('runAsSystem')->with('order-1', 'cancelUnpaid');
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('warning');

		(new DepositOrderCancellation($this->objects([['id' => 'order-1']]), $transitions, $logger))
			->cancelFor('shillinq', ['orderId' => 'ORD-7']);

		$this->assertSame(
			[['register' => 'shillinq', 'schema' => 'BookingOrder', 'config' => ['filters' => ['orderId' => 'ORD-7', 'state' => 'pending_payment'], 'limit' => 1], 'rbac' => false]],
			$this->lookups
		);
	}//end testAFailedDepositCancelsItsPendingOrder()

	/**
	 * The deposit's administration narrows the lookup to that administration's order.
	 *
	 * @return void
	 */
	public function testTheDepositsAdministrationNarrowsTheLookup(): void {
		$transitions = $this->createMock(ObjectTransitionRunner::class);
		$transitions->expects($this->once())->method('runAsSystem')->with('order-2', 'cancelUnpaid');

		(new DepositOrderCancellation($this->objects([['id' => 'order-2']]), $transitions, $this->createMock(LoggerInterface::class)))
			->cancelFor('shillinq', ['orderId' => 'ORD-8', 'administrationId' => 'adm-3']);

		$this->assertSame(['orderId' => 'ORD-8', 'state' => 'pending_payment', 'administrationId' => 'adm-3'], $this->lookups[0]['config']['filters']);
	}//end testTheDepositsAdministrationNarrowsTheLookup()

	/**
	 * An order whose id sits only in its `@self` block is still cancelled.
	 *
	 * @return void
	 */
	public function testAnOrderIdInTheSelfBlockIsUsed(): void {
		$transitions = $this->createMock(ObjectTransitionRunner::class);
		$transitions->expects($this->once())->method('runAsSystem')->with('order-3', 'cancelUnpaid');

		(new DepositOrderCancellation($this->objects([['@self' => ['id' => 'order-3']]]), $transitions, $this->createMock(LoggerInterface::class)))
			->cancelFor('shillinq', ['orderId' => 'ORD-9']);
	}//end testAnOrderIdInTheSelfBlockIsUsed()

	/**
	 * A deposit without an order reference looks nothing up and cancels nothing.
	 *
	 * @return void
	 */
	public function testADepositWithoutAnOrderCancelsNothing(): void {
		$transitions = $this->createMock(ObjectTransitionRunner::class);
		$transitions->expects($this->never())->method('runAsSystem');

		(new DepositOrderCancellation($this->objects([['id' => 'order-4']]), $transitions, $this->createMock(LoggerInterface::class)))
			->cancelFor('shillinq', ['orderId' => '', 'administrationId' => 'adm-3']);

		$this->assertSame([], $this->lookups);
	}//end testADepositWithoutAnOrderCancelsNothing()

	/**
	 * When no order waits for payment, nothing is cancelled.
	 *
	 * @return void
	 */
	public function testNoPendingOrderCancelsNothing(): void {
		$transitions = $this->createMock(ObjectTransitionRunner::class);
		$transitions->expects($this->never())->method('runAsSystem');

		(new DepositOrderCancellation($this->objects([]), $transitions, $this->createMock(LoggerInterface::class)))
			->cancelFor('shillinq', ['orderId' => 'ORD-10']);

		$this->assertCount(1, $this->lookups);
	}//end testNoPendingOrderCancelsNothing()

	/**
	 * A refused cancellation is logged as a warning naming the order, and not thrown.
	 *
	 * @return void
	 */
	public function testARefusedCancellationIsLoggedNotThrown(): void {
		$transitions = $this->createMock(ObjectTransitionRunner::class);
		$transitions->method('runAsSystem')->willThrowException(new RuntimeException('guard refused'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'Shillinq: the order of a failed deposit could not be cancelled',
			['orderUuid' => 'order-5', 'exception' => 'guard refused']
		);

		(new DepositOrderCancellation($this->objects([['id' => 'order-5']]), $transitions, $logger))
			->cancelFor('shillinq', ['orderId' => 'ORD-11']);
	}//end testARefusedCancellationIsLoggedNotThrown()
}//end class
