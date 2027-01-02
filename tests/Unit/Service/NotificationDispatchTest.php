<?php

/**
 * Notification Dispatch Test
 *
 * Unit tests for a booking trigger notification to one recipient.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://shillinq.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\Shillinq\Service\NotificationDispatch;
use OCA\Shillinq\Service\OpenconnectorNotification;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * A trigger's notification to one recipient about one booking reads its channels, address, message and audit record.
 *
 * @spec openspec/changes/archive/2026-06-14-bookings-notification-triggers/tasks.md#task-2
 */
#[CoversClass(NotificationDispatch::class)]
#[UsesClass(OpenconnectorNotification::class)]
class NotificationDispatchTest extends TestCase {

	/**
	 * A dispatch of a booking trigger to the given recipient.
	 *
	 * @param array<string, mixed> $recipient The recipient.
	 *
	 * @return NotificationDispatch
	 */
	private function dispatch(array $recipient): NotificationDispatch {
		return new NotificationDispatch(
			trigger: ['name' => 'Reminder', 'eventType' => 'booking.reminder'],
			recipient: $recipient,
			template: ['id' => 'tpl-1', 'name' => 'Reminder mail'],
			booking: ['id' => 42]
		);
	}//end dispatch()

	/**
	 * The recipient's channels are kept in order, and email is the default.
	 *
	 * @return void
	 */
	public function testChannelsKeepTheRecipientsOrderAndDefaultToEmail(): void {
		self::assertSame(expected: ['sms', 'email'], actual: $this->dispatch(recipient: ['channels' => ['sms', 'email']])->channels());
		self::assertSame(expected: ['email'], actual: $this->dispatch(recipient: [])->channels());
	}//end testChannelsKeepTheRecipientsOrderAndDefaultToEmail()

	/**
	 * The address is the recipient's, and empty when there is none.
	 *
	 * @return void
	 */
	public function testAddressIsTheRecipientsOrEmpty(): void {
		self::assertSame(expected: 'anna@example.com', actual: $this->dispatch(recipient: ['address' => 'anna@example.com'])->address());
		self::assertSame(expected: '', actual: $this->dispatch(recipient: ['role' => 'client'])->address());
	}//end testAddressIsTheRecipientsOrEmpty()

	/**
	 * The notification on a channel carries the rendered subject and body, the address and the template id.
	 *
	 * @return void
	 */
	public function testViaBuildsTheNotificationOnAChannel(): void {
		$dispatch     = $this->dispatch(recipient: ['address' => 'anna@example.com']);
		$notification = $dispatch->via(channel: 'email', rendered: ['subject' => 'See you', 'body' => 'Tomorrow at 10']);

		self::assertSame(
			expected: [
				'channelAdapter' => 'email',
				'recipient'      => 'anna@example.com',
				'subject'        => 'See you',
				'body'           => 'Tomorrow at 10',
				'templateId'     => 'tpl-1',
			],
			actual: $notification->payload()
		);
		self::assertSame(expected: '', actual: $this->dispatch(recipient: [])->via(channel: 'sms', rendered: [])->subject);
	}//end testViaBuildsTheNotificationOnAChannel()

	/**
	 * The audit record names the trigger, booking, recipient, channel, template and retries.
	 *
	 * @return void
	 */
	public function testAuditRecordNamesTheAttempt(): void {
		$record = $this->dispatch(recipient: ['address' => 'anna@example.com'])->auditRecord(channel: 'sms', retryCount: 2);

		self::assertSame(
			expected: [
				'triggerName'  => 'Reminder',
				'triggerType'  => 'booking.reminder',
				'bookingId'    => '42',
				'recipient'    => 'anna@example.com',
				'channel'      => 'sms',
				'templateName' => 'Reminder mail',
				'retryCount'   => 2,
			],
			actual: $record
		);
	}//end testAuditRecordNamesTheAttempt()
}//end class
