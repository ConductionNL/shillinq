<?php

/**
 * Unit tests for NotificationDeliveryCounts.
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
 * @spec openspec/specs/bookings-notification-triggers/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Shillinq\Service\NotificationDeliveryCounts;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Tests the send counts and failure list of the notification monitor.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
final class NotificationDeliveryCountsTest extends TestCase {

	/**
	 * Mock object service.
	 *
	 * @var ObjectServiceInterface&MockObject
	 */
	private ObjectServiceInterface&MockObject $objectService;

	/**
	 * Set up a fluent object service mock.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->objectService = $this->createMock(ObjectServiceInterface::class);
		$this->objectService->method('setRegister')->willReturnSelf();
		$this->objectService->method('setSchema')->willReturnSelf();
	}//end setUp()

	/**
	 * The three windows are read with their own limit and the failed ones of today are listed.
	 *
	 * @return void
	 */
	public function testCountsEachWindowAndListsTodaysFailures(): void {
		$today = [
			['id' => 1, 'status' => 'sent'],
			['id' => 2, 'status' => 'failed'],
			['id' => 3, 'status' => 'sent'],
			['id' => 4, 'status' => 'failed'],
		];
		$week = array_merge($today, [['id' => 5, 'status' => 'sent'], ['id' => 6, 'status' => 'failed']]);
		$month = array_merge($week, [['id' => 7, 'status' => 'sent']]);

		$calls = [];
		$this->objectService->expects($this->exactly(3))
			->method('findAll')
			->willReturnCallback(
				function (array $query) use (&$calls, $today, $week, $month): array {
					$calls[] = $query;
					return [$today, $week, $month][(count($calls) - 1)];
				}
			);

		$result = (new NotificationDeliveryCounts($this->objectService))->read('shillinq');

		$this->assertSame(['today' => 4, 'week' => 6, 'month' => 7, 'failed' => 2], $result['counts']);
		$this->assertSame([['id' => 2, 'status' => 'failed'], ['id' => 4, 'status' => 'failed']], $result['recentFailures']);
		$this->assertSame([1000, 5000, 10000], array_column($calls, 'limit'));
		foreach ($calls as $call) {
			$this->assertArrayHasKey('sentAt[gte]', $call['filters']);
		}

		$this->assertLessThan($calls[0]['filters']['sentAt[gte]'], $calls[1]['filters']['sentAt[gte]']);
		$this->assertLessThan($calls[1]['filters']['sentAt[gte]'], $calls[2]['filters']['sentAt[gte]']);
		$this->assertStringContainsString('T00:00:00', $calls[0]['filters']['sentAt[gte]']);
	}//end testCountsEachWindowAndListsTodaysFailures()

	/**
	 * With no deliveries every count is zero and no failure is listed.
	 *
	 * @return void
	 */
	public function testNoDeliveriesGivesZeroCounts(): void {
		$this->objectService->expects($this->exactly(3))->method('findAll')->willReturn([]);

		$result = (new NotificationDeliveryCounts($this->objectService))->read('shillinq');

		$this->assertSame(['today' => 0, 'week' => 0, 'month' => 0, 'failed' => 0], $result['counts']);
		$this->assertSame([], $result['recentFailures']);
	}//end testNoDeliveriesGivesZeroCounts()

	/**
	 * A delivery without a status is not counted as failed.
	 *
	 * @return void
	 */
	public function testDeliveryWithoutStatusIsNotAFailure(): void {
		$this->objectService->expects($this->exactly(3))->method('findAll')->willReturn([['id' => 1], ['id' => 2, 'status' => 'failed']]);

		$result = (new NotificationDeliveryCounts($this->objectService))->read('shillinq');

		$this->assertSame(1, $result['counts']['failed']);
		$this->assertSame([['id' => 2, 'status' => 'failed']], $result['recentFailures']);
	}//end testDeliveryWithoutStatusIsNotAFailure()
}//end class
