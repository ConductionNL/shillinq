<?php

/**
 * Unit tests for how BookingEventListener maps object events to booking events.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bookings-notification-triggers/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Listener;

use OCA\Shillinq\Listener\BookingEventListener;
use OCA\Shillinq\Service\BookingNotificationService;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * A stand-in for an OpenRegister object event; the listener reads its class name.
 */
class ObjectCreatedStubEvent extends Event {

	/**
	 * @param string       $schema The schema slug.
	 * @param array<mixed> $object The object payload.
	 */
	public function __construct(private string $schema, private array $object) {
		parent::__construct();
	}//end __construct()

	/**
	 * @return string The schema slug.
	 */
	public function getSchema(): string {
		return $this->schema;
	}//end getSchema()

	/**
	 * @return array<mixed> The object payload.
	 */
	public function getObject(): array {
		return $this->object;
	}//end getObject()
}//end class

/**
 * Same stand-in, named like an update event.
 */
class ObjectUpdatedStubEvent extends ObjectCreatedStubEvent {
}//end class

/**
 * Same stand-in, named like a delete event.
 */
class ObjectDeletedStubEvent extends ObjectCreatedStubEvent {
}//end class

/**
 * Tests for the routing of object events to booking.created, changed and cancelled.
 *
 * @spec openspec/specs/bookings-notification-triggers/spec.md
 */
class BookingEventListenerRoutingTest extends TestCase {

	/**
	 * The notification service double.
	 *
	 * @var BookingNotificationService&MockObject
	 */
	private BookingNotificationService&MockObject $service;

	/**
	 * The listener under test.
	 *
	 * @var BookingEventListener
	 */
	private BookingEventListener $listener;

	/**
	 * Build the listener around a mocked service.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->service = $this->createMock(originalClassName: BookingNotificationService::class);
		$this->listener = new BookingEventListener(
			notificationService: $this->service,
			logger: $this->createMock(originalClassName: LoggerInterface::class),
		);
	}//end setUp()

	/**
	 * A saved new booking is passed on as booking.created with its payload.
	 *
	 * @return void
	 */
	public function testANewBookingFiresTheCreatedTrigger(): void {
		$booking = ['id' => 'b-1', 'status' => 'confirmed'];
		$this->service->expects(static::once())->method('evaluateEventTrigger')->with('created', $booking);

		$this->listener->handle(event: new ObjectCreatedStubEvent('Booking', $booking));
	}//end testANewBookingFiresTheCreatedTrigger()

	/**
	 * A saved change to a booking is passed on as booking.changed.
	 *
	 * @return void
	 */
	public function testAnUpdatedBookingFiresTheChangedTrigger(): void {
		$booking = ['id' => 'b-2', 'startTime' => '2026-06-01T14:00:00Z'];
		$this->service->expects(static::once())->method('evaluateEventTrigger')->with('changed', $booking);

		$this->listener->handle(event: new ObjectUpdatedStubEvent('booking', $booking));
	}//end testAnUpdatedBookingFiresTheChangedTrigger()

	/**
	 * A removed booking is passed on as booking.cancelled.
	 *
	 * @return void
	 */
	public function testARemovedBookingFiresTheCancelledTrigger(): void {
		$booking = ['id' => 'b-3', 'status' => 'cancelled'];
		$this->service->expects(static::once())->method('evaluateEventTrigger')->with('cancelled', $booking);

		$this->listener->handle(event: new ObjectDeletedStubEvent('Booking', $booking));
	}//end testARemovedBookingFiresTheCancelledTrigger()

	/**
	 * An object of another schema never reaches the notification service.
	 *
	 * @return void
	 */
	public function testAnObjectOfAnotherSchemaFiresNothing(): void {
		$this->service->expects(static::never())->method('evaluateEventTrigger');

		$this->listener->handle(event: new ObjectCreatedStubEvent('Invoice', ['id' => 'i-1']));
	}//end testAnObjectOfAnotherSchemaFiresNothing()
}//end class
