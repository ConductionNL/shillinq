<?php

/**
 * Shillinq DepositOrderCancellation.
 *
 * Cancels the booking Order that waits for a deposit that failed.
 *
 * @category Service
 * @package  OCA\Shillinq\Service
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

namespace OCA\Shillinq\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Shillinq\Service\Lifecycle\ObjectTransitionRunner;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Runs the BookingOrder `cancelUnpaid` transition for the order of a failed deposit.
 *
 * @spec openspec/specs/bookings-deposits/spec.md (REQ-DP-004)
 */
class DepositOrderCancellation {

	/**
	 * Constructor.
	 *
	 * @param ObjectServiceInterface $objectService OpenRegister's object service.
	 * @param ObjectTransitionRunner $transitions   Runs the declared transition as the system.
	 * @param LoggerInterface        $logger        Logger.
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
		private readonly ObjectTransitionRunner $transitions,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Cancel the deposit's order when it is still waiting for payment.
	 *
	 * A refused or failing transition is logged and never thrown.
	 *
	 * @param string               $registerSlug The register slug.
	 * @param array<string, mixed> $deposit      The failed deposit.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bookings-deposits/spec.md (REQ-DP-004)
	 */
	public function cancelFor(string $registerSlug, array $deposit): void {
		$uuid = $this->pendingOrderUuid(registerSlug: $registerSlug, deposit: $deposit);
		if ($uuid !== '') {
			$this->cancel(uuid: $uuid);
		}
	}//end cancelFor()

	/**
	 * Run the cancel transition on the order; a refusal is logged, never thrown.
	 *
	 * @param string $uuid The order's uuid.
	 *
	 * @return void
	 */
	private function cancel(string $uuid): void {
		try {
			$this->transitions->runAsSystem(objectId: $uuid, action: 'cancelUnpaid');
		} catch (Throwable $e) {
			$this->logger->warning(
				'Shillinq: the order of a failed deposit could not be cancelled',
				['orderUuid' => $uuid, 'exception' => $e->getMessage()]
			);
		}
	}//end cancel()

	/**
	 * The uuid of the order still in pending_payment that the deposit secures, or ''.
	 *
	 * An orderId is unique only within its administration, so the lookup is scoped to the
	 * deposit's administration: RBAC is off here and must not reach another tenant's order.
	 *
	 * @param string               $registerSlug The register slug.
	 * @param array<string, mixed> $deposit      The failed deposit.
	 *
	 * @return string
	 */
	private function pendingOrderUuid(string $registerSlug, array $deposit): string {
		$filters = $this->orderFilters(deposit: $deposit);
		if ($filters === []) {
			return '';
		}

		$orders = $this->objectService
			->setRegister($registerSlug)
			->setSchema('BookingOrder')
			->findAll(config: ['filters' => $filters, 'limit' => 1], _rbac: false);

		return (string)($orders[0]['id'] ?? ($orders[0]['@self']['id'] ?? ''));
	}//end pendingOrderUuid()

	/**
	 * The filters that find the deposit's pending order inside its administration; none without an order id.
	 *
	 * @param array<string, mixed> $deposit The failed deposit.
	 *
	 * @return array<string, string>
	 */
	private function orderFilters(array $deposit): array {
		$orderRef = (string)($deposit['orderId'] ?? '');
		if ($orderRef === '') {
			return [];
		}

		$filters        = ['orderId' => $orderRef, 'state' => 'pending_payment'];
		$administration = (string)($deposit['administrationId'] ?? '');
		if ($administration !== '') {
			$filters['administrationId'] = $administration;
		}

		return $filters;
	}//end orderFilters()
}//end class
