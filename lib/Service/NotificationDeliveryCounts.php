<?php

/**
 * Notification Delivery Counts
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The send counts of the notification monitor (today, week, month) and today's failed deliveries.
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
 * @spec openspec/specs/bookings-notification-triggers/spec.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service;

use DateTimeImmutable;
use DateTimeZone;
use OCA\OpenRegister\Contract\ObjectServiceInterface;

/**
 * The send counts of the notification monitor (today, week, month) and today's failed deliveries.
 *
 * @spec openspec/specs/bookings-notification-triggers/spec.md
 */
class NotificationDeliveryCounts {
	/**
	 * Constructor.
	 *
	 * @param ObjectServiceInterface $objectService OpenRegister's object service.
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
	) {
	}//end __construct()

	/**
	 * Send counts (today/week/month) and today's failed deliveries.
	 *
	 * @param string $registerSlug The register of the deliveries.
	 *
	 * @return array{counts: array<string, int>, recentFailures: array<int, mixed>}
	 *
	 * @spec openspec/specs/bookings-notification-triggers/spec.md
	 */
	public function read(string $registerSlug): array {
		$todayStart = (new DateTimeImmutable('today', new DateTimeZone('UTC')))->format('c');
		$weekStart = (new DateTimeImmutable('-7 days', new DateTimeZone('UTC')))->format('c');
		$monthStart = (new DateTimeImmutable('-30 days', new DateTimeZone('UTC')))->format('c');

		$todayDeliveries = $this->objectService
			->setRegister($registerSlug)
			->setSchema('NotificationDelivery')
			->findAll(['filters' => ['sentAt[gte]' => $todayStart], 'limit' => 1000]);
		$weekDeliveries = $this->objectService
			->setRegister($registerSlug)
			->setSchema('NotificationDelivery')
			->findAll(['filters' => ['sentAt[gte]' => $weekStart], 'limit' => 5000]);
		$monthDeliveries = $this->objectService
			->setRegister($registerSlug)
			->setSchema('NotificationDelivery')
			->findAll(['filters' => ['sentAt[gte]' => $monthStart], 'limit' => 10000]);

		$recentFailures = array_filter(
			$todayDeliveries,
			static fn (array $delivery): bool => ($delivery['status'] ?? '') === 'failed'
		);

		return [
			'counts' => [
				'today' => count($todayDeliveries),
				'week' => count($weekDeliveries),
				'month' => count($monthDeliveries),
				'failed' => count($recentFailures),
			],
			'recentFailures' => array_values($recentFailures),
		];
	}//end read()
}//end class
