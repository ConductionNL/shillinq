<?php

/**
 * Pays the refund of a cancelled appointment and moves its refund status.
 *
 * @category Service
 * @package  OCA\Shillinq\Service\Booking
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bookings-cancellation-rules/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service\Booking;

use OCA\Shillinq\Kernel\Contracts\RegisterLocationInterface;
use OCA\Shillinq\Service\CancellationService;
use OCA\Shillinq\Service\External\DepositPayment\DepositPaymentAdapterInterface;
use OCA\Shillinq\Util\ObjectIdentifier;
use DateTimeImmutable;
use DateTimeZone;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Asks the deposit payment adapter to pay a cancelled appointment's refund.
 *
 * The refund is paid from the appointment's deposit. When the adapter pays it,
 * the refund status becomes `processed`; when it refuses or fails, `failed`.
 * Without a refund, a paid deposit or a live adapter the status stays
 * `pending`, so the refund is paid by hand or once a gateway is connected.
 *
 * @spec openspec/specs/bookings-cancellation-rules/spec.md
 */
class AppointmentRefundPayer {

	/**
	 * Deposit states that hold money to refund.
	 *
	 * @var array<int, string>
	 */
	private const PAID_DEPOSIT_STATES = ['authorized', 'captured'];

	/**
	 * The adapter's lifecycle state for a refund it paid.
	 *
	 * @var string
	 */
	private const REFUNDED_STATE = 'voided';

	/**
	 * Construct the payer.
	 *
	 * @param CancellationService            $cancellation Moves the refund status.
	 * @param DepositPaymentAdapterInterface $deposits     Pays the refund.
	 * @param RegisterLocationInterface      $settings     Where the register lives.
	 * @param LoggerInterface                $logger       Logger.
	 */
	public function __construct(
		private readonly CancellationService $cancellation,
		private readonly DepositPaymentAdapterInterface $deposits,
		private readonly RegisterLocationInterface $settings,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Pay the refund of a cancelled appointment and return it with its refund status moved.
	 *
	 * @param object               $objects   OpenRegister's object service.
	 * @param array<string, mixed> $cancelled A cancelled appointment with `refundStatus = pending`.
	 *
	 * @return array<string, mixed> The appointment, `processed`, `failed` or still `pending`.
	 *
	 * @spec openspec/specs/bookings-cancellation-rules/spec.md#requirement-cancellation-service-layer
	 */
	public function pay(object $objects, array $cancelled): array {
		if ($this->isPayable(cancelled: $cancelled) === false) {
			return $cancelled;
		}

		$deposit = $this->depositOf(objects: $objects, appointment: $cancelled);
		if ($deposit === null) {
			return $cancelled;
		}

		$paidAt = null;
		if ($this->refunded(deposit: $deposit, cancelled: $cancelled) === true) {
			$paidAt = new DateTimeImmutable('now', new DateTimeZone('UTC'));
		}

		return $this->cancellation->settleRefund(appointment: $cancelled, paidAt: $paidAt);
	}//end pay()

	/**
	 * Whether the refund is pending, positive and an adapter is live to pay it.
	 *
	 * @param array<string, mixed> $cancelled A cancelled appointment.
	 *
	 * @return bool
	 */
	private function isPayable(array $cancelled): bool {
		return (int)($cancelled['refundAmount'] ?? 0) > 0
			&& ($cancelled['refundStatus'] ?? null) === CancellationService::REFUND_STATUS_PENDING
			&& $this->deposits->isDormant() === false;
	}//end isPayable()

	/**
	 * Ask the adapter for the refund: true when it paid it.
	 *
	 * @param array<string, mixed> $deposit   The paid deposit.
	 * @param array<string, mixed> $cancelled The cancelled appointment (amount and id).
	 *
	 * @return bool Whether the refund was paid.
	 */
	private function refunded(array $deposit, array $cancelled): bool {
		try {
			$request = $this->refundRequest(deposit: $deposit, cancelled: $cancelled);
			$result  = $this->deposits->initiateRefund((string)($deposit['paymentIntentId'] ?? ''), $request);
		} catch (Throwable $e) {
			$this->logger->error(
				'Shillinq: refunding a cancelled appointment failed',
				['appointmentId' => ($cancelled['appointmentId'] ?? ''), 'exception' => $e->getMessage()]
			);
			return false;
		}

		return $result->lifecycleState === self::REFUNDED_STATE;
	}//end refunded()

	/**
	 * The refund request the adapter receives.
	 *
	 * @param array<string, mixed> $deposit   The paid deposit.
	 * @param array<string, mixed> $cancelled The cancelled appointment.
	 *
	 * @return array<string, mixed>
	 */
	private function refundRequest(array $deposit, array $cancelled): array {
		return [
			'amount' => ['value' => (int)($cancelled['refundAmount'] ?? 0), 'currency' => (string)($deposit['currencyCode'] ?? 'EUR')],
			'reason' => 'bookingCancelled',
			'metadata' => [
				'depositPaymentId' => (string)($deposit['id'] ?? ''),
				'creditNoteId' => null,
				'correlationId' => 'cancellation-'.(string)($cancelled['appointmentId'] ?? ''),
			],
		];
	}//end refundRequest()

	/**
	 * The appointment's paid deposit, or null.
	 *
	 * @param object               $objects     OpenRegister's object service.
	 * @param array<string, mixed> $appointment The appointment.
	 *
	 * @return array<string, mixed>|null The deposit.
	 */
	private function depositOf(object $objects, array $appointment): ?array {
		$id = trim((string)($appointment['depositPaymentId'] ?? ''));
		if ($id === '') {
			return null;
		}

		$deposit = ObjectIdentifier::recordWithId(candidate: $this->findDeposit(objects: $objects, id: $id));
		if ($deposit === null || in_array((string)($deposit['state'] ?? ''), self::PAID_DEPOSIT_STATES, true) === false) {
			return null;
		}

		return $deposit;
	}//end depositOf()

	/**
	 * Read one deposit, or null when it cannot be read.
	 *
	 * @param object $objects OpenRegister's object service.
	 * @param string $id      The deposit id.
	 *
	 * @return mixed The record the register returned, or null.
	 */
	private function findDeposit(object $objects, string $id): mixed {
		try {
			return ObjectIdentifier::findScopedOrNull(
				scoped: $objects->setRegister($this->settings->getRegisterSlug())->setSchema('DepositPayment'),
				id: $id,
				named: ['_rbac' => false, '_multitenancy' => false]
			);
		} catch (Throwable $e) {
			$this->logger->warning(
				'Shillinq: the deposit of a cancelled appointment could not be read',
				['depositPaymentId' => $id, 'exception' => $e->getMessage()]
			);
			return null;
		}
	}//end findDeposit()
}//end class
