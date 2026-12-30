<?php

/**
 * Slot Service
 *
 * Computes available appointment time slots for a (service, resource, date)
 * tuple by intersecting the Resource operational hours, the Service duration,
 * and the existing non-cancelled Appointment set. Implements REQ-WSW-002
 * (conflict detection) and the 5-minute ETag cache.
 *
 * Reads from OR registers via ObjectService — never via SQL — so the slot
 * computation honours OR-level RBAC and tenant scoping.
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
 * @spec openspec/changes/archive/2026-06-14-bookings-self-service-widget/tasks.md#task-6
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service;

use DateTimeImmutable;
use DateTimeZone;
use OCA\Shillinq\Kernel\Contracts\SlotServiceInterface;
use OCA\Shillinq\Service\Booking\AvailabilityWindows;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\ICache;
use OCP\ICacheFactory;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Slot availability computation for the Booking Self-service Widget.
 *
 * The compute path enumerates candidate windows in 15-minute increments
 * (matching the convention of the existing AppointmentGuard) and excludes
 * any window that overlaps a non-cancelled Appointment or falls outside the
 * Resource operational hours / past the current time. Results are cached
 * for 5 minutes per (service, resource, date) tuple per REQ-WSW-002.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 * @SuppressWarnings(PHPMD.BooleanArgumentFlag)    Pre-existing debt (issue
 *     #506): changing this signature would ripple to callers; deferred.
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) The total is the sum of small private steps; each method stays under the method thresholds.
 */
class SlotService implements SlotServiceInterface {

	/**
	 * Default slot computation step in minutes. Matches the AppointmentGuard
	 * convention of 15-minute slot granularity. Operators that want a finer
	 * grid can override via app config in a follow-up change.
	 */
	public const SLOT_STEP_MINUTES = 15;

	/**
	 * Default operating hours when the Resource record has none configured.
	 */
	private const DEFAULT_OPENING_TIME = '09:00';
	private const DEFAULT_CLOSING_TIME = '18:00';

	/**
	 * The default opening and closing time per Resource field.
	 */
	private const DEFAULT_TIMES = [
		'openingTime' => self::DEFAULT_OPENING_TIME,
		'closingTime' => self::DEFAULT_CLOSING_TIME,
	];

	/**
	 * Construct the service with DI dependencies.
	 *
	 * @param ContainerInterface $container DI container for lazy ObjectService resolution.
	 * @param RegisterLocation $registerLocation Where the register lives (slug + OpenRegister availability).
	 * @param ICacheFactory $cacheFactory Distributed cache factory (slot result cache).
	 * @param ITimeFactory $time Time provider for past-slot filtering.
	 * @param LoggerInterface $logger Logger for fail-closed diagnostics.
	 * @param AvailabilityWindows $windows The availability rules, breaks and constraints policy.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly RegisterLocation $registerLocation,
		private readonly ICacheFactory $cacheFactory,
		private readonly ITimeFactory $time,
		private readonly LoggerInterface $logger,
		private readonly AvailabilityWindows $windows = new AvailabilityWindows(),
	) {
	}//end __construct()

	/**
	 * Compute available slots for a service + resource on a given calendar date.
	 *
	 * The returned shape is `{slots: [...], etag: string, cached: bool}` so
	 * the controller can attach the ETag header and a 304 fast-path. The
	 * computation honours REQ-WSW-002:
	 *
	 *   1. Slots outside Resource opening/closing hours are excluded.
	 *   2. Slots starting in the past are excluded.
	 *   3. Slots that overlap a non-cancelled Appointment for the same
	 *      resource are excluded (unless the Resource allows overlap).
	 *
	 * @param string $serviceId Service identifier (logical key, not @self.id).
	 * @param string $resourceId Resource identifier (logical key, not @self.id).
	 * @param string $date Calendar date in UTC as YYYY-MM-DD.
	 *
	 * @return array{slots: array<int,array<string,string>>, etag: string, cached: bool}
	 *
	 * @spec openspec/specs/bookings-self-service-widget/spec.md#req-wsw-002
	 */
	public function getAvailableSlots(string $serviceId, string $resourceId, string $date): array {
		$cacheKey = $this->buildCacheKey(request: ['serviceId' => $serviceId, 'resourceId' => $resourceId, 'date' => $date]);
		$cache    = $this->getCache();
		$cached   = $this->cachedSlots(cache: $cache, key: $cacheKey);
		if ($cached !== null) {
			return $cached;
		}

		$slots = $this->computeSlots(request: ['serviceId' => $serviceId, 'resourceId' => $resourceId, 'date' => $date]);
		if ($slots === null) {
			return ['slots' => [], 'etag' => $this->makeEtag(data: []), 'cached' => false];
		}

		$result = ['slots' => $slots, 'etag' => $this->makeEtag(data: $slots)];
		$cache?->set($cacheKey, $result, self::SLOT_CACHE_TTL_SECONDS);

		return $result + ['cached' => false];
	}//end getAvailableSlots()

	/**
	 * A complete cached slot answer, or null when there is none.
	 *
	 * @param ICache|null $cache The slot cache, null when unavailable.
	 * @param string $key The cache key.
	 *
	 * @return array{slots: array<int,array<string,string>>, etag: string, cached: bool}|null
	 */
	private function cachedSlots(?ICache $cache, string $key): ?array {
		$cached = $cache?->get($key);
		if ($this->isCompleteEntry(cached: $cached) === false) {
			return null;
		}

		return ['slots' => $cached['slots'], 'etag' => (string)$cached['etag'], 'cached' => true];
	}//end cachedSlots()

	/**
	 * Whether a cache entry holds both slots and an etag.
	 *
	 * @param mixed $cached The cache entry.
	 *
	 * @return bool
	 */
	private function isCompleteEntry(mixed $cached): bool {
		return is_array($cached) === true && isset($cached['slots']) === true && isset($cached['etag']) === true;
	}//end isCompleteEntry()

	/**
	 * Enumerate the open slots, or null when the service, the resource or a
	 * positive duration is missing (such an empty answer is not cached).
	 *
	 * @param array{serviceId: string, resourceId: string, date: string} $request The slot request.
	 *
	 * @return array<int,array<string,string>>|null The slots.
	 */
	private function computeSlots(array $request): ?array {
		$service  = $this->findByLogicalKey(schema: 'Service', key: ['serviceId' => $request['serviceId']]);
		$resource = null;
		if ($service !== null) {
			$resource = $this->findByLogicalKey(schema: 'Resource', key: ['resourceId' => $request['resourceId']]);
		}

		$duration = (int)($service['duration'] ?? 0);
		if ($resource === null || $duration <= 0) {
			return null;
		}

		return $this->slotsOfResource(request: $request + ['duration' => $duration], resource: $resource);
	}//end computeSlots()

	/**
	 * Enumerate a resource's slots of the requested duration on the requested date.
	 *
	 * With an active availability rule the slots follow the rules, the breaks
	 * and the booking constraints (REQ-BAR-011); without one, the resource's
	 * own opening and closing time. When the rules, breaks or constraints
	 * cannot be read, nothing is offered rather than slots they may forbid.
	 *
	 * @param array{serviceId: string, resourceId: string, date: string, duration: int} $request The slot request.
	 * @param array<string,mixed> $resource The Resource row.
	 *
	 * @return array<int,array<string,string>> The slots.
	 *
	 * @spec openspec/changes/archive/2026-11-24-bookings-slots-follow-availability/tasks.md#task-1.1
	 */
	private function slotsOfResource(array $request, array $resource): array {
		$rules = $this->rowsOf(schema: 'AvailabilityRule', filters: ['resource' => $request['resourceId']]);
		if ($rules === null) {
			return [];
		}

		if ($this->windows->hasActiveRule(rules: $rules) === true) {
			return $this->ruledSlots(request: $request + ['allowOverlap' => (bool)($resource['allowOverlap'] ?? false)], rules: $rules);
		}

		return $this->enumerateSlots(
			hours: $this->resourceHours(date: $request['date'], resource: $resource),
			booking: [
				'duration' => $request['duration'],
				'existing' => $this->loadAppointmentsForResourceOnDate(resourceId: $request['resourceId'], date: $request['date']),
				'allowOverlap' => (bool)($resource['allowOverlap'] ?? false),
			],
		);
	}//end slotsOfResource()

	/**
	 * The resource's own opening hours on the requested date.
	 *
	 * @param string              $date     Calendar date YYYY-MM-DD UTC.
	 * @param array<string,mixed> $resource The Resource row.
	 *
	 * @return array{date: string, open: string, close: string} The date with its HH:MM opening and closing bounds.
	 */
	private function resourceHours(string $date, array $resource): array {
		return [
			'date' => $date,
			'open' => $this->resourceTime(resource: $resource, field: 'openingTime'),
			'close' => $this->resourceTime(resource: $resource, field: 'closingTime'),
		];
	}//end resourceHours()

	/**
	 * The slots inside the windows of the applying rules, outside the breaks and inside the notice limits.
	 *
	 * @param array<string,mixed> $request The slot request, with the Resource's allowOverlap.
	 * @param array<int,array<string,mixed>> $rules The resource's AvailabilityRule rows.
	 *
	 * @return array<int,array<string,string>> The slots, by start time.
	 *
	 * @spec openspec/changes/archive/2026-11-24-bookings-slots-follow-availability/tasks.md#task-1.2
	 */
	private function ruledSlots(array $request, array $rules): array {
		$linked = $this->rowsLinkedTo(rules: $rules);
		if ($linked === null) {
			return [];
		}

		$breaks = $this->windows->breaksOn(breaks: $linked['ResourceBreak'], date: $request['date']);
		$limits = $this->windows->noticeLimits(constraints: $linked['BookingConstraint']);
		$now = (new DateTimeImmutable('@' . $this->time->getTime()))->setTimezone(new DateTimeZone('UTC'));
		$appointments = $this->loadAppointmentsForResourceOnDate(resourceId: $request['resourceId'], date: $request['date']);

		$slots = [];
		foreach ($this->windows->windowsOn(rules: $rules, date: $request['date']) as [$open, $close]) {
			$candidates = $this->enumerateSlots(
				hours: ['date' => $request['date'], 'open' => $open, 'close' => $close],
				booking: ['duration' => $request['duration'], 'existing' => $appointments, 'allowOverlap' => $request['allowOverlap']],
			);
			foreach ($candidates as $slot) {
				$start = new DateTimeImmutable($slot['startTime']);
				$end = new DateTimeImmutable($slot['endTime']);
				if ($this->windows->admits(slot: ['start' => $start, 'end' => $end], breaks: $breaks, limits: $limits, now: $now) === true) {
					$slots[$slot['startTime']] = $slot;
				}
			}
		}

		ksort($slots);

		return array_values($slots);
	}//end ruledSlots()

	/**
	 * The breaks and the booking constraints of the active rules, or null when a read failed.
	 *
	 * @param array<int,array<string,mixed>> $rules The resource's AvailabilityRule rows.
	 *
	 * @return array{ResourceBreak: array<int,array<string,mixed>>, BookingConstraint: array<int,array<string,mixed>>}|null
	 */
	private function rowsLinkedTo(array $rules): ?array {
		$linked = ['ResourceBreak' => [], 'BookingConstraint' => []];
		foreach ($rules as $rule) {
			$ruleId = (string)($rule['availabilityRuleId'] ?? '');
			if (($rule['status'] ?? '') !== 'active' || $ruleId === '') {
				continue;
			}

			foreach (array_keys($linked) as $schema) {
				$rows = $this->rowsOf(schema: $schema, filters: ['availabilityRule' => $ruleId]);
				if ($rows === null) {
					return null;
				}

				$linked[$schema] = array_merge($linked[$schema], $rows);
			}
		}

		return $linked;
	}//end rowsLinkedTo()

	/**
	 * The rows of a schema matching filters, read without RBAC; null when the read failed.
	 *
	 * @param string               $schema  OR schema slug.
	 * @param array<string,string> $filters The filters.
	 *
	 * @return array<int,array<string,mixed>>|null The rows.
	 */
	private function rowsOf(string $schema, array $filters): ?array {
		if ($this->registerLocation->isOpenRegisterAvailable() === false) {
			return [];
		}

		try {
			$objectService = $this->container->get('OCA\\OpenRegister\\Service\\ObjectService');
			$records = $objectService
				->setRegister($this->registerLocation->getRegisterSlug())
				->setSchema($schema)
				->findAll(
					config: ['filters' => $filters, 'limit' => 500],
					// Availability must follow every rule of the resource, not only those the caller may read.
					_rbac: false, _multitenancy: false,
				);
		} catch (\Throwable $e) {
			$this->logger->error(
				'Shillinq slot service: availability lookup failed',
				['schema' => $schema, 'exception' => $e->getMessage()]
			);
			return null;
		}

		return array_map(fn ($record): array => $this->toArray(object: $record), array_values((array)$records));
	}//end rowsOf()

	/**
	 * A resource's opening or closing time, the default when absent or empty.
	 *
	 * @param array<string,mixed> $resource The Resource row.
	 * @param string $field openingTime or closingTime.
	 *
	 * @return string The time as HH:MM.
	 */
	private function resourceTime(array $resource, string $field): string {
		$time = (string)($resource[$field] ?? self::DEFAULT_TIMES[$field]);
		if ($time === '') {
			return self::DEFAULT_TIMES[$field];
		}

		return $time;
	}//end resourceTime()

	/**
	 * Invalidate the slot cache for a (service, resource, date) tuple.
	 *
	 * Called by the appointment-create flow so subsequent slot requests
	 * recompute against the new Appointment per REQ-WSW-002.
	 *
	 * @param string $serviceId Service id (or '*' for all services).
	 * @param string $resourceId Resource id (or '*' for all resources).
	 * @param string $date Calendar date in UTC as YYYY-MM-DD.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bookings-self-service-widget/spec.md#req-wsw-002
	 */
	public function invalidate(string $serviceId, string $resourceId, string $date): void {
		$cache = $this->getCache();
		if ($cache === null) {
			return;
		}

		$cache->remove($this->buildCacheKey(request: ['serviceId' => $serviceId, 'resourceId' => $resourceId, 'date' => $date]));

	}//end invalidate()

	/**
	 * Public alias of the private slot enumerator for tests + reuse.
	 *
	 * @param array{date: string, openingTime: string, closingTime: string, durationMinutes: int} $day The calendar
	 *        date (YYYY-MM-DD UTC), the HH:MM lower bound (inclusive), the HH:MM upper bound (exclusive on the
	 *        last slot) and the service duration in minutes.
	 * @param array<int,array{startTime:string,endTime:string}> $existingAppointments Existing booked windows.
	 * @param bool $allowOverlap When true, the conflict check is skipped.
	 *
	 * @return array<int,array{startTime:string,endTime:string,resourceId?:string}>
	 *
	 * @spec openspec/specs/bookings-self-service-widget/spec.md#req-wsw-002
	 */
	public function enumerateSlotsPublic(
		array $day,
		array $existingAppointments,
		bool $allowOverlap = false,
	): array {
		return $this->enumerateSlots(
			hours: ['date' => $day['date'], 'open' => $day['openingTime'], 'close' => $day['closingTime']],
			booking: ['duration' => $day['durationMinutes'], 'existing' => $existingAppointments, 'allowOverlap' => $allowOverlap],
		);

	}//end enumerateSlotsPublic()

	/**
	 * Walk the operational-hours window in fixed steps and emit non-conflicting
	 * slots whose end-time still falls inside the window and ahead of `now`.
	 *
	 * @param array{date: string, open: string, close: string} $hours   Calendar date YYYY-MM-DD UTC with the HH:MM opening and closing bounds.
	 * @param array<string,mixed> $booking Service duration in minutes, existing booked windows, and whether to skip the conflict check.
	 *
	 * @return array<int,array{startTime:string,endTime:string}>
	 */
	private function enumerateSlots(array $hours, array $booking): array {
		$tz = new DateTimeZone('UTC');
		$durationMinutes = $booking['duration'];

		$window = $this->slotWindow(hours: $hours);
		if ($window === null) {
			return [];
		}

		[$windowStart, $windowEnd] = $window;

		$now = (new DateTimeImmutable('@' . $this->time->getTime()))->setTimezone($tz);

		$slots = [];
		$current = $windowStart;
		while (true) {
			$slotEnd = $current->modify('+' . $durationMinutes . ' minutes');
			if ($slotEnd > $windowEnd) {
				break;
			}

			$isPast = ($current < $now);
			if ($isPast === false) {
				$slots = array_merge(
					$slots,
					$this->freeSlot(span: [$current, $slotEnd], booking: $booking)
				);
			}

			$current = $current->modify('+' . self::SLOT_STEP_MINUTES . ' minutes');
		}//end while

		return $slots;
	}//end enumerateSlots()

	/**
	 * Parse the operational-hours window; null when it is invalid (logged) or empty.
	 *
	 * @param array{date: string, open: string, close: string} $hours Calendar date YYYY-MM-DD UTC with the HH:MM opening and closing bounds.
	 *
	 * @return array{0: DateTimeImmutable, 1: DateTimeImmutable}|null The window start and end, or null.
	 */
	private function slotWindow(array $hours): array|null {
		$tz = new DateTimeZone('UTC');

		try {
			$windowStart = new DateTimeImmutable($hours['date'] . 'T' . $hours['open'] . ':00', $tz);
			$windowEnd = new DateTimeImmutable($hours['date'] . 'T' . $hours['close'] . ':00', $tz);
		} catch (\Throwable $e) {
			$this->logger->error(
				'Shillinq slot service: invalid date/time window',
				[
					'date' => $hours['date'],
					'openingTime' => $hours['open'],
					'closingTime' => $hours['close'],
					'exception' => $e->getMessage(),
				]
			);
			return null;
		}

		if ($windowStart >= $windowEnd) {
			return null;
		}

		return [$windowStart, $windowEnd];
	}//end slotWindow()

	/**
	 * The slot as a one-element list when it is free (or overlap is allowed), else an empty list.
	 *
	 * @param array{0: DateTimeImmutable, 1: DateTimeImmutable} $span    Candidate slot start and end.
	 * @param array<string,mixed> $booking Existing booked windows, and whether to skip the conflict check.
	 *
	 * @return list<array{startTime:string,endTime:string}>
	 */
	private function freeSlot(array $span, array $booking): array {
		[$slotStart, $slotEnd] = $span;
		$conflict = false;
		if ($booking['allowOverlap'] === false) {
			$conflict = $this->overlapsAny(span: $span, existing: $booking['existing']);
		}

		if ($conflict === true) {
			return [];
		}

		return [
			[
				'startTime' => $slotStart->format('Y-m-d\TH:i:s\Z'),
				'endTime' => $slotEnd->format('Y-m-d\TH:i:s\Z'),
			],
		];
	}//end freeSlot()

	/**
	 * Detect whether [slotStart, slotEnd) overlaps any element of $existing.
	 *
	 * @param array{0: DateTimeImmutable, 1: DateTimeImmutable} $span     Candidate slot start and end.
	 * @param array<int,array{startTime:string,endTime:string}> $existing Existing booked windows.
	 *
	 * @return bool
	 */
	private function overlapsAny(array $span, array $existing): bool {
		[$slotStart, $slotEnd] = $span;
		$tz = new DateTimeZone('UTC');
		foreach ($existing as $appointment) {
			$bounds = $this->appointmentBounds(appointment: $appointment, tz: $tz);
			if ($bounds === null) {
				continue;
			}

			[$aptStart, $aptEnd] = $bounds;

			if ($slotStart < $aptEnd && $slotEnd > $aptStart) {
				return true;
			}
		}

		return false;
	}//end overlapsAny()

	/**
	 * Parse an existing appointment's start and end; null when either is missing or unparseable.
	 *
	 * @param array<string,mixed> $appointment Existing booked window.
	 * @param DateTimeZone $tz The timezone to parse in.
	 *
	 * @return array{0: DateTimeImmutable, 1: DateTimeImmutable}|null
	 */
	private function appointmentBounds(array $appointment, DateTimeZone $tz): array|null {
		$startRaw = (string)($appointment['startTime'] ?? '');
		$endRaw = (string)($appointment['endTime'] ?? '');
		if ($startRaw === '' || $endRaw === '') {
			return null;
		}

		try {
			$aptStart = new DateTimeImmutable($startRaw, $tz);
			$aptEnd = new DateTimeImmutable($endRaw, $tz);
		} catch (\Throwable $e) {
			return null;
		}

		return [$aptStart, $aptEnd];
	}//end appointmentBounds()

	/**
	 * Load non-cancelled appointments for a resource that fall on the given date.
	 *
	 * @param string $resourceId Resource logical id.
	 * @param string $date Calendar date YYYY-MM-DD UTC.
	 *
	 * @return array<int,array{startTime:string,endTime:string}>
	 */
	private function loadAppointmentsForResourceOnDate(string $resourceId, string $date): array {
		if ($this->registerLocation->isOpenRegisterAvailable() === false) {
			return [];
		}

		$records = $this->findResourceAppointments(resourceId: $resourceId);

		return $this->appointmentsOnDate(records: $records, date: $date);
	}//end loadAppointmentsForResourceOnDate()

	/**
	 * Read every appointment of a resource; a failed lookup is logged and yields none.
	 *
	 * @param string $resourceId Resource logical id.
	 *
	 * @return mixed The appointment records.
	 */
	private function findResourceAppointments(string $resourceId): mixed {
		try {
			$objectService = $this->container->get('OCA\\OpenRegister\\Service\\ObjectService');
			$registerSlug = $this->registerLocation->getRegisterSlug();
			$records = $objectService
				->setRegister($registerSlug)
				->setSchema('Appointment')
				->findAll(
					config: [
						'filters' => ['resourceId' => $resourceId],
						'limit' => 500,
					],
					// Availability must see every appointment on the resource, not only those the caller may read.
					_rbac: false, _multitenancy: false,
				);
		} catch (\Throwable $e) {
			$this->logger->error(
				'Shillinq slot service: appointment lookup failed',
				['exception' => $e->getMessage()]
			);
			return [];
		}

		return $records;
	}//end findResourceAppointments()

	/**
	 * Keep the non-cancelled appointment windows that fall on the given date.
	 *
	 * @param mixed $records Appointment records.
	 * @param string $date Calendar date YYYY-MM-DD UTC.
	 *
	 * @return array<int,array{startTime:string,endTime:string}>
	 */
	private function appointmentsOnDate(mixed $records, string $date): array {
		$dayStart = ($date . 'T00:00:00Z');
		$dayEnd = ($date . 'T23:59:59Z');
		$results = [];

		foreach ($records as $record) {
			$window = $this->appointmentWindow(row: $this->toArray(object: $record));
			if ($window === null) {
				continue;
			}

			// Range filter is applied in-PHP because the OR filter DSL does
			// not yet expose half-open interval predicates.
			if ($window['endTime'] < $dayStart || $window['startTime'] > $dayEnd) {
				continue;
			}

			$results[] = $window;
		}//end foreach

		return $results;
	}//end appointmentsOnDate()

	/**
	 * The start/end window of a non-cancelled appointment, or null when it has none.
	 *
	 * @param array<string,mixed> $row Appointment row.
	 *
	 * @return array{startTime:string,endTime:string}|null
	 */
	private function appointmentWindow(array $row): array|null {
		$status = (string)($row['status'] ?? '');
		if ($status === 'cancelled') {
			return null;
		}

		$startTime = (string)($row['startTime'] ?? '');
		$endTime = (string)($row['endTime'] ?? '');
		if ($startTime === '' || $endTime === '') {
			return null;
		}

		return [
			'startTime' => $startTime,
			'endTime' => $endTime,
		];
	}//end appointmentWindow()

	/**
	 * Find a record by a logical id field (serviceId / resourceId) rather than @self.id.
	 *
	 * @param string               $schema OR schema slug.
	 * @param array<string,string> $key    The logical key field name and its value.
	 *
	 * @return array<string,mixed>|null
	 */
	private function findByLogicalKey(string $schema, array $key): ?array {
		if ($this->registerLocation->isOpenRegisterAvailable() === false) {
			return null;
		}

		try {
			$objectService = $this->container->get('OCA\\OpenRegister\\Service\\ObjectService');
			$registerSlug = $this->registerLocation->getRegisterSlug();
			$records = $objectService
				->setRegister($registerSlug)
				->setSchema($schema)
				->findAll(
					config: [
						'filters' => $key,
						'limit' => 1,
					],
					_rbac: false, _multitenancy: false,
				);
			foreach ($records as $candidate) {
				return $this->toArray(object: $candidate);
			}
		} catch (\Throwable $e) {
			$this->logger->error(
				'Shillinq slot service: lookup failed',
				[
					'schema' => $schema,
					'exception' => $e->getMessage(),
				]
			);
		}//end try

		return null;
	}//end findByLogicalKey()

	/**
	 * Compose the cache key for a slot computation.
	 *
	 * @param array{serviceId: string, resourceId: string, date: string} $request The service id, resource id and calendar date.
	 *
	 * @return string
	 */
	private function buildCacheKey(array $request): string {
		return 'shillinq-widget-slots:' . $request['serviceId'] . ':' . $request['resourceId'] . ':' . $request['date'];
	}//end buildCacheKey()

	/**
	 * Compute a deterministic ETag for a slot list.
	 *
	 * @param array<int,array{startTime:string,endTime:string}> $data Slot list.
	 *
	 * @return string
	 */
	private function makeEtag(array $data): string {
		$encoded = json_encode($data);
		if ($encoded === false) {
			$encoded = '[]';
		}

		return ('"' . substr(hash('sha256', $encoded), 0, 32) . '"');
	}//end makeEtag()

	/**
	 * Resolve the slot cache (distributed when available).
	 *
	 * @return ICache|null
	 */
	private function getCache(): ?ICache {
		try {
			if ($this->cacheFactory->isLocalCacheAvailable() === true) {
				return $this->cacheFactory->createLocal('shillinq-widget-slots');
			}
		} catch (\Throwable $e) {
			$this->logger->warning(
				'Shillinq slot service: cache factory threw',
				['exception' => $e->getMessage()]
			);
		}

		return null;
	}//end getCache()

	/**
	 * Normalise an OR object handle to a plain array.
	 *
	 * @param mixed $object Either an array or an OR entity.
	 *
	 * @return array<string,mixed>
	 */
	private function toArray(mixed $object): array {
		if (is_array($object) === true) {
			/*
			 * @var array<string,mixed> $object
			 */

			return $object;
		}

		if (is_object($object) === true && method_exists($object, 'jsonSerialize') === true) {
			$serialised = $object->jsonSerialize();
			if (is_array($serialised) === true) {
				/*
				 * @var array<string,mixed> $serialised
				 */

				return $serialised;
			}
		}

		if (is_object($object) === true) {
			return (array)$object;
		}

		return [];
	}//end toArray()
}//end class
