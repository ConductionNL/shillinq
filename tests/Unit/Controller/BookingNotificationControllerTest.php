<?php

/**
 * Unit tests for BookingNotificationController.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-06-14-bookings-notification-triggers/tasks.md#task-16
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Controller;

use OCA\Shillinq\Controller\BookingNotificationController;
use OCA\Shillinq\Service\BookingAccessGuard;
use OCA\Shillinq\Service\AdministrationContextService;
use OCA\Shillinq\Service\BookingNotificationService;
use OCA\Shillinq\Service\RegisterLocation;
use OCA\Shillinq\Service\SettingsService;
use OCA\Shillinq\Tests\Unit\Service\Support\DuckObjectServiceAdapter;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;

/**
 * Tests for BookingNotificationController.
 *
 * @spec openspec/changes/archive/2026-06-14-bookings-notification-triggers/tasks.md#task-16
 */
class BookingNotificationControllerTest extends TestCase {

	/**
	 * Mock IRequest.
	 *
	 * @var IRequest&MockObject
	 */
	private IRequest&MockObject $request;

	/**
	 * Mock BookingNotificationService.
	 *
	 * @var BookingNotificationService&MockObject
	 */
	private BookingNotificationService&MockObject $notificationService;

	/**
	 * Mock SettingsService.
	 *
	 * @var SettingsService&MockObject
	 */
	private SettingsService&MockObject $settingsService;

	/**
	 * Mock ContainerInterface.
	 *
	 * @var ContainerInterface&MockObject
	 */
	private ContainerInterface&MockObject $container;

	/**
	 * Mock IGroupManager.
	 *
	 * @var IGroupManager&MockObject
	 */
	private IGroupManager&MockObject $groupManager;

	/**
	 * Mock IUserSession.
	 *
	 * @var IUserSession&MockObject
	 */
	private IUserSession&MockObject $userSession;

	/**
	 * Mock LoggerInterface.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * Mock AdministrationContextService — the per-object authorisation seam.
	 *
	 * @var AdministrationContextService&MockObject
	 */
	private AdministrationContextService&MockObject $administrationContext;

	/**
	 * The controller under test.
	 *
	 * @var BookingNotificationController
	 */
	private BookingNotificationController $controller;

	/**
	 * Set up test fixtures.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->request = $this->createMock(originalClassName: IRequest::class);
		$this->notificationService = $this->createMock(originalClassName: BookingNotificationService::class);
		$this->settingsService = $this->createMock(originalClassName: SettingsService::class);
		$this->container = $this->createMock(originalClassName: ContainerInterface::class);
		$this->groupManager = $this->createMock(originalClassName: IGroupManager::class);
		$this->userSession = $this->createMock(originalClassName: IUserSession::class);
		$this->logger = $this->createMock(originalClassName: LoggerInterface::class);
		$this->administrationContext = $this->createMock(
			originalClassName: AdministrationContextService::class
		);

		$this->settingsService->method('getRegisterSlug')->willReturn('shillinq');

		$this->controller = $this->buildController(store: $this->buildEmptyObjectServiceStub());
	}//end setUp()

	/**
	 * Build the controller over a seeded in-memory store.
	 *
	 * ADR-084 injects the ObjectService through the constructor, so a test's
	 * store has to be present when the controller is built — parking it on the
	 * container after the fact leaves the controller reading an empty world.
	 *
	 * @param object $store The duck-typed in-memory ObjectService double.
	 *
	 * @return BookingNotificationController
	 */
	private function buildController(object $store): BookingNotificationController {
		return new BookingNotificationController(
			request: $this->request,
			settingsService: $this->createConfiguredMock(RegisterLocation::class, ['getRegisterSlug' => 'shillinq']),
			accessGuard: new BookingAccessGuard(
				settingsService: $this->createConfiguredMock(RegisterLocation::class, ['getRegisterSlug' => 'shillinq']),
				groupManager: $this->groupManager,
				userSession: $this->userSession,
				logger: $this->logger,
				administrationContext: $this->administrationContext,
				objectService: new DuckObjectServiceAdapter($store),
			),
			logger: $this->logger,
			objectService: new DuckObjectServiceAdapter($store),
		);
	}//end buildController()

	/**
	 * Build an empty in-memory ObjectService double.
	 *
	 * @return object
	 */
	private function buildEmptyObjectServiceStub(): object {
		return new class {
			/**
			 * Fluent register setter — returns self.
			 *
			 * @param string $register Register slug.
			 *
			 * @return static
			 */
			public function setRegister(string $register): static {
				return $this;
			}//end setRegister()

			/**
			 * Fluent schema setter — returns self.
			 *
			 * @param string $schema Schema name.
			 *
			 * @return static
			 */
			public function setSchema(string $schema): static {
				return $this;
			}//end setSchema()

			/**
			 * Answer an empty result set.
			 *
			 * @param array<string,mixed> $params Query parameters (unused).
			 *
			 * @return array<mixed>
			 */
			public function findAll(array $params = []): array {
				return [];
			}//end findAll()
		};
	}//end buildEmptyObjectServiceStub()

	/**
	 * GetBookingTriggers answers 403 when the user is unauthenticated.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookings-notification-triggers/tasks.md#task-11
	 */
	public function testGetBookingTriggersForbiddenWhenNotAuthenticated(): void {
		$this->userSession->method('getUser')->willReturn(null);

		$response = $this->controller->getBookingTriggers(id: 'booking-123');

		// A plain Controller is not covered by the OCS middleware, so the
		// controller answers the 403 itself instead of letting it escape as 500.
		self::assertSame(expected: 403, actual: $response->getStatus());
	}//end testGetBookingTriggersForbiddenWhenNotAuthenticated()

	/**
	 * GetBookingTriggers returns triggers when admin user requests.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookings-notification-triggers/tasks.md#task-11
	 */
	public function testGetBookingTriggersReturnsTriggersForAdmin(): void {
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('admin');
		$this->userSession->method('getUser')->willReturn($user);
		$this->groupManager->method('isAdmin')->willReturn(true);

		// phpcs:disable
		$objectService = new class {
			public function setRegister(string $register): static {
				return $this;
			}
			public function setSchema(string $schema): static {
				return $this;
			}
			public function findAll(array $config = []): array {
				return [['id' => 'trig-1', 'eventType' => 'created', 'active' => true]];
			}
		};
		// phpcs:enable
		// phpcs:disable CustomSn.Functions.NamedParameters
		$this->controller = $this->buildController(store: $objectService);
		// phpcs:enable CustomSn.Functions.NamedParameters

		$response = $this->controller->getBookingTriggers(id: 'booking-123');

		static::assertInstanceOf(expected: JSONResponse::class, actual: $response);
		$data = $response->getData();
		static::assertArrayHasKey(key: 'triggers', array: $data);
		static::assertCount(expectedCount: 1, haystack: $data['triggers']);
	}//end testGetBookingTriggersReturnsTriggersForAdmin()

	/**
	 * A NON-ADMIN who is a member of the booking's administration is allowed
	 * through — the #[NoAdminRequired] contract is real.
	 *
	 * This is the case that could never happen before: the guard called
	 * ObjectService::findObject(), which does not exist, so the Error was
	 * turned into a blanket 403 for every non-admin. It then compared
	 * `organizerUserId`, which is not a property of the Booking schema, so
	 * fixing only the method name would still have denied everyone.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookings-notification-triggers/tasks.md#task-11
	 */
	public function testGetBookingTriggersAllowsNonAdminMemberOfTheAdministration(): void {
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('alice');
		$this->userSession->method('getUser')->willReturn($user);
		$this->groupManager->method('isAdmin')->willReturn(false);

		// phpcs:disable
		$objectService = new class {
			public function find(string|int $id, ?ObjectFindOptions $options = null, bool $_rbac = true, bool $_multitenancy = true): object {
				$_extend = $options?->extend ?? [];
				$files = $options?->files ?? false;
				$register = $options?->register;
				$schema = $options?->schema;
				return new class {
					public function jsonSerialize(): array {
						return ['bookingId' => 'booking-123', 'administrationId' => 'adm-1'];
					}
				};
			}
			public function setRegister(string $register): static {
				return $this;
			}
			public function setSchema(string $schema): static {
				return $this;
			}
			public function findAll(array $config = []): array {
				return [['id' => 'trig-1', 'eventType' => 'created', 'active' => true]];
			}
		};
		// phpcs:enable
		// phpcs:disable CustomSn.Functions.NamedParameters
		$this->controller = $this->buildController(store: $objectService);
		$this->administrationContext->method('canAccess')->willReturn(true);
		// phpcs:enable CustomSn.Functions.NamedParameters

		$response = $this->controller->getBookingTriggers(id: 'booking-123');

		static::assertInstanceOf(expected: JSONResponse::class, actual: $response);
		static::assertArrayHasKey(key: 'triggers', array: $response->getData());
	}//end testGetBookingTriggersAllowsNonAdminMemberOfTheAdministration()

	/**
	 * The same non-admin is DENIED when they are not a member of the booking's
	 * administration. Without this the test above would pass over a guard that
	 * simply lets everyone through.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookings-notification-triggers/tasks.md#task-11
	 */
	public function testGetBookingTriggersDeniesNonAdminOutsideTheAdministration(): void {
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('mallory');
		$this->userSession->method('getUser')->willReturn($user);
		$this->groupManager->method('isAdmin')->willReturn(false);

		// phpcs:disable
		$objectService = new class {
			public function find(string|int $id, ?ObjectFindOptions $options = null, bool $_rbac = true, bool $_multitenancy = true): object {
				$_extend = $options?->extend ?? [];
				$files = $options?->files ?? false;
				$register = $options?->register;
				$schema = $options?->schema;
				return new class {
					public function jsonSerialize(): array {
						return ['bookingId' => 'booking-123', 'administrationId' => 'adm-other'];
					}
				};
			}
		};
		// phpcs:enable
		// phpcs:disable CustomSn.Functions.NamedParameters
		$this->controller = $this->buildController(store: $objectService);
		$this->administrationContext->method('canAccess')->willReturn(false);
		// phpcs:enable CustomSn.Functions.NamedParameters

		$response = $this->controller->getBookingTriggers(id: 'booking-123');

		// A plain Controller is not covered by the OCS middleware, so the
		// controller answers the 403 itself instead of letting it escape as 500.
		self::assertSame(expected: 403, actual: $response->getStatus());
	}//end testGetBookingTriggersDeniesNonAdminOutsideTheAdministration()

	/**
	 * A booking whose administrationId is absent or empty must DENY, not skip
	 * the check — the defect fixed in #474, where `?? ''` plus a `!== ''`
	 * guard meant canAccess() was never called at all.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookings-notification-triggers/tasks.md#task-11
	 */
	public function testGetBookingTriggersDeniesWhenAdministrationIdIsEmpty(): void {
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('alice');
		$this->userSession->method('getUser')->willReturn($user);
		$this->groupManager->method('isAdmin')->willReturn(false);

		// phpcs:disable
		$objectService = new class {
			public function find(string|int $id, ?ObjectFindOptions $options = null, bool $_rbac = true, bool $_multitenancy = true): object {
				$_extend = $options?->extend ?? [];
				$files = $options?->files ?? false;
				$register = $options?->register;
				$schema = $options?->schema;
				return new class {
					public function jsonSerialize(): array {
						return ['bookingId' => 'booking-123'];
					}
				};
			}
		};
		// phpcs:enable
		// phpcs:disable CustomSn.Functions.NamedParameters
		$this->controller = $this->buildController(store: $objectService);
		// An empty administrationId must still reach canAccess(), which
		// returns false for it — assert the guard consults the seam rather
		// than short-circuiting past it (the #474 defect).
		$this->administrationContext->expects(static::once())
			->method('canAccess')
			->with('')
			->willReturn(false);
		// phpcs:enable CustomSn.Functions.NamedParameters

		$response = $this->controller->getBookingTriggers(id: 'booking-123');

		// A plain Controller is not covered by the OCS middleware, so the
		// controller answers the 403 itself instead of letting it escape as 500.
		self::assertSame(expected: 403, actual: $response->getStatus());
	}//end testGetBookingTriggersDeniesWhenAdministrationIdIsEmpty()

	/**
	 * A non-admin asking for a booking that does not exist gets 403, not the
	 * 500 OpenRegister's find() miss (DoesNotExistException) used to cause.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bookings-notification-triggers/spec.md
	 */
	public function testAMadeUpBookingIdIsRefusedForANonAdmin(): void {
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('alice');
		$this->userSession->method('getUser')->willReturn($user);
		$this->groupManager->method('isAdmin')->willReturn(false);

		// phpcs:disable
		$objectService = new class {
			public function find(string|int $id, ?ObjectFindOptions $options = null, bool $_rbac = true, bool $_multitenancy = true): never {
				throw new \OCP\AppFramework\Db\DoesNotExistException(message: 'not found in any magic table');
			}
		};
		// phpcs:enable
		// phpcs:disable CustomSn.Functions.NamedParameters
		$this->controller = $this->buildController(store: $objectService);
		$this->administrationContext->expects(static::never())->method('canAccess');
		// phpcs:enable CustomSn.Functions.NamedParameters

		self::assertSame(expected: 403, actual: $this->controller->getBookingTriggers(id: 'booking-123')->getStatus());
		self::assertSame(expected: 403, actual: $this->controller->updateBookingTriggers(id: 'booking-123')->getStatus());
	}//end testAMadeUpBookingIdIsRefusedForANonAdmin()

	/**
	 * UpdateBookingTriggers returns 400 when triggers key is missing.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookings-notification-triggers/tasks.md#task-11
	 */
	public function testUpdateBookingTriggersMissingTriggersKey(): void {
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('admin');
		$this->userSession->method('getUser')->willReturn($user);
		$this->groupManager->method('isAdmin')->willReturn(true);

		$this->request->method('getParams')->willReturn([]);

		$response = $this->controller->updateBookingTriggers(id: 'booking-123');

		static::assertSame(expected: 400, actual: $response->getStatus());
	}//end testUpdateBookingTriggersMissingTriggersKey()

	/**
	 * Build a store holding one trigger of booking-123 that records saves.
	 *
	 * @return object
	 */
	private function buildTriggerStore(): object {
		// phpcs:disable
		return new class {
			public array $saved = [];
			public array $filters = [];
			public function setRegister(string $register): static {
				return $this;
			}
			public function setSchema(string $schema): static {
				return $this;
			}
			public function findAll(array $config = []): array {
				$this->filters[] = ($config['filters'] ?? []);
				return [['id' => 'trig-1', 'bookingId' => 'booking-123', 'eventType' => 'created', 'active' => true]];
			}
			public function saveObject(array $object, ObjectSaveOptions $options = new ObjectSaveOptions(), bool $_rbac = true, bool $_multitenancy = true): array {
				$register = $options->target->register ?? '';
				$schema = $options->target->schema ?? '';
				$this->saved[] = $object;
				return $object;
			}
		};
		// phpcs:enable
	}//end buildTriggerStore()

	/**
	 * Sign in a user (an admin, so the booking guard passes) and post a body.
	 *
	 * @param array<string,mixed> $body The request body.
	 *
	 * @return void
	 */
	private function postAsAdmin(array $body): void {
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('admin');
		$this->userSession->method('getUser')->willReturn($user);
		$this->groupManager->method('isAdmin')->willReturn(true);
		$this->request->method('getParams')->willReturn($body);
	}//end postAsAdmin()

	/**
	 * A body naming a trigger of another booking is refused before anything
	 * is saved: the trigger cannot be overwritten or moved to this booking.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookings-notification-triggers/tasks.md#task-11
	 */
	public function testUpdateBookingTriggersRefusesATriggerOfAnotherBooking(): void {
		$store = $this->buildTriggerStore();
		$this->controller = $this->buildController(store: $store);
		$this->postAsAdmin(body: ['triggers' => [['id' => 'trig-1', 'active' => false], ['id' => 'trig-of-booking-999', 'active' => false]]]);

		$response = $this->controller->updateBookingTriggers(id: 'booking-123');

		static::assertSame(expected: 403, actual: $response->getStatus());
		static::assertSame(expected: [], actual: $store->saved);
	}//end testUpdateBookingTriggersRefusesATriggerOfAnotherBooking()

	/**
	 * The same refusal holds when the id arrives as `@self.id`.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookings-notification-triggers/tasks.md#task-11
	 */
	public function testUpdateBookingTriggersRefusesAForeignIdInSelf(): void {
		$store = $this->buildTriggerStore();
		$this->controller = $this->buildController(store: $store);
		$this->postAsAdmin(body: ['triggers' => [['id' => '', '@self' => ['id' => 'trig-of-booking-999'], 'active' => false]]]);

		$response = $this->controller->updateBookingTriggers(id: 'booking-123');

		static::assertSame(expected: 403, actual: $response->getStatus());
		static::assertSame(expected: [], actual: $store->saved);
	}//end testUpdateBookingTriggersRefusesAForeignIdInSelf()

	/**
	 * The booking's own triggers are updated, and a trigger without an id is
	 * created on this booking.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookings-notification-triggers/tasks.md#task-11
	 */
	public function testUpdateBookingTriggersSavesTheBookingsOwnTriggers(): void {
		$store = $this->buildTriggerStore();
		$this->controller = $this->buildController(store: $store);
		$this->postAsAdmin(body: ['triggers' => [['id' => 'trig-1', 'active' => false], ['eventType' => 'reminder', 'active' => true]]]);

		$response = $this->controller->updateBookingTriggers(id: 'booking-123');

		static::assertSame(expected: 200, actual: $response->getStatus());
		static::assertCount(expectedCount: 2, haystack: $store->saved);
		static::assertSame(expected: 'booking-123', actual: $store->saved[0]['bookingId']);
		static::assertSame(expected: 'booking-123', actual: $store->saved[1]['bookingId']);
		static::assertSame(expected: ['bookingId' => 'booking-123'], actual: $store->filters[0]);
	}//end testUpdateBookingTriggersSavesTheBookingsOwnTriggers()

	/**
	 * GetNotificationMonitor returns counts for admin.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookings-notification-triggers/tasks.md#task-11
	 */
	public function testGetNotificationMonitorReturnsCountsForAdmin(): void {
		// phpcs:disable
		$objectService = new class {
			public function setRegister(string $register): static {
				return $this;
			}
			public function setSchema(string $schema): static {
				return $this;
			}
			public function findAll(array $config = []): array {
				return [];
			}
		};
		// phpcs:enable
		// phpcs:disable CustomSn.Functions.NamedParameters
		$this->controller = $this->buildController(store: $objectService);
		// phpcs:enable CustomSn.Functions.NamedParameters

		$response = $this->controller->getNotificationMonitor();

		static::assertInstanceOf(expected: JSONResponse::class, actual: $response);
		$data = $response->getData();
		static::assertArrayHasKey(key: 'counts', array: $data);
		static::assertArrayHasKey(key: 'today', array: $data['counts']);
	}//end testGetNotificationMonitorReturnsCountsForAdmin()

	/**
	 * DisableAllTriggers returns disabled count.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookings-notification-triggers/tasks.md#task-11
	 */
	public function testDisableAllTriggersReturnsDisabledCount(): void {
		// phpcs:disable
		$objectService = new class {
			/** @var array<int, array<string, mixed>> */
			public array $filters = [];
			/** @var array<int, array<string, mixed>> */
			public array $saved = [];
			public function setRegister(string $register): static {
				return $this;
			}
			public function setSchema(string $schema): static {
				return $this;
			}
			public function findAll(array $config = []): array {
				$this->filters[] = $config['filters'] ?? [];
				return [['id' => 'trig-1', 'status' => 'enabled'], ['id' => 'trig-2', 'status' => 'enabled']];
			}

			public function saveObject(array $object, ObjectSaveOptions $options = new ObjectSaveOptions(), bool $_rbac = true, bool $_multitenancy = true): array {
				$this->saved[] = $object;
				return $object;
			}
		};
		// phpcs:enable
		// phpcs:disable CustomSn.Functions.NamedParameters
		$this->controller = $this->buildController(store: $objectService);
		// phpcs:enable CustomSn.Functions.NamedParameters

		$this->logger->expects(static::once())->method('warning');

		$response = $this->controller->disableAllTriggers();

		static::assertInstanceOf(expected: JSONResponse::class, actual: $response);
		$data = $response->getData();
		static::assertSame(expected: 2, actual: $data['disabled']);
		// The schema has a lifecycle status, no `active` flag: pick the enabled triggers, store them disabled.
		static::assertSame(expected: [['status' => 'enabled']], actual: $objectService->filters);
		static::assertSame(expected: ['disabled', 'disabled'], actual: array_column(array: $objectService->saved, column_key: 'status'));
		static::assertArrayNotHasKey(key: 'active', array: $objectService->saved[0]);
	}//end testDisableAllTriggersReturnsDisabledCount()
}//end class
