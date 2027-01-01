<?php

declare(strict_types=1);

/**
 * The slots endpoint answers a repeat request from its five-minute cache.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.shillinq.nl
 *
 * @spec openspec/specs/bookings-self-service-widget/spec.md
 */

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
use Psr\Log\NullLogger;

#[CoversClass(SlotService::class)]
#[UsesClass(\OCA\Shillinq\Service\Booking\AvailabilityWindows::class)]
final class SlotServiceFiveMinuteCacheTest extends TestCase {

	/**
	 * The second request for the same slots is served from the cache with the same ETag.
	 *
	 * @return void
	 */
	public function testARepeatRequestIsServedFromTheCacheWithoutRecomputing(): void {
		$stored  = [];
		$ttls    = [];
		$reads   = new \ArrayObject();
		$service = $this->service(stored: $stored, ttls: $ttls, reads: $reads);

		$first = $service->getAvailableSlots('svc-1', 'room-1', '2026-05-22');
		$readsAfterFirst = count($reads);
		$second = $service->getAvailableSlots('svc-1', 'room-1', '2026-05-22');

		$this->assertFalse($first['cached']);
		$this->assertNotEmpty($first['slots']);
		$this->assertTrue($second['cached']);
		$this->assertSame($first['slots'], $second['slots']);
		$this->assertSame($first['etag'], $second['etag']);
		$this->assertGreaterThan(0, $readsAfterFirst);
		$this->assertCount($readsAfterFirst, $reads, 'the repeat request reads nothing from OpenRegister');
		$this->assertSame([300], array_values($ttls), 'the answer is kept for five minutes');

	}//end testARepeatRequestIsServedFromTheCacheWithoutRecomputing()

	/**
	 * The service wired to an in-memory cache and a register with one bookable room.
	 *
	 * @param array<string, mixed>  $stored The cache contents, filled by the service.
	 * @param array<string, int>    $ttls   The lifetime given to each cache key.
	 * @param \ArrayObject<int,string> $reads Every register read.
	 *
	 * @return SlotService
	 */
	private function service(array &$stored, array &$ttls, \ArrayObject $reads): SlotService {
		$cache = $this->createStub(ICache::class);
		$cache->method('get')->willReturnCallback(static function (string $key) use (&$stored): mixed {
			return ($stored[$key] ?? null);
		});
		$cache->method('set')->willReturnCallback(
			static function (string $key, mixed $value, int $ttl) use (&$stored, &$ttls): bool {
				$stored[$key] = $value;
				$ttls[$key]   = $ttl;
				return true;
			}
		);

		$factory = $this->createStub(ICacheFactory::class);
		$factory->method('isLocalCacheAvailable')->willReturn(true);
		$factory->method('createLocal')->willReturn($cache);

		$settings = $this->createStub(RegisterLocation::class);
		$settings->method('isOpenRegisterAvailable')->willReturn(true);
		$settings->method('getRegisterSlug')->willReturn('books');

		$rows = [
			'Service' => [['serviceId' => 'svc-1', 'duration' => 30]],
			'Resource' => [['resourceId' => 'room-1', 'openingTime' => '10:00', 'closingTime' => '12:00']],
			'Appointment' => [],
		];

		$objects = new class ($rows, $reads) {
			private string $schema = '';

			/**
			 * @param array<string, array<int, mixed>> $rows  Rows per schema.
			 * @param \ArrayObject<int, string>        $reads Read log.
			 */
			public function __construct(private array $rows, private \ArrayObject $reads) {
			}

			public function setRegister(string $register): static {
				return $this;
			}

			public function setSchema(string $schema): static {
				$this->schema = $schema;
				return $this;
			}

			public function findAll(array $config = [], bool $_rbac = true, bool $_multitenancy = true): array {
				$this->reads->append($this->schema);
				return ($this->rows[$this->schema] ?? []);
			}
		};

		$container = $this->createStub(ContainerInterface::class);
		$container->method('get')->willReturn($objects);

		$time = $this->createStub(ITimeFactory::class);
		$time->method('getTime')->willReturn((int) strtotime('2026-05-22T10:00:00Z'));

		return new SlotService(
			container: $container,
			registerLocation: $settings,
			cacheFactory: $factory,
			time: $time,
			logger: new NullLogger()
		);

	}//end service()
}//end class
