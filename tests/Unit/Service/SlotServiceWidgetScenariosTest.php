<?php

/**
 * Unit tests for the self-service widget slot scenarios.
 *
 * The slot list of a day is computed around the confirmed appointments, and a repeated request within five
 * minutes is served from the cache.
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
 * @spec openspec/specs/bookings-self-service-widget/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\Shillinq\Service\RegisterLocation;
use OCA\Shillinq\Service\SlotService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\ICache;
use OCP\ICacheFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Tests for the widget slot scenarios of SlotService.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
#[CoversClass(SlotService::class)]
#[UsesClass(\OCA\Shillinq\Service\Booking\AvailabilityWindows::class)]
final class SlotServiceWidgetScenariosTest extends TestCase {

	/**
	 * A 45 minute service on a day open from 09:00 to 18:00 offers slots around a confirmed 10:00 to 10:45 appointment.
	 *
	 * @spec openspec/specs/bookings-self-service-widget/spec.md#scenario-retrieve-slots-for-a-service-on-a-given-date
	 *
	 * @return void
	 */
	public function testSlotsLeaveOutTheConfirmedAppointment(): void {
		$service = $this->service(cache: null, reads: $reads);

		$slots = $service->enumerateSlotsPublic(
			day: ['date' => '2026-05-22', 'openingTime' => '09:00', 'closingTime' => '18:00', 'durationMinutes' => 45],
			existingAppointments: [['startTime' => '2026-05-22T10:00:00Z', 'endTime' => '2026-05-22T10:45:00Z']],
			allowOverlap: false,
		);

		$starts = array_column($slots, 'startTime');
		self::assertContains('2026-05-22T09:00:00Z', $starts);
		self::assertContains('2026-05-22T10:45:00Z', $starts);
		self::assertContains('2026-05-22T11:30:00Z', $starts);
		self::assertNotContains('2026-05-22T10:00:00Z', $starts);
		foreach ($slots as $slot) {
			$overlaps = ($slot['startTime'] < '2026-05-22T10:45:00Z' && $slot['endTime'] > '2026-05-22T10:00:00Z');
			self::assertFalse($overlaps, 'no slot overlaps the confirmed appointment: ' . $slot['startTime']);
		}

		$first = array_values(array_filter($slots, static fn (array $s): bool => $s['startTime'] === '2026-05-22T09:00:00Z'))[0];
		self::assertSame('2026-05-22T09:45:00Z', $first['endTime']);

	}//end testSlotsLeaveOutTheConfirmedAppointment()

	/**
	 * The same request two minutes later is served from the cache, with the same ETag and no new read.
	 *
	 * @spec openspec/specs/bookings-self-service-widget/spec.md#scenario-slots-endpoint-caches-results-for-5-minutes
	 *
	 * @return void
	 */
	public function testARepeatedRequestIsServedFromTheCache(): void {
		$cache   = new class implements ICache {
			/**
			 * What was stored, by key.
			 *
			 * @var array<string, mixed>
			 */
			public array $stored = [];

			/**
			 * The time to live each key was stored with.
			 *
			 * @var array<string, int>
			 */
			public array $ttls = [];

			public function get($key) {
				return ($this->stored[$key] ?? null);
			}

			public function set($key, $value, $ttl = 0) {
				$this->stored[$key] = $value;
				$this->ttls[$key]   = $ttl;
				return true;
			}

			public function hasKey($key) {
				return array_key_exists($key, $this->stored);
			}

			public function remove($key) {
				unset($this->stored[$key]);
				return true;
			}

			public function clear($prefix = '') {
				$this->stored = [];
				return true;
			}

			public static function isAvailable(): bool {
				return true;
			}
		};
		$service = $this->service(cache: $cache, reads: $reads);

		$first  = $service->getAvailableSlots('svc-1', 'room-1', '2026-05-22');
		$readsAfterFirst = count($reads);
		$second = $service->getAvailableSlots('svc-1', 'room-1', '2026-05-22');

		self::assertFalse($first['cached']);
		self::assertNotSame([], $first['slots']);
		self::assertSame(300, array_values($cache->ttls)[0]);
		self::assertTrue($second['cached']);
		self::assertSame($first['etag'], $second['etag']);
		self::assertSame($first['slots'], $second['slots']);
		self::assertSame($readsAfterFirst, count($reads), 'the second request reads nothing');

	}//end testARepeatedRequestIsServedFromTheCache()

	/**
	 * A slot service over one service, one resource and one confirmed appointment.
	 *
	 * @param ICache|null     $cache The local cache, null for none.
	 * @param array<int,string>|null $reads Filled with the schema of every read.
	 *
	 * @return SlotService
	 */
	private function service(?ICache $cache, ?array &$reads): SlotService {
		$reads   = [];
		$rows    = [
			'Service' => [['serviceId' => 'svc-1', 'duration' => 45]],
			'Resource' => [['resourceId' => 'room-1', 'openingTime' => '09:00', 'closingTime' => '18:00']],
			'Appointment' => [['startTime' => '2026-05-22T10:00:00Z', 'endTime' => '2026-05-22T10:45:00Z', 'status' => 'confirmed']],
		];
		$objects = new class($rows, $reads) {
			/**
			 * The schema being read.
			 *
			 * @var string
			 */
			private string $schema = '';

			/**
			 * Constructor.
			 *
			 * @param array<string,array<int,mixed>> $rows  Rows by schema.
			 * @param array<int,string>              $reads Filled with the schema of every read.
			 */
			public function __construct(private readonly array $rows, private array &$reads) {
			}

			public function setRegister(string $register): static {
				return $this;
			}

			public function setSchema(string $schema): static {
				$this->schema = $schema;
				return $this;
			}

			public function findAll(array $config = [], bool $_rbac = true, bool $_multitenancy = true): array {
				$this->reads[] = $this->schema;
				return $this->rows[$this->schema] ?? [];
			}
		};

		$settings = $this->createStub(RegisterLocation::class);
		$settings->method('isOpenRegisterAvailable')->willReturn(true);
		$settings->method('getRegisterSlug')->willReturn('books');

		$container = $this->createStub(ContainerInterface::class);
		$container->method('get')->willReturn($objects);

		$factory = $this->createStub(ICacheFactory::class);
		$factory->method('isLocalCacheAvailable')->willReturn($cache !== null);
		if ($cache !== null) {
			$factory->method('createLocal')->willReturn($cache);
		}

		$time = $this->createStub(ITimeFactory::class);
		$time->method('getTime')->willReturn((int) strtotime('2026-05-21T10:00:00Z'));

		return new SlotService(
			container: $container,
			registerLocation: $settings,
			cacheFactory: $factory,
			time: $time,
			logger: $this->createStub(LoggerInterface::class),
		);

	}//end service()

}//end class
