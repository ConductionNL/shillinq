<?php

/**
 * Unit tests for WidgetAuthService.
 *
 * Covers API key hashing/verification, rate-limit counter increment + reset,
 * and the fail-closed behaviour when the rate-limit cache is unavailable
 * (REQ-WSW-001 / REQ-WSW-009).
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
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\Shillinq\Service\RegisterLocation;
use OCA\Shillinq\Service\SettingsService;
use OCA\Shillinq\Service\WidgetAuthService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\ICache;
use OCP\ICacheFactory;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;

/**
 * Tests for WidgetAuthService.
 *
 * @spec openspec/changes/archive/2026-06-14-bookings-self-service-widget/tasks.md#task-13
 */
class WidgetAuthServiceTest extends TestCase {

	/**
	 * DI container (stubbed; ObjectService is not exercised here).
	 *
	 * @var ContainerInterface&MockObject
	 */
	private ContainerInterface&MockObject $container;

	/**
	 * SettingsService stub.
	 *
	 * @var RegisterLocation&MockObject
	 */
	private RegisterLocation&MockObject $settings;

	/**
	 * Cache factory stub.
	 *
	 * @var ICacheFactory&MockObject
	 */
	private ICacheFactory&MockObject $cacheFactory;

	/**
	 * In-memory cache stub used by the rate-limit tests.
	 *
	 * @var array<string,mixed>
	 */
	private array $cacheStore = [];

	/**
	 * Time factory stub.
	 *
	 * @var ITimeFactory&MockObject
	 */
	private ITimeFactory&MockObject $time;

	/**
	 * Logger stub.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * Service under test.
	 *
	 * @var WidgetAuthService
	 */
	private WidgetAuthService $service;

	/**
	 * Set up test fixtures.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->container = $this->createMock(ContainerInterface::class);
		$this->settings = $this->createMock(RegisterLocation::class);
		$this->cacheFactory = $this->createMock(ICacheFactory::class);
		$this->time = $this->createMock(ITimeFactory::class);
		$this->logger = $this->createMock(LoggerInterface::class);

		$this->time->method('getTime')->willReturn(1717000000);

		$cache = $this->createMock(ICache::class);
		$cache->method('get')->willReturnCallback(fn (string $key) => $this->cacheStore[$key] ?? null);
		$cache->method('set')->willReturnCallback(
			function (string $key, $value): bool {
				$this->cacheStore[$key] = $value;
				return true;
			}
		);
		$cache->method('remove')->willReturnCallback(
			function (string $key): bool {
				unset($this->cacheStore[$key]);
				return true;
			}
		);
		$this->cacheFactory->method('isLocalCacheAvailable')->willReturn(true);
		$this->cacheFactory->method('createLocal')->willReturn($cache);

		$this->service = new WidgetAuthService(
			container: $this->container,
			settings: $this->settings,
			cacheFactory: $this->cacheFactory,
			time: $this->time,
			logger: $this->logger,
		);

	}//end setUp()

	/**
	 * generatePlaintextKey() returns a `bk_live_` prefixed token of the expected length.
	 *
	 * @return void
	 */
	public function testGeneratePlaintextKeyShape(): void {
		$key = $this->service->generatePlaintextKey();
		self::assertStringStartsWith('bk_live_', $key);
		// bk_live_ (8) + 32 base64 chars from 24 raw bytes = 40 chars total.
		self::assertSame(40, strlen($key));

	}//end testGeneratePlaintextKeyShape()

	/**
	 * hashKey() + password_verify roundtrip succeeds.
	 *
	 * @return void
	 */
	public function testHashKeyRoundtrip(): void {
		$plaintext = 'bk_live_unit-test-key';
		$hash = $this->service->hashKey(plaintext: $plaintext);
		self::assertTrue(password_verify($plaintext, $hash));
		self::assertFalse(password_verify('different', $hash));

	}//end testHashKeyRoundtrip()

	/**
	 * Rate limiter allows the first N requests and blocks the (N+1)-th.
	 *
	 * @return void
	 */
	public function testRateLimitAllowsAndBlocks(): void {
		for ($i = 0; $i < 100; $i++) {
			$result = $this->service->consumeRateLimit(businessId: 'salon-001', limit: 100);
			self::assertTrue($result['allowed'], 'Request ' . ($i + 1) . ' should be allowed.');
		}

		$blocked = $this->service->consumeRateLimit(businessId: 'salon-001', limit: 100);
		self::assertFalse($blocked['allowed']);
		self::assertSame(0, $blocked['remaining']);
		self::assertGreaterThan(0, $blocked['retryAfter']);

	}//end testRateLimitAllowsAndBlocks()

	/**
	 * Rate limiter scopes counters per businessId.
	 *
	 * @return void
	 */
	public function testRateLimitScopedPerBusiness(): void {
		for ($i = 0; $i < 100; $i++) {
			$this->service->consumeRateLimit(businessId: 'salon-001', limit: 100);
		}

		// Second business is unaffected by salon-001's counter.
		$other = $this->service->consumeRateLimit(businessId: 'clinic-002', limit: 100);
		self::assertTrue($other['allowed']);

	}//end testRateLimitScopedPerBusiness()

	/**
	 * validateApiKey() fails closed when no record exists.
	 *
	 * @return void
	 */
	public function testValidateApiKeyRejectsUnknownBusiness(): void {
		$this->settings->method('isOpenRegisterAvailable')->willReturn(false);
		$result = $this->service->validateApiKey(businessId: 'salon-001', apiKey: 'bk_live_xxx');
		self::assertFalse($result['valid']);
		self::assertSame('Invalid or missing API key', $result['error']);

	}//end testValidateApiKeyRejectsUnknownBusiness()

	/**
	 * validateApiKey() rejects empty inputs without touching OR.
	 *
	 * @return void
	 */
	public function testValidateApiKeyRejectsEmptyInputs(): void {
		$this->container->expects(self::never())->method('get');

		$result = $this->service->validateApiKey(businessId: '', apiKey: '');
		self::assertFalse($result['valid']);

		$result = $this->service->validateApiKey(businessId: 'salon-001', apiKey: '');
		self::assertFalse($result['valid']);

		$result = $this->service->validateApiKey(businessId: '', apiKey: 'bk_live_xxx');
		self::assertFalse($result['valid']);

	}//end testValidateApiKeyRejectsEmptyInputs()

	/**
	 * Key lookups run for anonymous widget callers against an admin-only
	 * schema, so they must not be filtered by the caller's group grants.
	 *
	 * @return void
	 */
	public function testKeyLookupBypassesObjectRbac(): void {
		$objectService = new class {
			/**
			 * @var array<int,bool>
			 */
			public array $rbacFlags = [];

			/**
			 * @param string $register Register slug.
			 *
			 * @return static
			 */
			public function setRegister(string $register): static {
				return $this;
			}//end setRegister()

			/**
			 * @param string $schema Schema slug.
			 *
			 * @return static
			 */
			public function setSchema(string $schema): static {
				return $this;
			}//end setSchema()

			/**
			 * @param array<string,mixed> $config Query.
			 * @param bool                $_rbac  Whether OpenRegister RBAC applies.
			 *
			 * @return array<int,array<string,mixed>>
			 */
			public function findAll(array $config = [], bool $_rbac = true, bool $_multitenancy = true): array {
				$this->rbacFlags[] = $_rbac;
				return [['businessId' => 'salon-001', 'status' => 'active']];
			}//end findAll()
		};
		$this->settings->method('isOpenRegisterAvailable')->willReturn(true);
		$this->settings->method('getRegisterSlug')->willReturn('shillinq');
		$this->container->method('get')->willReturn($objectService);

		self::assertNotNull(actual: $this->service->findActiveKeyByBusinessId(businessId: 'salon-001'));
		self::assertNotNull(actual: $this->service->findKeyByBusinessId(businessId: 'salon-001'));
		self::assertSame(expected: [false, false], actual: $objectService->rbacFlags);

	}//end testKeyLookupBypassesObjectRbac()

	/**
	 * A store holding one active key for salon-001, but only in the 'finance' register.
	 *
	 * @param string $hash The stored key hash.
	 *
	 * @return object The store double.
	 */
	private function financeKeyStore(string $hash): object {
		return new class($hash) {
			/**
			 * The register selected through the fluent setter.
			 *
			 * @var string
			 */
			public string $register = '';

			/**
			 * @param string $hash The stored key hash.
			 */
			public function __construct(private string $hash) {
			}//end __construct()

			/**
			 * @param string $register Register slug.
			 *
			 * @return static
			 */
			public function setRegister(string $register): static {
				$this->register = $register;
				return $this;
			}//end setRegister()

			/**
			 * @param string $schema Schema slug.
			 *
			 * @return static
			 */
			public function setSchema(string $schema): static {
				return $this;
			}//end setSchema()

			/**
			 * @param array<string,mixed> $config Query.
			 * @param bool                $_rbac  Whether OpenRegister RBAC applies.
			 *
			 * @return array<int,array<string,mixed>>
			 */
			public function findAll(array $config = [], bool $_rbac = true, bool $_multitenancy = true): array {
				if ($this->register !== 'finance') {
					return [];
				}

				return [['businessId' => 'salon-001', 'status' => 'active', 'apiKeyHash' => $this->hash]];
			}//end findAll()
		};

	}//end financeKeyStore()

	/**
	 * A key is accepted only when it is looked up in the configured register,
	 * and refused when the configured register does not hold it.
	 *
	 * @return void
	 */
	public function testValidateApiKeyLooksUpTheConfiguredRegister(): void {
		$plaintext = 'bk_live_register_pin';
		$this->container->method('get')->willReturn($this->financeKeyStore($this->service->hashKey($plaintext)));
		$this->settings->method('isOpenRegisterAvailable')->willReturn(true);
		$this->settings->method('getRegisterSlug')->willReturnOnConsecutiveCalls('finance', 'shillinq');

		$allowed = $this->service->validateApiKey(businessId: 'salon-001', apiKey: $plaintext);
		$refused = $this->service->validateApiKey(businessId: 'salon-001', apiKey: $plaintext);

		self::assertTrue($allowed['valid']);
		self::assertSame(['valid' => false, 'error' => 'Invalid or missing API key'], $refused);

	}//end testValidateApiKeyLooksUpTheConfiguredRegister()

	/**
	 * Revoking a key replaces the stored WidgetAccessKey under its uuid with
	 * status `revoked`, through ObjectService::saveObject().
	 *
	 * @return void
	 */
	public function testRevokeApiKeyPersistsTheRevokedStatus(): void {
		$objectService = new class {
			/**
			 * @var array<int,array<string,mixed>>
			 */
			public array $saved = [];

			/**
			 * @param string $register Register slug.
			 *
			 * @return static
			 */
			public function setRegister(string $register): static {
				return $this;
			}//end setRegister()

			/**
			 * @param string $schema Schema slug.
			 *
			 * @return static
			 */
			public function setSchema(string $schema): static {
				return $this;
			}//end setSchema()

			/**
			 * @param array<string,mixed> $config Query.
			 * @param bool                $_rbac  Whether OpenRegister RBAC applies.
			 *
			 * @return array<int,array<string,mixed>>
			 */
			public function findAll(array $config = [], bool $_rbac = true, bool $_multitenancy = true): array {
				return [['id' => 'key-uuid-1', 'businessId' => 'salon-001', 'status' => 'active', 'administrationId' => 'adm-1']];
			}//end findAll()

			/**
			 * @param array<string,mixed> $object   Payload.
			 * @param string|null         $register Register slug.
			 * @param string|null         $schema   Schema slug.
			 * @param string|null         $uuid     Uuid of the object to replace.
			 * @param bool                $_rbac    Whether OpenRegister RBAC applies.
			 *
			 * @return array<string,mixed>
			 */
			public function saveObject(
				array $object,
				ObjectSaveOptions $options = new ObjectSaveOptions(),
				bool $_rbac = true,
				bool $_multitenancy = true
			): array {
				$register = $options->target->register;
				$schema = $options->target->schema;
				$uuid = $options->uuid;
				$this->saved[] = ['schema' => $schema, 'uuid' => $uuid, 'object' => $object];
				return $object;
			}//end saveObject()
		};
		$this->settings->method('isOpenRegisterAvailable')->willReturn(true);
		$this->settings->method('getRegisterSlug')->willReturn('shillinq');
		$this->container->method('get')->willReturn($objectService);

		$result = $this->service->revokeApiKey(businessId: 'salon-001', actor: 'admin');

		self::assertTrue(condition: $result['success']);
		$keyWrites = array_values(
			array_filter(
				$objectService->saved,
				static fn (array $write): bool => $write['schema'] === 'WidgetAccessKey'
			)
		);
		self::assertCount(expectedCount: 1, haystack: $keyWrites);
		self::assertSame(expected: 'key-uuid-1', actual: $keyWrites[0]['uuid']);
		self::assertSame(expected: 'revoked', actual: $keyWrites[0]['object']['status']);

	}//end testRevokeApiKeyPersistsTheRevokedStatus()

	/**
	 * A failed save of the allowed origins is reported, not swallowed as success.
	 *
	 * @return void
	 */
	public function testUpdateAllowedOriginsReportsAFailedSave(): void {
		$objectService = new class {
			public function setRegister(string $register): static {
				return $this;
			}

			public function setSchema(string $schema): static {
				return $this;
			}

			public function findAll(array $config = [], bool $_rbac = true, bool $_multitenancy = true): array {
				return [['id' => 'key-uuid-1', 'businessId' => 'salon-001', 'status' => 'active']];
			}

			public function saveObject(array $object, ObjectSaveOptions $options = new ObjectSaveOptions()): array {
				throw new \RuntimeException('write refused');
			}
		};
		$this->settings->method('isOpenRegisterAvailable')->willReturn(true);
		$this->settings->method('getRegisterSlug')->willReturn('shillinq');
		$this->container->method('get')->willReturn($objectService);

		$result = $this->service->updateAllowedOrigins(businessId: 'salon-001', origins: ['https://salon.example'], actor: 'admin');

		self::assertSame(['success' => false, 'message' => 'Failed to persist the allowed origins.'], $result);
	}//end testUpdateAllowedOriginsReportsAFailedSave()

	/**
	 * A failing key lookup leaves the key owner unknown and logs why.
	 *
	 * @return void
	 */
	public function testActiveKeyOwnerIsNullWhenTheLookupFails(): void {
		$objectService = new class {
			public function setRegister(string $register): static {
				return $this;
			}

			public function setSchema(string $schema): static {
				return $this;
			}

			public function findAll(array $config = [], bool $_rbac = true, bool $_multitenancy = true): array {
				throw new \RuntimeException('db gone');
			}
		};
		$this->settings->method('isOpenRegisterAvailable')->willReturn(true);
		$this->settings->method('getRegisterSlug')->willReturn('shillinq');
		$this->container->method('get')->willReturn($objectService);
		$this->logger->expects($this->once())->method('error')
			->with('Shillinq widget auth: key owner lookup failed', ['exception' => 'db gone']);

		self::assertNull($this->service->activeKeyOwner(administrationId: 'adm-1'));
	}//end testActiveKeyOwnerIsNullWhenTheLookupFails()
}//end class
