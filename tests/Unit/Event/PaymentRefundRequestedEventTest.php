<?php

/**
 * Unit tests for PaymentRefundRequestedEvent.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Event
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/object-payment-requests/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Event;

use OCA\Shillinq\Event\PaymentRefundRequestedEvent;
use PHPUnit\Framework\TestCase;

/**
 * The refund command carries who asks and why, and is answered in place.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
final class PaymentRefundRequestedEventTest extends TestCase {

	/**
	 * The command keeps what the asking app gave it and starts unhandled.
	 *
	 * @return void
	 */
	public function testItCarriesTheAskingAppsValuesAndStartsUnhandled(): void {
		$event = new PaymentRefundRequestedEvent(
			sourceApp: 'pipelinq',
			paymentRequestId: 'pr-1',
			reason: 'duplicate',
			correlationId: 'c-1',
		);

		$carried = [$event->getSourceApp(), $event->getPaymentRequestId(), $event->getReason(), $event->getCorrelationId()];
		$this->assertSame(expected: ['pipelinq', 'pr-1', 'duplicate', 'c-1'], actual: $carried);
		$this->assertFalse(condition: $event->isHandled());
		$this->assertNull(actual: $event->getResult());
		$this->assertNull(actual: $event->getError());

	}//end testItCarriesTheAskingAppsValuesAndStartsUnhandled()

	/**
	 * Accepting answers with the contract version, the request and the new state.
	 *
	 * @return void
	 */
	public function testAcceptingAnswersInPlace(): void {
		$event = new PaymentRefundRequestedEvent(sourceApp: 'pipelinq', paymentRequestId: 'pr-1');
		$event->accept(state: 'refunded');

		$this->assertTrue(condition: $event->isHandled());
		$this->assertSame(
			expected: ['contractVersion' => PaymentRefundRequestedEvent::CONTRACT_VERSION, 'paymentRequestId' => 'pr-1', 'state' => 'refunded'],
			actual: $event->getResult()
		);
		$this->assertNull(actual: $event->getError());

	}//end testAcceptingAnswersInPlace()

	/**
	 * Refusing clears an earlier answer and keeps the reason.
	 *
	 * @return void
	 */
	public function testRefusingClearsAnEarlierAnswer(): void {
		$event = new PaymentRefundRequestedEvent(sourceApp: 'pipelinq', paymentRequestId: 'pr-1');
		$event->accept(state: 'refunded');
		$event->refuse(error: 'not settled');

		$this->assertFalse(condition: $event->isHandled());
		$this->assertNull(actual: $event->getResult());
		$this->assertSame(expected: 'not settled', actual: $event->getError());

	}//end testRefusingClearsAnEarlierAnswer()
}//end class
