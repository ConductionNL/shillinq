<?php

/**
 * Unit tests for ComplianceDeadlineCalendarService.
 *
 * Covers REQ-CDC-001 (idempotent fail-soft VEVENT publication),
 * REQ-CDC-002 (BTW/ICP/VPB filing deadlines from period data + removal
 * on submitted), REQ-CDC-003 (payment-run dates + removal on executed),
 * REQ-CDC-004 (AR due dates opt-in, default off, removal on paid),
 * REQ-CDC-005 (contract category delegated to ObligationTaskBridge),
 * REQ-CDC-006 (category toggles remove events) and REQ-CDC-007
 * (exactly-one reminder per deadline per user within lead time).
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
 * @spec openspec/specs/compliance-deadline-calendar/spec.md#req-cdc-001
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use DateTimeImmutable;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\Shillinq\Service\ComplianceDeadlineCalendarService;
use OCA\Shillinq\Service\ObligationTaskBridge;
use OCA\Shillinq\Tests\Unit\Service\Support\DuckObjectServiceAdapter;
use OCP\IAppConfig;
use OCP\IConfig;
use OCP\IUser;
use OCP\IUserManager;
use OCP\Notification\IManager as INotificationManager;
use OCP\Notification\INotification;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Tests for ComplianceDeadlineCalendarService (REQ-CDC-001..007).
 */
class ComplianceDeadlineCalendarServiceTest extends TestCase {

	/**
	 * The container id of the dav app's CalDAV backend.
	 */
	private const CALDAV_BACKEND = 'OCA\\DAV\\CalDAV\\CalDavBackend';

	/**
	 * Mock ContainerInterface.
	 *
	 * @var ContainerInterface&MockObject
	 */
	private ContainerInterface&MockObject $container;

	/**
	 * Mock IAppConfig.
	 *
	 * @var IAppConfig&MockObject
	 */
	private IAppConfig&MockObject $appConfig;

	/**
	 * Mock IConfig backed by an in-memory user-preference store.
	 *
	 * @var IConfig&MockObject
	 */
	private IConfig&MockObject $config;

	/**
	 * In-memory user-preference store: [userId][key] => value.
	 *
	 * @var array<string, array<string, string>>
	 */
	private array $userPrefs = [];

	/**
	 * Mock IUserManager (callForSeenUsers iterates $this->seenUsers).
	 *
	 * @var IUserManager&MockObject
	 */
	private IUserManager&MockObject $userManager;

	/**
	 * The seen user ids iterated by callForSeenUsers.
	 *
	 * @var array<int, string>
	 */
	private array $seenUsers = ['alice'];

	/**
	 * Mock notification manager; notify() calls are recorded.
	 *
	 * @var INotificationManager&MockObject
	 */
	private INotificationManager&MockObject $notificationMgr;

	/**
	 * Recorded [user, objectId] pairs for every notify() call.
	 *
	 * @var array<int, array{0: string, 1: string}>
	 */
	private array $notified = [];

	/**
	 * Per-notification captured meta keyed by spl_object_id.
	 *
	 * @var array<int, array<string, string>>
	 */
	private array $notificationMeta = [];

	/**
	 * Mock ObligationTaskBridge (contract category delegation seam).
	 *
	 * @var ObligationTaskBridge&MockObject
	 */
	private ObligationTaskBridge&MockObject $bridge;

	/**
	 * Mock LoggerInterface.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * The in-memory ObjectService stub of the current test.
	 *
	 * @var object|null
	 */
	private ?object $objectServiceStub = null;

	/**
	 * The in-memory calendar stub of the current test.
	 *
	 * @var object|null
	 */
	private ?object $calendarStub = null;

	/**
	 * Set up shared mocks with a stateful user-preference store.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		// phpcs:disable CustomSniffs.Functions.NamedParameters
		$this->container = $this->createMock(ContainerInterface::class);
		$this->appConfig = $this->createMock(IAppConfig::class);
		$this->config = $this->createMock(IConfig::class);
		$this->userManager = $this->createMock(IUserManager::class);
		$this->notificationMgr = $this->createMock(INotificationManager::class);
		$this->bridge = $this->createMock(ObligationTaskBridge::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		// phpcs:enable CustomSniffs.Functions.NamedParameters

		$this->userPrefs = [];
		$this->notified = [];
		$this->notificationMeta = [];
		$this->seenUsers = ['alice'];

		$this->appConfig->method('getValueString')->willReturn('shillinq');

		$this->config->method('getUserValue')->willReturnCallback(
			function (string $userId, string $appName, string $key, string $default = ''): string {
				return ($this->userPrefs[$userId][$key] ?? $default);
			}
		);
		$this->config->method('setUserValue')->willReturnCallback(
			function (string $userId, string $appName, string $key, string $value): void {
				$this->userPrefs[$userId][$key] = $value;
			}
		);

		$this->userManager->method('callForSeenUsers')->willReturnCallback(
			function (callable $callback): void {
				foreach ($this->seenUsers as $uid) {
					$user = $this->createMock(IUser::class);
					$user->method('getUID')->willReturn($uid);
					$callback($user);
				}
			}
		);

		$this->notificationMgr->method('createNotification')->willReturnCallback(
			function (): INotification {
				$notification = $this->createMock(INotification::class);
				$key = spl_object_id($notification);
				$notification->method('setApp')->willReturnSelf();
				$notification->method('setSubject')->willReturnSelf();
				$notification->method('setDateTime')->willReturnSelf();
				$notification->method('setObject')->willReturnCallback(
					function (string $type, string $id) use ($notification, $key): INotification {
						$this->notificationMeta[$key]['objectId'] = $id;
						return $notification;
					}
				);
				$notification->method('setUser')->willReturnCallback(
					function (string $user) use ($notification, $key): INotification {
						$this->notificationMeta[$key]['userId'] = $user;
						return $notification;
					}
				);
				return $notification;
			}
		);
		$this->notificationMgr->method('notify')->willReturnCallback(
			function (INotification $notification): void {
				$meta = ($this->notificationMeta[spl_object_id($notification)] ?? []);
				$this->notified[] = [
					(string)($meta['userId'] ?? ''),
					(string)($meta['objectId'] ?? ''),
				];
			}
		);

		$this->bridge->method('listOpenObligationDeadlines')->willReturn([]);

	}//end setUp()

	/**
	 * Build the service wired to in-memory ObjectService + calendar stubs.
	 *
	 * @param array<string, array<int, array<string, mixed>>> $recordsBySchema Seed OR records by schema.
	 * @param bool $withCalendar Whether a calendar backend resolves.
	 * @param array<int, string> $existingUids Pre-existing app VEVENT UIDs on the calendar.
	 * @param string $caldav How the CalDAV backend resolves: 'stub', 'absent', 'throws' or 'scalar'.
	 *
	 * @return ComplianceDeadlineCalendarService
	 */
	private function buildService(
		array $recordsBySchema = [],
		bool $withCalendar = true,
		array $existingUids = [],
		string $caldav = 'stub',
	): ComplianceDeadlineCalendarService {
		$this->objectServiceStub = $this->buildObjectServiceStub(recordsBySchema: $recordsBySchema);
		$this->calendarStub = $this->buildCalendarStub(existingUids: $existingUids);
		$calendarManager = $this->buildCalendarManagerStub(calendar: $this->calendarStub);

		$this->container->method('has')->willReturnCallback(
			static function (string $id) use ($withCalendar, $caldav): bool {
				if ($id === 'OCP\\Calendar\\IManager') {
					return $withCalendar;
				}

				if ($id === self::CALDAV_BACKEND && $caldav === 'absent') {
					return false;
				}

				return true;
			}
		);
		$this->container->method('get')->willReturnCallback(
			function (string $id) use ($calendarManager, $withCalendar, $caldav) {
				if ($id === self::CALDAV_BACKEND && $caldav === 'throws') {
					throw new \RuntimeException('dav app disabled');
				}

				if ($id === self::CALDAV_BACKEND && $caldav === 'scalar') {
					return 'not-a-backend';
				}

				if ($id === 'OCP\\Calendar\\IManager') {
					if ($withCalendar === false) {
						throw new \RuntimeException('no calendar backend');
					}

					return $calendarManager;
				}

				return $this->objectServiceStub;
			}
		);

		return new ComplianceDeadlineCalendarService(
			container: $this->container,
			appConfig: $this->appConfig,
			config: $this->config,
			userManager: $this->userManager,
			notificationMgr: $this->notificationMgr,
			obligationTaskBridge: $this->bridge,
			logger: $this->logger,
			objectService: new DuckObjectServiceAdapter($this->objectServiceStub),
		);

	}//end buildService()

	/**
	 * Build a read-only ObjectService stub that records requested schemas.
	 *
	 * @param array<string, array<int, array<string, mixed>>> $recordsBySchema Records by schema.
	 *
	 * @return object
	 */
	private function buildObjectServiceStub(array $recordsBySchema): object {
		return new class($recordsBySchema) {
			/**
			 * Map of schema name → record arrays.
			 *
			 * @var array<string, array<int, array<string, mixed>>>
			 */
			public array $recordsBySchema;

			/**
			 * Every schema requested via setSchema(), in order.
			 *
			 * @var array<int, string>
			 */
			public array $requestedSchemas = [];

			/**
			 * Currently active schema name.
			 *
			 * @var string
			 */
			private string $currentSchema = '';

			/**
			 * Constructor.
			 *
			 * @param array<string, array<int, array<string, mixed>>> $recordsBySchema Records by schema.
			 */
			public function __construct(array $recordsBySchema) {
				$this->recordsBySchema = $recordsBySchema;

			}//end __construct()

			/**
			 * Fluent register setter.
			 *
			 * @param string $register Register slug.
			 *
			 * @return static
			 */
			public function setRegister(string $register): static {
				return $this;
			}//end setRegister()

			/**
			 * Fluent schema setter (recorded).
			 *
			 * @param string $schema Schema name.
			 *
			 * @return static
			 */
			public function setSchema(string $schema): static {
				$this->currentSchema = $schema;
				$this->requestedSchemas[] = $schema;
				return $this;
			}//end setSchema()

			/**
			 * Return the stubbed records of the active schema.
			 *
			 * @param array<string, mixed> $params Query parameters (unused).
			 *
			 * @return array<int, array<string, mixed>>
			 */
			public function findAll(array $params = []): array {
				return array_values($this->recordsBySchema[$this->currentSchema] ?? []);
			}//end findAll()
		};

	}//end buildObjectServiceStub()

	/**
	 * Build a write-recording calendar stub (createFromString + search).
	 *
	 * @param array<int, string> $existingUids Pre-existing app VEVENT UIDs.
	 *
	 * @return object
	 */
	private function buildCalendarStub(array $existingUids): object {
		return new class($existingUids) {
			/**
			 * Every createFromString() call as [name, calendarData].
			 *
			 * @var array<int, array{0: string, 1: string}>
			 */
			public array $writes = [];

			/**
			 * Calendar-object names whose write is refused, as Nextcloud 34
			 * refuses a create for a UID the calendar already holds.
			 *
			 * @var array<int, string>
			 */
			public array $refusedNames = [];

			/**
			 * The pre-existing UIDs surfaced via search().
			 *
			 * @var array<int, string>
			 */
			private array $existingUids;

			/**
			 * Constructor.
			 *
			 * @param array<int, string> $existingUids Pre-existing UIDs.
			 */
			public function __construct(array $existingUids) {
				$this->existingUids = $existingUids;

			}//end __construct()

			/**
			 * The dedicated app-calendar URI.
			 *
			 * @return string
			 */
			public function getUri(): string {
				return 'shillinq-deadlines';
			}//end getUri()

			/**
			 * Record an upsert write.
			 *
			 * @param string $name Calendar-object name.
			 * @param string $calendarData The VCALENDAR payload.
			 *
			 * @return void
			 */
			public function createFromString(string $name, string $calendarData): void {
				if (in_array($name, $this->refusedNames, true) === true) {
					throw new \RuntimeException('Calendar object with uid already exists in this calendar collection.');
				}

				$this->writes[] = [$name, $calendarData];

			}//end createFromString()

			/**
			 * Surface the pre-existing UIDs in ICalendar::search() shape.
			 *
			 * @param string $pattern Search pattern (unused).
			 * @param array<int, string> $searchProperties Searched properties (unused).
			 * @param array<string, mixed> $options Search options (unused).
			 *
			 * @return array<int, array<string, mixed>>
			 */
			public function search(string $pattern, array $searchProperties = [], array $options = []): array {
				$results = [];
				foreach ($this->existingUids as $uid) {
					$results[] = [
						'uid' => $uid,
						'objects' => [['STATUS' => ['CONFIRMED']]],
					];
				}

				return $results;
			}//end search()
		};

	}//end buildCalendarStub()

	/**
	 * Build a calendar-manager stub returning one calendar for any principal.
	 *
	 * @param object $calendar The calendar stub.
	 *
	 * @return object
	 */
	private function buildCalendarManagerStub(object $calendar): object {
		return new class($calendar) {
			/**
			 * The provided calendar.
			 *
			 * @var object
			 */
			private object $calendar;

			/**
			 * Constructor.
			 *
			 * @param object $calendar The calendar stub.
			 */
			public function __construct(object $calendar) {
				$this->calendar = $calendar;

			}//end __construct()

			/**
			 * Return the single stub calendar for every principal.
			 *
			 * @param string $principalUri Principal URI.
			 * @param array<int, string> $calendarUris Optional URI filter.
			 *
			 * @return array<int, object>
			 */
			public function getCalendarsForPrincipal(string $principalUri, array $calendarUris = []): array {
				return [$this->calendar];
			}//end getCalendarsForPrincipal()
		};

	}//end buildCalendarManagerStub()

	/**
	 * A draft VATReturn row for 2026-Q1 (endDate 2026-03-31).
	 *
	 * @param array<string,mixed> $overrides Field overrides.
	 *
	 * @return array<string,mixed>
	 */
	private function vatReturn(array $overrides = []): array {
		return array_merge(
			[
				'@self' => ['slug' => 'vatreturn-2026-Q1'],
				'period' => 'quarter',
				'periodYear' => 2026,
				'periodNumber' => 1,
				'endDate' => '2026-03-31',
				'statusCode' => 'draft',
			],
			$overrides
		);

	}//end vatReturn()

	/**
	 * REQ-CDC-001 scenario 1 — publishing the same BTW deadline twice
	 * upserts ONE calendar object (same UID-derived filename) carrying
	 * the derived due date.
	 *
	 * @return void
	 */
	public function testDeadlineIsPublishedAsIdempotentVevent(): void {
		$service = $this->buildService(
			recordsBySchema: ['BtwAangifte' => [$this->vatReturn()]],
		);

		$first = $service->publishForUser(userId: 'alice');
		$second = $service->publishForUser(userId: 'alice');

		self::assertSame('ok', $first['status']);
		self::assertSame('ok', $second['status']);

		$writes = $this->calendarStub->writes;
		self::assertCount(2, $writes, 'two publish runs → two upsert writes');

		// Idempotent: both runs target the SAME calendar-object name.
		self::assertSame($writes[0][0], $writes[1][0]);
		self::assertStringContainsString('UID:btw-filing:vatreturn-2026-Q1', $writes[0][1]);
		// BTW due date = last day of the month following the period end.
		self::assertStringContainsString('DTSTART;VALUE=DATE:20260430', $writes[0][1]);
		self::assertStringContainsString('SUMMARY:BTW-aangifte 2026-Q1', $writes[0][1]);
		self::assertStringContainsString('STATUS:CONFIRMED', $writes[0][1]);

	}//end testDeadlineIsPublishedAsIdempotentVevent()

	/**
	 * REQ-CDC-001 — ObjectService::findAll() yields ObjectEntity objects,
	 * never arrays. Before normalisation the calendar read them with array
	 * syntax, threw "Cannot use object of type ... as array", and the
	 * surrounding catch reported a handled fail-soft degradation while
	 * publishing NOTHING. A real ObjectEntity must publish exactly what the
	 * equivalent array row publishes.
	 *
	 * Positive control: the assertions below are the same ones
	 * testDeadlineIsPublishedAsIdempotentVevent() makes on an array row, so
	 * a regression to pass-through would produce zero writes, not a
	 * differently-shaped one.
	 *
	 * @return void
	 */
	public function testObjectEntityRowsAreNormalisedBeforePublication(): void {
		$entity = new ObjectEntity();
		$entity->setObject($this->vatReturn());

		$service = $this->buildService(
			recordsBySchema: ['BtwAangifte' => [$entity]],
		);

		$result = $service->publishForUser(userId: 'alice');

		self::assertSame('ok', $result['status']);
		self::assertSame(1, $result['published']);

		$writes = $this->calendarStub->writes;
		self::assertCount(1, $writes, 'the ObjectEntity row must reach the calendar');
		self::assertStringContainsString('UID:btw-filing:vatreturn-2026-Q1', $writes[0][1]);
		self::assertStringContainsString('DTSTART;VALUE=DATE:20260430', $writes[0][1]);
		self::assertStringContainsString('STATUS:CONFIRMED', $writes[0][1]);

	}//end testObjectEntityRowsAreNormalisedBeforePublication()

	/**
	 * REQ-CDC-001 — a row exposing jsonSerialize() is normalised through it
	 * (the house idiom's first branch), without needing getObject().
	 *
	 * @return void
	 */
	public function testRowsExposingJsonSerializeAreNormalised(): void {
		$row = $this->vatReturn();

		$service = $this->buildService(
			recordsBySchema: [
				'BtwAangifte' => [
					new class($row) {

						/**
						 * The payload returned by jsonSerialize().
						 *
						 * @var array<string,mixed>
						 */
						private array $payload;

						/**
						 * Constructor.
						 *
						 * @param array<string,mixed> $payload The payload.
						 */
						public function __construct(array $payload) {
							$this->payload = $payload;

						}//end __construct()

						/**
						 * Serialise to the array shape the callers expect.
						 *
						 * @return array<string,mixed>
						 */
						public function jsonSerialize(): array {
							return $this->payload;
						}//end jsonSerialize()
					},
				],
			],
		);

		$result = $service->publishForUser(userId: 'alice');

		self::assertSame('ok', $result['status']);
		self::assertSame(1, $result['published']);
		self::assertCount(1, $this->calendarStub->writes);
		self::assertStringContainsString(
			'UID:btw-filing:vatreturn-2026-Q1',
			$this->calendarStub->writes[0][1]
		);

	}//end testRowsExposingJsonSerializeAreNormalised()

	/**
	 * REQ-CDC-001 — jsonSerialize() is not required to return an array
	 * (OpenRegister's own entity has returned scalars for partial reads).
	 * When it does not, normalisation must fall through to getObject()
	 * rather than appending the non-array and fataling downstream.
	 *
	 * @return void
	 */
	public function testNonArrayJsonSerializeFallsBackToGetObject(): void {
		$row = $this->vatReturn();

		$service = $this->buildService(
			recordsBySchema: [
				'BtwAangifte' => [
					new class($row) {

						/**
						 * The payload returned by getObject().
						 *
						 * @var array<string,mixed>
						 */
						private array $payload;

						/**
						 * Constructor.
						 *
						 * @param array<string,mixed> $payload The payload.
						 */
						public function __construct(array $payload) {
							$this->payload = $payload;

						}//end __construct()

						/**
						 * Deliberately NOT an array — the fall-through trigger.
						 *
						 * @return string
						 */
						public function jsonSerialize(): string {
							return 'not-an-array';
						}//end jsonSerialize()

						/**
						 * The array shape the callers expect.
						 *
						 * @return array<string,mixed>
						 */
						public function getObject(): array {
							return $this->payload;
						}//end getObject()
					},
				],
			],
		);

		$result = $service->publishForUser(userId: 'alice');

		self::assertSame('ok', $result['status']);
		self::assertSame(1, $result['published']);
		self::assertStringContainsString(
			'UID:btw-filing:vatreturn-2026-Q1',
			$this->calendarStub->writes[0][1]
		);

	}//end testNonArrayJsonSerializeFallsBackToGetObject()

	/**
	 * REQ-CDC-001 — a row matching NEITHER normalisation shape is skipped
	 * with a warning rather than appended. A dropped row is recoverable; a
	 * fatal in a CRUD path is not. The warning is what makes the drop
	 * visible, so its absence is the failure this asserts against.
	 *
	 * @return void
	 */
	public function testUnsupportedRowShapeIsSkippedWithAWarning(): void {
		$warnings = [];
		$this->logger->method('warning')->willReturnCallback(
			static function ($message, $context = []) use (&$warnings): void {
				$warnings[] = [(string)$message, $context];
			}
		);

		$service = $this->buildService(
			recordsBySchema: [
				'BtwAangifte' => [
					new class {

						/**
						 * Neither jsonSerialize() nor getObject() — this shape
						 * cannot be normalised and must not be appended.
						 *
						 * @return string
						 */
						public function describe(): string {
							return 'unsupported';
						}//end describe()
					},
				],
			],
		);

		$result = $service->publishForUser(userId: 'alice');

		// Fail-soft: the run completes, it just publishes nothing.
		self::assertSame('ok', $result['status']);
		self::assertSame(0, $result['published']);
		self::assertSame([], $this->calendarStub->writes);

		$skipped = array_filter(
			$warnings,
			static function (array $entry): bool {
				return str_contains($entry[0], 'unsupported row type from ObjectService::findAll');
			}
		);
		self::assertCount(1, $skipped, 'the dropped row must be logged, not swallowed');
		$context = array_values($skipped)[0][1];
		self::assertSame('BtwAangifte', $context['schema']);

	}//end testUnsupportedRowShapeIsSkippedWithAWarning()

	/**
	 * REQ-CDC-001 scenario 2 — no calendar backend: publication logs,
	 * returns 'failed' and does NOT throw; sources are never touched.
	 *
	 * @return void
	 */
	public function testNoCalendarBackendNeverBlocksTheSource(): void {
		$this->logger->expects(self::atLeastOnce())->method('warning')->with(
			self::stringContains('no writable calendar backend'),
			self::arrayHasKey('userId')
		);

		$service = $this->buildService(
			recordsBySchema: ['BtwAangifte' => [$this->vatReturn()]],
			withCalendar: false,
		);

		$result = $service->publishForUser(userId: 'alice');

		self::assertSame('failed', $result['status']);
		self::assertSame(0, $result['published']);
		// Fail-fast before any source read: the OR stub was never queried.
		self::assertSame([], $this->objectServiceStub->requestedSchemas);

	}//end testNoCalendarBackendNeverBlocksTheSource()

	/**
	 * REQ-CDC-002 — a submitted BTW filing's VEVENT is removed
	 * (overwritten as STATUS:CANCELLED through the public upsert seam).
	 *
	 * @return void
	 */
	public function testSubmittedFilingRemovesItsVevent(): void {
		$service = $this->buildService(
			recordsBySchema: ['BtwAangifte' => [$this->vatReturn(['statusCode' => 'submitted'])]],
			existingUids: ['btw-filing:vatreturn-2026-Q1'],
		);

		$result = $service->publishForUser(userId: 'alice');

		self::assertSame('ok', $result['status']);
		self::assertSame(0, $result['published']);
		self::assertSame(1, $result['removed']);

		$writes = $this->calendarStub->writes;
		self::assertCount(1, $writes);
		self::assertStringContainsString('UID:btw-filing:vatreturn-2026-Q1', $writes[0][1]);
		self::assertStringContainsString('STATUS:CANCELLED', $writes[0][1]);

	}//end testSubmittedFilingRemovesItsVevent()

	/**
	 * A draft VatReturn, the return BtwAangifteDetail shows, publishes its
	 * BTW deadline, and the VEVENT carries the X-OPENREGISTER-* properties
	 * of the return so the return's calendar leaf lists it. A BtwAangifte of
	 * the same administration and period publishes nothing of its own; one
	 * of another administration still does.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-25-integration-leaves-consume/tasks.md
	 * @spec openspec/specs/compliance-deadline-calendar/spec.md#scenario-btw-filing-deadline-appears-on-the-calendar
	 */
	public function testVatReturnDeadlineIsPublishedAndLinkedToTheReturn(): void {
		$return = [
			'@self' => ['id' => '6f1c2d9e-0000-4000-8000-000000000001', 'register' => '7', 'schema' => '42'],
			'administrationId' => 'ADM-1',
			'periodType' => 'quarter',
			'periodStart' => '2026-04-01',
			'periodEnd' => '2026-06-30',
			'state' => 'draft',
		];
		$sameReturn  = $this->vatReturn(
			overrides: ['administrationId' => 'ADM-1', 'periodNumber' => 2, 'endDate' => '2026-06-30', '@self' => ['slug' => 'btw-same']]
		);
		$otherReturn = $this->vatReturn(
			overrides: ['administrationId' => 'ADM-2', 'periodNumber' => 2, 'endDate' => '2026-06-30', '@self' => ['slug' => 'btw-other']]
		);

		$service = $this->buildService(
			recordsBySchema: ['VatReturn' => [$return], 'BtwAangifte' => [$sameReturn, $otherReturn]],
		);

		$result = $service->publishForUser(userId: 'alice');

		self::assertSame(expected: 'ok', actual: $result['status']);
		self::assertSame(expected: 2, actual: $result['published']);

		$writes = $this->calendarStub->writes;
		self::assertCount(expectedCount: 2, haystack: $writes);
		$vevent = $writes[0][1];
		self::assertStringContainsString(needle: 'UID:btw-filing:6f1c2d9e-0000-4000-8000-000000000001', haystack: $vevent);
		self::assertStringContainsString(needle: 'SUMMARY:BTW-aangifte 2026-Q2', haystack: $vevent);
		self::assertStringContainsString(needle: 'DTSTART;VALUE=DATE:20260731', haystack: $vevent);
		$link = "X-OPENREGISTER-REGISTER:7\r\nX-OPENREGISTER-SCHEMA:42\r\nX-OPENREGISTER-OBJECT:6f1c2d9e-0000-4000-8000-000000000001\r\n";
		self::assertStringContainsString(needle: $link, haystack: $vevent);

		self::assertStringContainsString(needle: 'UID:btw-filing:btw-other', haystack: $writes[1][1]);
		self::assertStringNotContainsString(
			needle: 'X-OPENREGISTER',
			haystack: $writes[1][1],
			message: 'a row without its uuid and schema is not linked'
		);
		self::assertStringNotContainsString(needle: 'btw-same', haystack: $writes[0][1] . $writes[1][1]);

	}//end testVatReturnDeadlineIsPublishedAndLinkedToTheReturn()

	/**
	 * A write the calendar refuses (Nextcloud 34 answers a conflict for a UID
	 * it already holds) is skipped: the other deadlines still publish and
	 * the publication is still ok.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-25-integration-leaves-consume/tasks.md
	 */
	public function testARefusedWriteSkipsThatEventOnly(): void {
		$service = $this->buildService(
			recordsBySchema: [
				'BtwAangifte' => [
					$this->vatReturn(),
					$this->vatReturn(overrides: ['@self' => ['slug' => 'vatreturn-2026-Q2'], 'periodNumber' => 2, 'endDate' => '2026-06-30']),
				],
			],
		);
		$this->calendarStub->refusedNames = ['shillinq-btw-filing-vatreturn-2026-q1.ics'];

		$result = $service->publishForUser(userId: 'alice');

		self::assertSame(expected: 'ok', actual: $result['status']);
		self::assertSame(expected: 1, actual: $result['published']);
		self::assertCount(expectedCount: 1, haystack: $this->calendarStub->writes);
		self::assertStringContainsString(needle: 'UID:btw-filing:vatreturn-2026-Q2', haystack: $this->calendarStub->writes[0][1]);

	}//end testARefusedWriteSkipsThatEventOnly()

	/**
	 * A VatReturn's period end and label come from its year and month,
	 * quarter or year when it has no periodEnd, and from its periodEnd when
	 * it has no year; a submitted one, or one without either, publishes nothing.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-25-integration-leaves-consume/tasks.md
	 */
	public function testVatReturnPeriodComesFromItsNumbersOrItsEnd(): void {
		$service = $this->buildService(
			recordsBySchema: [
				'VatReturn' => [
					['@self' => ['slug' => 'vr-m3'], 'periodType' => 'month', 'periodYear' => 2026, 'periodMonth' => 3],
					['@self' => ['slug' => 'vr-y'], 'periodType' => 'year', 'periodYear' => 2025, 'state' => 'draft'],
					['@self' => ['slug' => 'vr-end'], 'periodType' => 'quarter', 'periodEnd' => '2026-09-30', 'state' => 'draft'],
					['@self' => ['slug' => 'vr-sent'], 'periodType' => 'quarter', 'periodYear' => 2026, 'periodQuarter' => 1, 'state' => 'submitted'],
					['@self' => ['slug' => 'vr-none'], 'periodType' => 'quarter', 'state' => 'draft'],
				],
			],
		);

		$service->publishForUser(userId: 'alice');

		$events = array_map(static fn (array $write): string => $write[1], $this->calendarStub->writes);
		self::assertCount(expectedCount: 3, haystack: $events);
		self::assertStringContainsString(needle: 'SUMMARY:BTW-aangifte 2026-03', haystack: $events[0]);
		self::assertStringContainsString(needle: 'DTSTART;VALUE=DATE:20260430', haystack: $events[0]);
		self::assertStringContainsString(needle: 'SUMMARY:BTW-aangifte 2025', haystack: $events[1]);
		self::assertStringContainsString(needle: 'DTSTART;VALUE=DATE:20260131', haystack: $events[1]);
		self::assertStringContainsString(needle: 'SUMMARY:BTW-aangifte 2026-Q3', haystack: $events[2]);
		self::assertStringContainsString(needle: 'DTSTART;VALUE=DATE:20261031', haystack: $events[2]);

	}//end testVatReturnPeriodComesFromItsNumbersOrItsEnd()

	/**
	 * REQ-CDC-002 — ICP and VPB filing deadlines are derived from the
	 * existing period data (ICP: last day of month after the period;
	 * VPB: the TaxDeadline's own deadlineDate).
	 *
	 * @return void
	 */
	public function testIcpAndVpbFilingDeadlinesAreDerivedFromPeriodData(): void {
		$service = $this->buildService(
			recordsBySchema: [
				'IcpOpgaaf' => [
					[
						'@self' => ['slug' => 'icp-2026-Q1'],
						'period' => '2026-Q1',
						'status' => 'draft',
					],
					[
						'@self' => ['slug' => 'icp-2026-05'],
						'period' => '2026-05',
						'status' => 'submitted',
					],
				],
				'TaxDeadline' => [
					[
						'@self' => ['slug' => 'vpb-2026-voorlopig'],
						'deadlineDate' => '2026-06-01',
						'deadlineType' => 'voorlopige-aanslag',
						'fiscalYear' => 2026,
						'status' => 'pending',
					],
				],
			],
		);

		$deadlines = $service->collectDeadlines();
		$byUid = [];
		foreach ($deadlines as $deadline) {
			$byUid[$deadline['uid']] = $deadline;
		}

		// Open ICP opgaaf: Q1 end 2026-03-31 → due 2026-04-30.
		self::assertArrayHasKey('icp-filing:icp-2026-Q1', $byUid);
		self::assertSame('2026-04-30', $byUid['icp-filing:icp-2026-Q1']['dueDate']);
		self::assertSame('ICP-opgaaf 2026-Q1', $byUid['icp-filing:icp-2026-Q1']['summary']);

		// Submitted ICP opgaaf is NOT an open deadline.
		self::assertArrayNotHasKey('icp-filing:icp-2026-05', $byUid);

		// VPB deadline carries its own date.
		self::assertArrayHasKey('vpb-filing:vpb-2026-voorlopig', $byUid);
		self::assertSame('2026-06-01', $byUid['vpb-filing:vpb-2026-voorlopig']['dueDate']);

	}//end testIcpAndVpbFilingDeadlinesAreDerivedFromPeriodData()

	/**
	 * REQ-CDC-003 — a scheduled payment run appears on the calendar on
	 * its execution date; an exported (executed) run is removed.
	 *
	 * @return void
	 */
	public function testPaymentRunPublishedAndRemovedOnceExecuted(): void {
		$service = $this->buildService(
			recordsBySchema: [
				'PaymentRun' => [
					[
						'@self' => ['slug' => 'run-2026-02'],
						'runNumber' => 'RUN-2026-02',
						'executionDate' => '2026-02-28',
						'lifecycleState' => 'approved',
					],
					[
						'@self' => ['slug' => 'run-2026-01'],
						'runNumber' => 'RUN-2026-01',
						'executionDate' => '2026-01-31',
						'lifecycleState' => 'exported',
					],
				],
			],
			existingUids: ['payment-run:run-2026-01'],
		);

		$result = $service->publishForUser(userId: 'alice');

		self::assertSame('ok', $result['status']);
		self::assertSame(1, $result['published']);
		self::assertSame(1, $result['removed']);

		$confirmed = null;
		$cancelled = null;
		foreach ($this->calendarStub->writes as $write) {
			if (str_contains($write[1], 'STATUS:CANCELLED') === true) {
				$cancelled = $write[1];
			} else {
				$confirmed = $write[1];
			}
		}

		self::assertNotNull($confirmed);
		self::assertStringContainsString('UID:payment-run:run-2026-02', $confirmed);
		self::assertStringContainsString('DTSTART;VALUE=DATE:20260228', $confirmed);
		self::assertStringContainsString('SUMMARY:Betaalrun RUN-2026-02', $confirmed);

		self::assertNotNull($cancelled);
		self::assertStringContainsString('UID:payment-run:run-2026-01', $cancelled);

	}//end testPaymentRunPublishedAndRemovedOnceExecuted()

	/**
	 * REQ-CDC-004 scenario 1 — AR due dates are hidden by default (the
	 * category is opt-in).
	 *
	 * @return void
	 */
	public function testArDueDatesHiddenByDefault(): void {
		$service = $this->buildService(
			recordsBySchema: [
				'ARInvoice' => [
					[
						'@self' => ['slug' => 'inv-1001'],
						'invoiceNumber' => 'INV-1001',
						'dueDate' => '2026-03-15',
						'lifecycleState' => 'issued',
					],
				],
			],
		);

		$result = $service->publishForUser(userId: 'alice');

		self::assertSame('ok', $result['status']);
		self::assertSame(0, $result['published']);
		self::assertSame([], $this->calendarStub->writes);

	}//end testArDueDatesHiddenByDefault()

	/**
	 * REQ-CDC-004 scenario 2 — enabling the AR category publishes open
	 * due dates; a paid invoice's VEVENT is removed.
	 *
	 * @return void
	 */
	public function testEnablingArCategoryPublishesAndPaidRemoves(): void {
		$this->userPrefs['alice']['deadline_calendar_ar-due'] = '1';

		$service = $this->buildService(
			recordsBySchema: [
				'ARInvoice' => [
					[
						'@self' => ['slug' => 'inv-1001'],
						'invoiceNumber' => 'INV-1001',
						'dueDate' => '2026-03-15',
						'lifecycleState' => 'issued',
					],
					[
						'@self' => ['slug' => 'inv-0900'],
						'invoiceNumber' => 'INV-0900',
						'dueDate' => '2026-01-15',
						'lifecycleState' => 'paid',
					],
				],
			],
			existingUids: ['ar-invoice:inv-0900'],
		);

		$result = $service->publishForUser(userId: 'alice');

		self::assertSame('ok', $result['status']);
		self::assertSame(1, $result['published']);
		self::assertSame(1, $result['removed']);

		$joined = implode("\n---\n", array_column($this->calendarStub->writes, 1));
		self::assertStringContainsString('UID:ar-invoice:inv-1001', $joined);
		self::assertStringContainsString('DTSTART;VALUE=DATE:20260315', $joined);

	}//end testEnablingArCategoryPublishesAndPaidRemoves()

	/**
	 * REQ-CDC-005 — the contract category is delegated to the extended
	 * ObligationTaskBridge; the service never re-reads ContractObligation.
	 *
	 * @return void
	 */
	public function testContractDeadlinesAreDelegatedToTheBridge(): void {
		// Fresh bridge mock with an explicit expectation.
		$this->bridge = $this->createMock(ObligationTaskBridge::class);
		$this->bridge->expects(self::atLeastOnce())
			->method('listOpenObligationDeadlines')
			->willReturn(
				[
					[
						'uid' => 'contract:obligation-crm-sla-review',
						'category' => 'contract',
						'summary' => 'Quarterly SLA review',
						'dueDate' => '2026-06-01',
						'source' => 'contract',
						'objectId' => 'obligation-crm-sla-review',
					],
				]
			);

		$service = $this->buildService();

		$result = $service->publishForUser(userId: 'alice');

		self::assertSame('ok', $result['status']);
		self::assertSame(1, $result['published']);
		self::assertStringContainsString(
			'UID:contract:obligation-crm-sla-review',
			$this->calendarStub->writes[0][1]
		);

		// The service itself must NOT query ContractObligation (single home).
		self::assertNotContains('ContractObligation', $this->objectServiceStub->requestedSchemas);

	}//end testContractDeadlinesAreDelegatedToTheBridge()

	/**
	 * REQ-CDC-006 — toggling the payment-run category off removes its
	 * published VEVENTs and publishes no new ones.
	 *
	 * @return void
	 */
	public function testTogglingCategoryOffRemovesItsEvents(): void {
		$service = $this->buildService(
			recordsBySchema: [
				'PaymentRun' => [
					[
						'@self' => ['slug' => 'run-2026-02'],
						'runNumber' => 'RUN-2026-02',
						'executionDate' => '2026-02-28',
						'lifecycleState' => 'approved',
					],
				],
			],
			existingUids: ['payment-run:run-2026-02'],
		);

		$service->setCategoryEnabled(userId: 'alice', category: 'payment-run', enabled: false);
		$result = $service->publishForUser(userId: 'alice');

		self::assertSame('ok', $result['status']);
		self::assertSame(0, $result['published']);
		self::assertSame(1, $result['removed']);
		self::assertStringContainsString('STATUS:CANCELLED', $this->calendarStub->writes[0][1]);

	}//end testTogglingCategoryOffRemovesItsEvents()

	/**
	 * REQ-CDC-007 scenario 1 — a filing deadline 7 days out with a
	 * 10-day lead time raises EXACTLY ONE notification, also across a
	 * second (daily) run.
	 *
	 * @return void
	 */
	public function testReminderFiresExactlyOnceWithinLeadTime(): void {
		$today = new DateTimeImmutable('2026-04-23');
		$service = $this->buildService(
			recordsBySchema: ['BtwAangifte' => [$this->vatReturn()]],
		);
		// BTW due 2026-04-30 = 7 days from 2026-04-23; filing lead = 10.

		$first = $service->dispatchDueReminders(now: $today);
		$second = $service->dispatchDueReminders(now: $today->modify('+1 day'));

		self::assertSame(1, $first);
		self::assertSame(0, $second, 'second daily run must not re-notify');
		self::assertCount(1, $this->notified);
		self::assertSame('alice', $this->notified[0][0]);
		self::assertSame('btw-filing:vatreturn-2026-Q1', $this->notified[0][1]);

	}//end testReminderFiresExactlyOnceWithinLeadTime()

	/**
	 * One run of the calendar job and the reminder job over a BTW-aangifte for
	 * 2026-Q1: the deadline appears as a VEVENT on the app calendar and the
	 * user is notified once, inside the 10-day filing lead time.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/compliance-deadline-calendar/spec.md#scenario-a-filing-deadline-appears-on-the-calendar-and-reminds-the-user
	 */
	public function testAFilingDeadlineAppearsOnTheCalendarAndRemindsTheUser(): void {
		$service = $this->buildService(
			recordsBySchema: ['BtwAangifte' => [$this->vatReturn()]],
		);

		$published = $service->publishForUser(userId: 'alice');
		$reminded  = $service->dispatchDueReminders(now: new DateTimeImmutable('2026-04-23'));

		self::assertSame('ok', $published['status']);
		self::assertCount(1, $this->calendarStub->writes);
		self::assertStringContainsString('UID:btw-filing:vatreturn-2026-Q1', $this->calendarStub->writes[0][1]);
		self::assertStringContainsString('DTSTART;VALUE=DATE:20260430', $this->calendarStub->writes[0][1]);
		self::assertSame(1, $reminded);
		self::assertCount(1, $this->notified);
		self::assertSame(['alice', 'btw-filing:vatreturn-2026-Q1'], [$this->notified[0][0], $this->notified[0][1]]);

	}//end testAFilingDeadlineAppearsOnTheCalendarAndRemindsTheUser()

	/**
	 * REQ-CDC-007 scenario 2 — a disabled category raises no reminder
	 * (AR due dates are off by default).
	 *
	 * @return void
	 */
	public function testDisabledCategorySuppressesReminder(): void {
		$today = new DateTimeImmutable('2026-03-12');
		$service = $this->buildService(
			recordsBySchema: [
				'ARInvoice' => [
					[
						'@self' => ['slug' => 'inv-1001'],
						'invoiceNumber' => 'INV-1001',
						'dueDate' => '2026-03-15',
						'lifecycleState' => 'issued',
					],
				],
			],
		);

		$count = $service->dispatchDueReminders(now: $today);

		self::assertSame(0, $count);
		self::assertSame([], $this->notified);

	}//end testDisabledCategorySuppressesReminder()

	/**
	 * A deadline beyond the lead time raises no reminder yet.
	 *
	 * @return void
	 */
	public function testReminderRespectsLeadTimeWindow(): void {
		$today = new DateTimeImmutable('2026-04-01');
		$service = $this->buildService(
			recordsBySchema: ['BtwAangifte' => [$this->vatReturn()]],
		);
		// Due 2026-04-30 = 29 days out > 10-day filing lead.

		self::assertSame(0, $service->dispatchDueReminders(now: $today));
		self::assertSame([], $this->notified);

	}//end testReminderRespectsLeadTimeWindow()
	/**
	 * A moved due date re-arms the reminder and entries that left the open
	 * set are pruned; an unchanged map is not rewritten, and a past or
	 * unreadable due date raises nothing.
	 *
	 * @return void
	 */
	public function testSentMapReArmsPrunesAndStaysUntouched(): void {
		$key = 'deadline_reminders_sent';
		$this->userPrefs['alice'][$key] = json_encode(['btw-filing:vatreturn-2026-Q1' => '2026-04-29', 'gone:uid' => '2026-01-01', 7 => 'x']);
		$service = $this->buildService(recordsBySchema: ['BtwAangifte' => [$this->vatReturn()]]);

		self::assertSame(1, $service->dispatchDueReminders(now: new DateTimeImmutable('2026-04-23')));
		self::assertSame(['btw-filing:vatreturn-2026-Q1' => '2026-04-30'], json_decode($this->userPrefs['alice'][$key], true));

		$this->userPrefs['alice'][$key] = '{"btw-filing:vatreturn-2026-Q1":  "2026-04-30"}';
		self::assertSame(0, $service->dispatchDueReminders(now: new DateTimeImmutable('2026-04-24')));
		self::assertSame(0, $service->dispatchDueReminders(now: new DateTimeImmutable('2026-05-01')));
		self::assertSame('{"btw-filing:vatreturn-2026-Q1":  "2026-04-30"}', $this->userPrefs['alice'][$key]);
		self::assertCount(1, $this->notified);

	}//end testSentMapReArmsPrunesAndStaysUntouched()

	/**
	 * Category toggles and lead times: unknown categories are ignored,
	 * toggles persist '1'/'0', and lead times are clamped to >= 0 on both
	 * write and read.
	 *
	 * @return void
	 */
	public function testCategoryTogglesAndLeadTimesArePersistedAndClamped(): void {
		$service = $this->buildService();

		$service->setCategoryEnabled(userId: 'alice', category: 'no-such-category', enabled: true);
		$service->setLeadTimeDays(userId: 'alice', category: 'no-such-category', days: 3);
		self::assertSame([], $this->userPrefs);

		$service->setCategoryEnabled(userId: 'alice', category: 'ar-due', enabled: true);
		self::assertSame('1', $this->userPrefs['alice']['deadline_calendar_ar-due']);
		self::assertTrue($service->isCategoryEnabled(userId: 'alice', category: 'ar-due'));
		$service->setCategoryEnabled(userId: 'alice', category: 'ar-due', enabled: false);
		self::assertSame('0', $this->userPrefs['alice']['deadline_calendar_ar-due']);
		self::assertFalse($service->isCategoryEnabled(userId: 'alice', category: 'ar-due'));

		$service->setLeadTimeDays(userId: 'alice', category: 'filing', days: 4);
		self::assertSame('4', $this->userPrefs['alice']['deadline_lead_days_filing']);
		self::assertSame(4, $service->leadTimeDays(userId: 'alice', category: 'filing'));

		$service->setLeadTimeDays(userId: 'alice', category: 'filing', days: -5);
		self::assertSame('0', $this->userPrefs['alice']['deadline_lead_days_filing']);

		$this->userPrefs['alice']['deadline_lead_days_filing'] = '-3';
		self::assertSame(0, $service->leadTimeDays(userId: 'alice', category: 'filing'));

	}//end testCategoryTogglesAndLeadTimesArePersistedAndClamped()

	/**
	 * A source that throws mid-collection makes publishForUser() answer
	 * 'failed' without throwing, and the error is logged.
	 *
	 * @return void
	 */
	public function testPublicationFailureDegradesFailSoft(): void {
		$this->bridge = $this->createMock(ObligationTaskBridge::class);
		$this->bridge->method('listOpenObligationDeadlines')->willThrowException(new \RuntimeException('bridge down'));
		$this->logger->expects(self::once())->method('error')->with(
			self::stringContains('publication failed'),
			self::callback(static fn (array $ctx): bool => $ctx['userId'] === 'alice' && $ctx['exception'] === 'bridge down')
		);

		$service = $this->buildService(recordsBySchema: ['BtwAangifte' => [$this->vatReturn()]]);

		self::assertSame(['status' => 'failed', 'published' => 0, 'removed' => 0], $service->publishForUser(userId: 'alice'));

	}//end testPublicationFailureDegradesFailSoft()

	/**
	 * publishAll() publishes for every seen user and counts them.
	 *
	 * @return void
	 */
	public function testPublishAllProcessesEverySeenUser(): void {
		$this->seenUsers = ['alice', 'bob'];
		$service = $this->buildService(recordsBySchema: ['BtwAangifte' => [$this->vatReturn()]]);

		self::assertSame(2, $service->publishAll());
		self::assertCount(2, $this->calendarStub->writes);

	}//end testPublishAllProcessesEverySeenUser()

	/**
	 * A user iteration that throws is logged; publishAll() and
	 * dispatchDueReminders() return what they processed so far.
	 *
	 * @return void
	 */
	public function testUserIterationFailureIsLoggedNotThrown(): void {
		$this->userManager = $this->createMock(IUserManager::class);
		$this->userManager->method('callForSeenUsers')->willThrowException(new \RuntimeException('user backend down'));
		$errors = [];
		$this->logger->method('error')->willReturnCallback(
			static function ($message) use (&$errors): void {
				$errors[] = (string)$message;
			}
		);

		$service = $this->buildService(recordsBySchema: ['BtwAangifte' => [$this->vatReturn()]]);

		self::assertSame(0, $service->publishAll());
		self::assertSame(0, $service->dispatchDueReminders(now: new DateTimeImmutable('2026-04-23')));
		self::assertCount(2, $errors);
		self::assertStringContainsString('bulk publication failed', $errors[0]);
		self::assertStringContainsString('reminder dispatch failed', $errors[1]);

	}//end testUserIterationFailureIsLoggedNotThrown()

	/**
	 * A deadline collection that throws raises no reminders at all.
	 *
	 * @return void
	 */
	public function testReminderCollectionFailureRaisesNothing(): void {
		$this->bridge = $this->createMock(ObligationTaskBridge::class);
		$this->bridge->method('listOpenObligationDeadlines')->willThrowException(new \RuntimeException('bridge down'));
		$this->logger->expects(self::once())->method('error')->with(
			self::stringContains('deadline collection failed'),
			['exception' => 'bridge down']
		);

		$service = $this->buildService(recordsBySchema: ['BtwAangifte' => [$this->vatReturn()]]);

		self::assertSame(0, $service->dispatchDueReminders(now: new DateTimeImmutable('2026-04-23')));
		self::assertSame([], $this->notified);

	}//end testReminderCollectionFailureRaisesNothing()

	/**
	 * A notification manager that throws counts nothing and logs a warning
	 * naming the deadline.
	 *
	 * @return void
	 */
	public function testNotificationFailureIsCountedAsNotRaised(): void {
		$this->notificationMgr = $this->createMock(INotificationManager::class);
		$this->notificationMgr->method('createNotification')->willThrowException(new \RuntimeException('notifications off'));
		$this->logger->expects(self::once())->method('warning')->with(
			self::stringContains('failed to raise deadline reminder'),
			[
				'userId' => 'alice',
				'uid' => 'btw-filing:vatreturn-2026-Q1',
				'exception' => 'notifications off',
			]
		);

		$service = $this->buildService(recordsBySchema: ['BtwAangifte' => [$this->vatReturn()]]);

		self::assertSame(0, $service->dispatchDueReminders(now: new DateTimeImmutable('2026-04-23')));

	}//end testNotificationFailureIsCountedAsNotRaised()

	/**
	 * The CalDAV backend resolutions that leave no backend to rewrite with.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function missingCalDavBackends(): array {
		return [
			'absent' => ['absent'],
			'throws' => ['throws'],
			'scalar' => ['scalar'],
		];

	}//end missingCalDavBackends()

	/**
	 * Publication still creates events when the CalDAV backend is absent,
	 * unresolvable or not an object.
	 *
	 * @param string $mode How the CalDAV backend resolves.
	 *
	 *
	 * @return void
	 */
	#[DataProvider('missingCalDavBackends')]
	public function testMissingCalDavBackendStillPublishes(string $mode): void {
		$debug = [];
		$this->logger->method('debug')->willReturnCallback(
			static function ($message) use (&$debug): void {
				$debug[] = (string)$message;
			}
		);

		$service = $this->buildService(recordsBySchema: ['BtwAangifte' => [$this->vatReturn()]], caldav: $mode);

		$result = $service->publishForUser(userId: 'alice');
		self::assertSame('ok', $result['status']);
		self::assertSame(1, $result['published']);
		self::assertCount(1, $this->calendarStub->writes);
		$logged = array_filter($debug, static fn (string $m): bool => str_contains($m, 'CalDAV backend not resolvable'));
		self::assertCount((int)($mode === 'throws'), $logged);

	}//end testMissingCalDavBackendStillPublishes()

	/**
	 * A scalar findAll() row is dropped with a warning naming its type.
	 *
	 * @return void
	 */
	public function testScalarRowIsDropped(): void {
		$this->logger->expects(self::once())->method('warning')->with(
			self::stringContains('unsupported row type'),
			['schema' => 'BtwAangifte', 'type' => 'string']
		);
		$service = $this->buildService(recordsBySchema: ['BtwAangifte' => ['garbage']]);

		self::assertSame([], $service->collectDeadlines());

	}//end testScalarRowIsDropped()
}//end class
