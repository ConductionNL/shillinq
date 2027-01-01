<?php

/**
 * The self-service widget's slot scenarios: a booked window is left out of
 * the slots offered, and the answer is cached for five minutes with an ETag.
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
 * @spec openspec/specs/bookings-self-service-widget/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\Shillinq\Service\Booking\AvailabilityWindows;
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

#[CoversClass(SlotService::class)]
#[UsesClass(AvailabilityWindows::class)]
final class SlotServiceWidgetScenariosTest extends TestCase {

	/**
	 * The slot service over a haircut service and one chair, with the given bookings and cache.
	 *
	 * @param array<int,array<string,mixed>> $appointments The appointments on the chair.
	 * @param ICache|null                    $cache        The slot cache, null for none.
	 *
	 * @return SlotService The service.
	 */
	private function service(array $appointments, ?ICache $cache = null): SlotService {
		$rows = [
			'Service' => [['serviceId' => 'haircut', 'duration' => 45]],
			'Resource' => [['resourceId' => 'chair-1', 'openingTime' => '09:00', 'closingTime' => '18:00']],
			'Appointment' => $appointments,
		];
		$objects = new class($rows) {
			/**
			 * The schema being read.
			 *
			 * @var string
			 */
			private string $schema = '';

			/**
			 * Constructor.
			 *
			 * @param array<string,array<int,array<string,mixed>>> $rows Rows by schema.
			 */
			public function __construct(private readonly array $rows) {
			}

			/**
			 * Select the register.
			 *
			 * @param string $register The register.
			 *
			 * @return static
			 */
			public function setRegister(string $register): static {
				return $this;
			}

			/**
			 * Select the schema.
			 *
			 * @param string $schema The schema.
			 *
			 * @return static
			 */
			public function setSchema(string $schema): static {
				$this->schema = $schema;
				return $this;
			}

			/**
			 * The rows of the schema matching every filter.
			 *
			 * @param array<string,mixed> $config The config with filters.
			 * @param bool                $_rbac  Ignored.
			 *
			 * @return array<int,array<string,mixed>>
			 */
			public function findAll(array $config = [], bool $_rbac = true, bool $_multitenancy = true): array {
				return array_values(array_filter(
					$this->rows[$this->schema] ?? [],
					static function (array $row) use ($config): bool {
						foreach (($config['filters'] ?? []) as $field => $value) {
							if (($row[$field] ?? null) !== $value) {
								return false;
							}
						}

						return true;
					}
				));
			}
		};

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($objects);
		$location = $this->createMock(RegisterLocation::class);
		$location->method('isOpenRegisterAvailable')->willReturn(true);
		$location->method('getRegisterSlug')->willReturn('shillinq');
		$factory = $this->createMock(ICacheFactory::class);
		$factory->method('isLocalCacheAvailable')->willReturn($cache !== null);
		if ($cache !== null) {
			$factory->method('createLocal')->willReturn($cache);
		}
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getTime')->willReturn(strtotime('2026-05-21T00:00:00Z'));

		return new SlotService($container, $location, $factory, $time, $this->createMock(LoggerInterface::class));
	}//end service()

	/**
	 * A confirmed 10:00 to 10:45 booking removes every slot that would overlap it.
	 *
	 * @return void
	 */
	public function testABookedWindowIsLeftOutOfTheSlotsOffered(): void {
		$booked = [['resourceId' => 'chair-1', 'status' => 'confirmed', 'startTime' => '2026-05-22T10:00:00Z', 'endTime' => '2026-05-22T10:45:00Z']];

		$slots = $this->service($booked)->getAvailableSlots('haircut', 'chair-1', '2026-05-22')['slots'];
		$starts = array_map(static fn (array $slot): string => substr($slot['startTime'], 11, 5), $slots);

		self::assertSame(['09:00', '09:15', '10:45', '11:00'], array_slice($starts, 0, 4), 'Offered: 09:00 and 09:15 end by 10:00, the next free start is 10:45');
		foreach ($slots as $slot) {
			self::assertFalse(
				$slot['startTime'] < '2026-05-22T10:45:00Z' && $slot['endTime'] > '2026-05-22T10:00:00Z',
				'No slot offered overlaps the booked 10:00 to 10:45 window'
			);
		}

	}//end testABookedWindowIsLeftOutOfTheSlotsOffered()

	/**
	 * An in-memory cache that records the lifetime each entry was stored with.
	 *
	 * @return ICache The cache; its `ttls` property maps key to seconds.
	 */
	private function recordingCache(): ICache {
		return new class implements ICache {
			/**
			 * Stored values by key.
			 *
			 * @var array<string,mixed>
			 */
			public array $values = [];

			/**
			 * Lifetime in seconds by key.
			 *
			 * @var array<string,int>
			 */
			public array $ttls = [];

			/**
			 * Read an entry.
			 *
			 * @param string $key The key.
			 *
			 * @return mixed The value or null.
			 */
			public function get($key) {
				return ($this->values[$key] ?? null);
			}//end get()

			/**
			 * Store an entry.
			 *
			 * @param string $key   The key.
			 * @param mixed  $value The value.
			 * @param int    $ttl   Lifetime in seconds.
			 *
			 * @return bool
			 */
			public function set($key, $value, $ttl = 0) {
				$this->values[$key] = $value;
				$this->ttls[$key] = (int)$ttl;
				return true;
			}//end set()

			/**
			 * Whether an entry exists.
			 *
			 * @param string $key The key.
			 *
			 * @return bool
			 */
			public function hasKey($key) {
				return isset($this->values[$key]);
			}//end hasKey()

			/**
			 * Remove an entry.
			 *
			 * @param string $key The key.
			 *
			 * @return bool
			 */
			public function remove($key) {
				unset($this->values[$key], $this->ttls[$key]);
				return true;
			}//end remove()

			/**
			 * Remove every entry.
			 *
			 * @param string $prefix Key prefix.
			 *
			 * @return bool
			 */
			public function clear($prefix = '') {
				$this->values = [];
				$this->ttls = [];
				return true;
			}//end clear()

			/**
			 * Whether the cache is usable.
			 *
			 * @return bool
			 */
			public static function isAvailable(): bool {
				return true;
			}//end isAvailable()
		};
	}//end recordingCache()

	/**
	 * A second request for the same day is answered from the cache for five minutes, with the same ETag.
	 *
	 * @return void
	 */
	public function testASecondRequestIsServedFromTheCacheWithTheSameEtag(): void {
		$cache = $this->recordingCache();
		$first = $this->service([], $cache)->getAvailableSlots('haircut', 'chair-1', '2026-05-22');

		// A booking made since would change the slots; a cached answer must not see it.
		$booked = [['resourceId' => 'chair-1', 'status' => 'confirmed', 'startTime' => '2026-05-22T10:00:00Z', 'endTime' => '2026-05-22T10:45:00Z']];
		$second = $this->service($booked, $cache)->getAvailableSlots('haircut', 'chair-1', '2026-05-22');

		self::assertFalse($first['cached']);
		self::assertTrue($second['cached']);
		self::assertSame($first['etag'], $second['etag']);
		self::assertSame($first['slots'], $second['slots'], 'Served from the cache, not recomputed');
		self::assertSame([300], array_values($cache->ttls), 'The answer is kept for five minutes');

	}//end testASecondRequestIsServedFromTheCacheWithTheSameEtag()
}//end class
