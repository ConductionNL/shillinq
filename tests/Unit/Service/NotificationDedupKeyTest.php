<?php

/**
 * Unit tests for NotificationDedupKey.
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
 * @spec openspec/changes/bookings-notification-triggers/tasks.md#task-9
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\Shillinq\Service\NotificationDedupKey;
use PHPUnit\Framework\TestCase;

/**
 * The key that finds an earlier notification for the same booking, recipient and trigger.
 *
 * @covers \OCA\Shillinq\Service\NotificationDedupKey
 */
class NotificationDedupKeyTest extends TestCase {

	/**
	 * The query filters on all three key parts and the window start, and asks for one hit.
	 *
	 * @return void
	 */
	public function testTheQueryFiltersOnTheKeyAndTheWindowStart(): void {
		$key = new NotificationDedupKey(
			bookingId: 'booking-1',
			recipient: 'anna@example.nl',
			triggerType: 'reminder',
			windowMinutes: 60
		);

		$this->assertSame(
			expected: [
				'filters' => [
					'bookingId'   => 'booking-1',
					'recipient'   => 'anna@example.nl',
					'triggerType' => 'reminder',
					'sentAt[gte]' => '2026-12-28T09:00:00+00:00',
				],
				'limit'   => 1,
			],
			actual: $key->query(since: '2026-12-28T09:00:00+00:00')
		);
		$this->assertSame(expected: 60, actual: $key->windowMinutes);
	}//end testTheQueryFiltersOnTheKeyAndTheWindowStart()

	/**
	 * Two keys that differ only in trigger type look for different notifications.
	 *
	 * @return void
	 */
	public function testADifferentTriggerIsADifferentKey(): void {
		$reminder     = new NotificationDedupKey(bookingId: 'b', recipient: 'r', triggerType: 'reminder', windowMinutes: 5);
		$confirmation = new NotificationDedupKey(bookingId: 'b', recipient: 'r', triggerType: 'confirmation', windowMinutes: 5);

		$this->assertSame(expected: 'reminder', actual: $reminder->query(since: 'x')['filters']['triggerType']);
		$this->assertSame(expected: 'confirmation', actual: $confirmation->query(since: 'x')['filters']['triggerType']);
	}//end testADifferentTriggerIsADifferentKey()
}//end class
