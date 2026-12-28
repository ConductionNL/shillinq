<?php

/**
 * NotificationRateLimitTest — the lookups that cap booking notifications per booking and per organiser.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/bookings-notification-triggers/tasks.md#task-9
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\Shillinq\Service\NotificationRateLimit;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Service\NotificationRateLimit.
 */
final class NotificationRateLimitTest extends TestCase {

	public function testTheBookingQueryReadsOneMoreThanTheLimitSinceTheGivenTime(): void {
		$limit = new NotificationRateLimit('b-1', 'o-1', 3, 10);

		$this->assertSame(
			['filters' => ['bookingId' => 'b-1', 'sentAt[gte]' => '2026-12-27T00:00:00Z'], 'limit' => 4],
			$limit->bookingQuery('2026-12-27T00:00:00Z')
		);
	}

	public function testTheOrganizerQueryReadsOneMoreThanTheLimitSinceTheGivenTime(): void {
		$limit = new NotificationRateLimit('b-1', 'o-1', 3, 10);

		$this->assertSame(
			['filters' => ['organizerId' => 'o-1', 'sentAt[gte]' => '2026-12-27T00:00:00Z'], 'limit' => 11],
			$limit->organizerQuery('2026-12-27T00:00:00Z')
		);
	}

	public function testTheLimitsAreExposedAsGiven(): void {
		$limit = new NotificationRateLimit('b-1', 'o-1', 3, 10);

		$this->assertSame(3, $limit->perBooking);
		$this->assertSame(10, $limit->perOrganizer);
	}
}
