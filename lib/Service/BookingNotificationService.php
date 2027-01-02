<?php

/**
 * Booking Notification Service
 *
 * Evaluates notification triggers on booking lifecycle events, dispatches
 * notifications via openconnector channel adapters, enforces rate-limiting,
 * checks recipient opt-out preferences, and records tamper-evident audit
 * trail entries per ADR-022.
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
 * @spec openspec/changes/archive/2026-06-14-bookings-notification-triggers/tasks.md#task-2
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service;

use DateTimeImmutable;
use DateTimeZone;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Shillinq\Kernel\AppIdentity;
use OCA\Shillinq\Kernel\Contracts\BookingNotificationServiceInterface;
use OCA\Shillinq\Util\ObjectIdentifier;
use OCP\IAppConfig;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Evaluates booking notification triggers and dispatches via openconnector.
 *
 * @spec openspec/changes/archive/2026-06-14-bookings-notification-triggers/tasks.md#task-2
 *
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) The total is the sum of small private steps; each method stays under the method thresholds.
 */
class BookingNotificationService implements BookingNotificationServiceInterface {

	/**
	 * Openconnector notification endpoint path.
	 */
	private const OPENCONNECTOR_ENDPOINT = '/openconnector/api/notifications/send';

	/**
	 * Default rate-limit: max notifications per booking per hour.
	 */
	private const DEFAULT_RATE_LIMIT_BOOKING_HOURLY = 10;

	/**
	 * Default rate-limit: max notifications per organizer per day.
	 */
	private const DEFAULT_RATE_LIMIT_ORGANIZER_DAILY = 100;

	/**
	 * Default deduplication window in minutes.
	 */
	private const DEFAULT_DEDUP_WINDOW_MINUTES = 5;

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container The DI container.
	 * @param IAppConfig $appConfig The Nextcloud app config.
	 * @param LoggerInterface $logger The logger interface.
	 * @param ObjectServiceInterface $objectService OpenRegister's object service, injected per ADR-083.
	 * @param NotificationMailer|null $mailer Sends the email channel through Nextcloud's mailer (REQ-BET-011); without it email goes to openconnector.
	 *
	 * @return void
	 */
	public function __construct(
		private ContainerInterface $container,
		private IAppConfig $appConfig,
		private LoggerInterface $logger,
		private readonly ObjectServiceInterface $objectService,
		private readonly ?NotificationMailer $mailer = null,
	) {
	}//end __construct()

	/**
	 * Evaluate all active triggers for the given booking event type and dispatch
	 * notifications to matching recipients.
	 *
	 * Orchestrates the full pipeline: load triggers → evaluate conditions →
	 * check rate-limit and opt-out → render template → dispatch → audit.
	 *
	 * @param string $eventType Booking event: created|changed|cancelled|reminder.
	 * @param array<mixed> $booking Full booking object payload (see REQ-BNT-001).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookings-notification-triggers/tasks.md#task-2
	 */
	public function evaluateEventTrigger(string $eventType, array $booking): void {
		$triggers = $this->loadActiveTriggers(eventType: $eventType, bookingId: ($booking['id'] ?? null));

		foreach ($triggers as $trigger) {
			$recipients = $this->evaluateRecipientRules(
				rules: ($trigger['recipients'] ?? []),
				booking: $booking
			);

			foreach ($recipients as $recipient) {
				$this->notifyRecipient(event: ['eventType' => $eventType, 'booking' => $booking, 'trigger' => $trigger], recipient: $recipient);
			}
		}//end foreach
	}//end evaluateEventTrigger()

	/**
	 * Notify one recipient of a trigger unless opted out, rate-limited or a duplicate.
	 *
	 * @param array{eventType: string, booking: array<mixed>, trigger: array<mixed>} $event     Booking event type, booking payload and the trigger.
	 * @param array<mixed> $recipient The recipient rule match (role, channels).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookings-notification-triggers/tasks.md#task-2
	 */
	private function notifyRecipient(array $event, array $recipient): void {
		$address = $this->resolveRecipientAddress(role: $recipient['role'], booking: $event['booking']);
		if ($address === '') {
			return;
		}

		$bookingId = (string)($event['booking']['id'] ?? '');

		if ($this->isOptedOut(recipient: $address, triggerType: $event['eventType']) === true) {
			$this->recordAuditTrail(
				notification: [
					'triggerName' => ($event['trigger']['name'] ?? $event['eventType']),
					'triggerType' => $event['eventType'],
					'bookingId' => $bookingId,
					'recipient' => $address,
					'channel' => ($recipient['channels'][0] ?? 'email'),
					'templateName' => '',
				],
				status: 'skipped',
				reason: 'opt-out'
			);
			return;
		}

		if ($this->isThrottled(event: $event, address: $address) === true) {
			return;
		}

		$template = $this->loadTemplate(triggerId: ($event['trigger']['templateId'] ?? ''), eventType: $event['eventType']);

		$this->dispatchNotification(
			trigger: $event['trigger'],
			recipient: array_merge($recipient, ['address' => $address]),
			template: $template,
			booking: $event['booking']
		);
	}//end notifyRecipient()

	/**
	 * Hold a rate-limited notification back as a queued delivery for admin review.
	 *
	 * @param array{eventType: string, booking: array<mixed>, trigger: array<mixed>} $event   Booking event type, booking payload and the trigger.
	 * @param string $address The resolved recipient address.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bookings-notification-triggers/spec.md
	 */
	private function queueForReview(array $event, string $address): void {
		$this->logger->warning(
			'Shillinq: notification rate-limited',
			['bookingId' => (string)($event['booking']['id'] ?? ''), 'triggerType' => $event['eventType']]
		);
		$this->recordAuditTrail(
			notification: $this->heldRecord(event: $event, address: $address),
			status: 'queued',
			reason: 'rate limit reached, queued for admin review'
		);
	}//end queueForReview()

	/**
	 * The audit-trail notification of a rate-limited send: no template was chosen, and the channel is
	 * email because the register requires one of its enum (the opt-out record does the same).
	 *
	 * @param array{eventType: string, booking: array<mixed>, trigger: array<mixed>} $event   Booking event type, booking payload and the trigger.
	 * @param string $address The resolved recipient address.
	 *
	 * @return array<string,string>
	 *
	 * @spec openspec/specs/bookings-notification-triggers/spec.md
	 */
	private function heldRecord(array $event, string $address): array {
		return [
			'triggerName' => (string)($event['trigger']['name'] ?? $event['eventType']),
			'triggerType' => $event['eventType'],
			'bookingId' => (string)($event['booking']['id'] ?? ''),
			'recipient' => $address,
			'channel' => 'email',
			'templateName' => '',
		];
	}//end heldRecord()

	/**
	 * Whether a notification is rate-limited or a duplicate within the trigger's window; each is logged.
	 *
	 * @param array{eventType: string, booking: array<mixed>, trigger: array<mixed>} $event   Booking event type, booking payload and the trigger.
	 * @param string $address The resolved recipient address.
	 *
	 * @return bool True when the notification must not be sent.
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookings-notification-triggers/tasks.md#task-2
	 */
	private function isThrottled(array $event, string $address): bool {
		$bookingId = (string)($event['booking']['id'] ?? '');
		$organizerId = (string)($event['booking']['organizerUserId'] ?? $event['booking']['organizer'] ?? '');

		$rateLimitPerBooking = (int)($event['trigger']['rateLimitPerBookingPerHour'] ?? self::DEFAULT_RATE_LIMIT_BOOKING_HOURLY);
		$rateLimitPerOrganizer = (int)($event['trigger']['rateLimitPerOrganizerPerDay'] ?? self::DEFAULT_RATE_LIMIT_ORGANIZER_DAILY);
		$dedupWindowMinutes = (int)($event['trigger']['deduplicationWindowMinutes'] ?? self::DEFAULT_DEDUP_WINDOW_MINUTES);

		if ($this->isRateLimited(
			bookingId: $bookingId,
			organizerId: $organizerId,
			rateLimitPerBooking: $rateLimitPerBooking,
			rateLimitPerOrganizer: $rateLimitPerOrganizer
		) === true
		) {
			$this->queueForReview(event: $event, address: $address);
			return true;
		}

		if ($this->isDuplicate(
			bookingId: $bookingId,
			recipient: $address,
			triggerType: $event['eventType'],
			windowMinutes: $dedupWindowMinutes
		) === true
		) {
			$this->logger->info(
				'Shillinq: notification deduplicated',
				['bookingId' => $bookingId, 'recipient' => $address]
			);
			return true;
		}

		return false;
	}//end isThrottled()

	/**
	 * Dispatch a notification to a single recipient via openconnector channel adapters.
	 *
	 * Iterates preferred channels in order; returns on first success. Falls back to
	 * the next channel if the current adapter fails. Records audit trail for every
	 * attempt per REQ-BNT-004 and REQ-BNT-005.
	 *
	 * @param array<mixed> $trigger The trigger definition.
	 * @param array<mixed> $recipient Recipient with keys: role, channels, address.
	 * @param array<mixed> $template The notification template.
	 * @param array<mixed> $booking Full booking payload.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookings-notification-triggers/tasks.md#task-2
	 */
	public function dispatchNotification(array $trigger, array $recipient, array $template, array $booking): void {
		$this->dispatch(dispatch: new NotificationDispatch(trigger: $trigger, recipient: $recipient, template: $template, booking: $booking));

	}//end dispatchNotification()

	/**
	 * Try the recipient's channels in order; audit the first that posts, or the failure of all.
	 *
	 * @param NotificationDispatch $dispatch The notification to one recipient.
	 *
	 * @return void
	 */
	private function dispatch(NotificationDispatch $dispatch): void {
		$rendered = $this->renderTemplate(template: $dispatch->template, booking: $dispatch->booking, recipient: $dispatch->recipient);

		$retryCount = 0;
		$failure    = 'all channels exhausted';
		foreach ($dispatch->channels() as $channel) {
			$failure = $this->deliver(message: ['channel' => (string)$channel] + $rendered, dispatch: $dispatch);
			if ($failure === null) {
				$this->recordAuditTrail(notification: $dispatch->auditRecord(channel: $channel, retryCount: $retryCount), status: 'sent', reason: '');
				$this->recordReminderSent(dispatch: $dispatch, channel: (string)$channel);
				return;
			}

			$retryCount++;
		}

		$this->recordAllChannelsFailed(dispatch: $dispatch, outcome: ['retryCount' => $retryCount, 'reason' => (string)$failure]);

	}//end dispatch()

	/**
	 * Hand the rendered notification to one channel: email through Nextcloud's
	 * mailer when it is wired, every other channel to openconnector.
	 *
	 * @param array<string,string> $message  The channel, and the rendered subject and body.
	 * @param NotificationDispatch $dispatch The notification to one recipient.
	 *
	 * @return string|null Null when the channel accepted the notification, else why it did not.
	 *
	 * @spec openspec/changes/archive/2026-11-24-bookings-messages-and-embedding/tasks.md#task-1.2
	 */
	private function deliver(array $message, NotificationDispatch $dispatch): ?string {
		if ($message['channel'] === 'email' && $this->mailer !== null) {
			return $this->mailFailure(message: $message, dispatch: $dispatch);
		}

		return $this->sendViaOpenconnector(
			channel: $message['channel'],
			recipient: $dispatch->address(),
			subject: (string)($message['subject'] ?? ''),
			body: (string)($message['body'] ?? ''),
			templateId: (string)($dispatch->template['id'] ?? '')
		);
	}//end deliver()

	/**
	 * Mail one notification through Nextcloud's mailer.
	 *
	 * @param array<string,string> $message  The rendered subject and body.
	 * @param NotificationDispatch $dispatch The notification to one recipient.
	 *
	 * @return string|null Null when the mail was accepted, else why it was not.
	 *
	 * @spec openspec/changes/archive/2026-11-24-bookings-messages-and-embedding/tasks.md#task-1.2
	 */
	private function mailFailure(array $message, NotificationDispatch $dispatch): ?string {
		$sent = $this->mailer->send(
			address: $dispatch->address(),
			subject: (string)($message['subject'] ?? ''),
			body: (string)($message['body'] ?? '')
		);
		if ($sent === true) {
			return null;
		}

		return $this->mailer->failure();
	}//end mailFailure()

	/**
	 * Record a sent reminder on the booking it was for (REQ-BET-011): when and on which channel.
	 *
	 * A failed write is logged; the delivery itself is already in the audit trail.
	 *
	 * @param NotificationDispatch $dispatch The notification that was sent.
	 * @param string               $channel  The channel that accepted it.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-24-bookings-messages-and-embedding/specs/notification-booking-email-templates/spec.md#requirement-a-booking-reminder-mail-leaves-at-its-configured-time-req-bet-011
	 */
	private function recordReminderSent(NotificationDispatch $dispatch, string $channel): void {
		$booking = $dispatch->booking;
		$id = (string)($booking['id'] ?? '');
		if (($dispatch->trigger['eventType'] ?? '') !== 'reminder' || $id === '') {
			return;
		}

		unset($booking['hoursUntilEvent']);
		$booking['lastReminderSentAt'] = (new DateTimeImmutable())->format('c');
		$booking['lastReminderChannel'] = $channel;

		try {
			$this->objectService->saveObject(
				object: $booking,
				options: new ObjectSaveOptions(
					target: new ObjectFindTarget(register: $this->notificationRegister(), schema: 'Booking'),
					uuid: $id
				),
				_rbac: false,
			);
		} catch (\Throwable $e) {
			$this->logger->error(
				'Shillinq: the sent reminder could not be recorded on the booking',
				['bookingId' => $id, 'exception' => $e->getMessage()]
			);
		}
	}//end recordReminderSent()

	/**
	 * All channels failed — record final failure on the last channel tried, the one value the
	 * register's channel enum accepts (a joined list such as email/sms would be refused).
	 *
	 * @param NotificationDispatch $dispatch The notification to one recipient.
	 * @param array{retryCount: int, reason: string} $outcome The failed attempts and why the last channel failed.
	 *
	 * @return void
	 */
	private function recordAllChannelsFailed(NotificationDispatch $dispatch, array $outcome): void {
		$channels = array_values(array: $dispatch->channels());
		$this->recordAuditTrail(
			notification: $dispatch->auditRecord(channel: (string)($channels[(count(value: $channels) - 1)] ?? 'email'), retryCount: $outcome['retryCount']),
			status: 'failed',
			reason: $outcome['reason']
		);

		$this->logger->error(
			'Shillinq: all notification channels failed',
			['bookingId' => ($dispatch->booking['id'] ?? ''), 'recipient' => $dispatch->address()]
		);

	}//end recordAllChannelsFailed()

	/**
	 * Record a notification dispatch attempt in the OpenRegister audit trail.
	 *
	 * Per ADR-022 all notification events are recorded as NotificationDelivery
	 * objects. The record is tamper-evident via OpenRegister's hash-chaining.
	 *
	 * @param array<mixed> $notification Notification metadata (triggerName, triggerType, bookingId, etc.).
	 * @param string $status Outcome: sent|pending|failed|skipped.
	 * @param string $reason Failure or skip reason; empty string on success.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookings-notification-triggers/tasks.md#task-8
	 */
	public function recordAuditTrail(array $notification, string $status, string $reason): void {
		try {
			$registerSlug = $this->appConfig->getValueString(AppIdentity::APP_ID, 'register', 'shillinq');
			if ($registerSlug === '') {
				$registerSlug = 'shillinq';
			}

			$failureReason = null;
			if ($reason !== '') {
				$failureReason = $reason;
			}

			$record = [
				'triggerName' => ($notification['triggerName'] ?? ''),
				'triggerType' => ($notification['triggerType'] ?? ''),
				'bookingId' => ($notification['bookingId'] ?? ''),
				'recipient' => ($notification['recipient'] ?? ''),
				'channel' => ($notification['channel'] ?? ''),
				'templateName' => ($notification['templateName'] ?? ''),
				'status' => $status,
				'failureReason' => $failureReason,
				'retryCount' => (int)($notification['retryCount'] ?? 0),
				'sentAt' => (new DateTimeImmutable())->format('c'),
			];

			$this->objectService->saveObject(
				object: $record,
				options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $registerSlug, schema: 'NotificationDelivery'))
			);
		} catch (\Throwable $e) {
			$this->logger->error(
				'Shillinq: failed to record notification audit trail',
				['exception' => $e->getMessage()]
			);
		}//end try

	}//end recordAuditTrail()

	/**
	 * Render a notification template by substituting booking, recipient, and system
	 * variables using a Twig-style {{ variable }} syntax.
	 *
	 * Missing variables are rendered as empty string (REQ-BNT-002).
	 * Supports date filter: {{ booking.startTime | date('d M Y') }}.
	 *
	 * @param array<mixed> $template Template with keys: subject, body.
	 * @param array<mixed> $booking Booking data for variable substitution.
	 * @param array<mixed> $recipient Recipient data for variable substitution.
	 *
	 * @return array{subject: string, body: string}
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookings-notification-triggers/tasks.md#task-3
	 */
	public function renderTemplate(array $template, array $booking, array $recipient): array {
		$context = $this->buildTemplateContext(booking: $booking, recipient: $recipient);

		return [
			'subject' => $this->substituteVariables(text: (string)($template['subject'] ?? ''), context: $context),
			'body' => $this->substituteVariables(text: (string)($template['body'] ?? ''), context: $context),
		];

	}//end renderTemplate()

	/**
	 * Evaluate an ordered list of recipient rules against a booking object.
	 *
	 * Each rule has: role, channels[], condition (optional simple expression).
	 * Rules with a false condition are skipped per REQ-BNT-003.
	 *
	 * @param array<mixed> $rules Ordered recipient rule list from the trigger.
	 * @param array<mixed> $booking Booking data used for condition evaluation.
	 *
	 * @return array<mixed> Matched recipient rules in evaluation order.
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookings-notification-triggers/tasks.md#task-4
	 */
	public function evaluateRecipientRules(array $rules, array $booking): array {
		$matched = [];
		foreach ($rules as $rule) {
			$condition = (string)($rule['condition'] ?? 'true');
			if ($this->evaluateCondition(condition: $condition, booking: $booking) === true) {
				$matched[] = $rule;
			}
		}

		return $matched;
	}//end evaluateRecipientRules()

	/**
	 * Evaluate a simple condition expression against booking data.
	 *
	 * Supports:
	 * - Literal "true" / "false"
	 * - booking.field == 'value'
	 * - booking.field != 'value'
	 * - booking.field > numeric
	 * - booking.field < numeric
	 *
	 * Returns true when condition string is empty or unrecognised (fail-open for
	 * forward-compatible conditions).
	 *
	 * @param string $condition Simple expression string.
	 * @param array<mixed> $booking Booking data.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookings-notification-triggers/tasks.md#task-4
	 */
	public function evaluateCondition(string $condition, array $booking): bool {
		$condition = trim($condition);

		if ($condition === '' || $condition === 'true') {
			return true;
		}

		if ($condition === 'false') {
			return false;
		}

		$matched = $this->evaluatePatternCondition(condition: $condition, booking: $booking);
		if ($matched !== null) {
			return $matched;
		}

		// Unknown expression — fail-open for forward compatibility.
		$this->logger->warning(
			'Shillinq: unrecognised condition expression, defaulting to true',
			['condition' => $condition]
		);
		return true;
	}//end evaluateCondition()

	/**
	 * Evaluate a comparison expression, or return null when it matches no known pattern.
	 *
	 * @param string $condition Trimmed expression string.
	 * @param array<mixed> $booking Booking data.
	 *
	 * @return bool|null The outcome, or null when unrecognised.
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookings-notification-triggers/tasks.md#task-4
	 */
	private function evaluatePatternCondition(string $condition, array $booking): bool|null {
		$matched = $this->evaluateEqualityCondition(condition: $condition, booking: $booking);
		if ($matched === null) {
			$matched = $this->evaluateNumericCondition(condition: $condition, booking: $booking);
		}

		return $matched;
	}//end evaluatePatternCondition()

	/**
	 * Evaluate a `booking.field == 'value'` or `!= 'value'` expression.
	 *
	 * @param string $condition Trimmed expression string.
	 * @param array<mixed> $booking Booking data.
	 *
	 * @return bool|null The outcome, or null when not an equality expression.
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookings-notification-triggers/tasks.md#task-4
	 */
	private function evaluateEqualityCondition(string $condition, array $booking): bool|null {
		// Pattern: booking.field == 'value'.
		if (preg_match('/^booking\.(\w+)\s*==\s*[\'"](.+?)[\'"]\s*$/', $condition, $m) === 1) {
			return ($booking[$m[1]] ?? '') === $m[2];
		}

		// Pattern: booking.field != 'value'.
		if (preg_match('/^booking\.(\w+)\s*!=\s*[\'"](.+?)[\'"]\s*$/', $condition, $m) === 1) {
			return ($booking[$m[1]] ?? '') !== $m[2];
		}

		return null;
	}//end evaluateEqualityCondition()

	/**
	 * Evaluate a `booking.field > numeric` or `< numeric` expression.
	 *
	 * @param string $condition Trimmed expression string.
	 * @param array<mixed> $booking Booking data.
	 *
	 * @return bool|null The outcome, or null when not a numeric comparison.
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookings-notification-triggers/tasks.md#task-4
	 */
	private function evaluateNumericCondition(string $condition, array $booking): bool|null {
		// Pattern: booking.field > numeric.
		if (preg_match('/^booking\.(\w+)\s*>\s*(\d+(?:\.\d+)?)\s*$/', $condition, $m) === 1) {
			return (float)($booking[$m[1]] ?? 0) > (float)$m[2];
		}

		// Pattern: booking.field < numeric.
		if (preg_match('/^booking\.(\w+)\s*<\s*(\d+(?:\.\d+)?)\s*$/', $condition, $m) === 1) {
			return (float)($booking[$m[1]] ?? 0) < (float)$m[2];
		}

		return null;
	}//end evaluateNumericCondition()

	/**
	 * Check whether a recipient has opted out of notifications.
	 *
	 * Queries the NotificationOptOut schema in OpenRegister. When the object
	 * service is unavailable, returns false (fail-open per REQ-BNT-009).
	 *
	 * @param string $recipient Recipient address (email, phone, chat ID).
	 * @param string $triggerType Trigger event type (created|changed|cancelled|reminder).
	 *
	 * @return bool True if the recipient should NOT receive a notification.
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookings-notification-triggers/tasks.md#task-13
	 */
	public function isOptedOut(string $recipient, string $triggerType): bool {
		try {
			$registerSlug = $this->appConfig->getValueString(AppIdentity::APP_ID, 'register', 'shillinq');
			if ($registerSlug === '') {
				$registerSlug = 'shillinq';
			}

			$results = $this->objectService
				->setRegister($registerSlug)
				->setSchema('NotificationOptOut')
				->findAll(['filters' => ['recipient' => $recipient], 'limit' => 1]);

			if (empty($results) === true) {
				return false;
			}

			$optOut = $results[0];

			// Global opt-out overrides trigger-specific check.
			if (($optOut['globalOptOut'] ?? false) === true) {
				return true;
			}

			$optedOutTypes = ($optOut['optedOutTriggerTypes'] ?? []);
			return in_array(needle: $triggerType, haystack: $optedOutTypes, strict: true);
		} catch (\Throwable $e) {
			$this->logger->warning(
				'Shillinq: opt-out check failed, defaulting to not opted-out',
				['exception' => $e->getMessage()]
			);
			return false;
		}//end try

	}//end isOptedOut()

	/**
	 * Check whether sending another notification for this booking/organizer would
	 * exceed the configured rate limits.
	 *
	 * Counts NotificationDelivery records in the relevant windows:
	 * - Per booking per calendar hour (UTC)
	 * - Per organizer per calendar day (UTC)
	 *
	 * @param string $bookingId UUID of the booking.
	 * @param string $organizerId User ID of the organizer.
	 * @param int $rateLimitPerBooking Max notifications per booking per hour.
	 * @param int $rateLimitPerOrganizer Max notifications per organizer per day.
	 *
	 * @return bool True if rate-limited (should NOT send).
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookings-notification-triggers/tasks.md#task-9
	 */
	public function isRateLimited(
		string $bookingId,
		string $organizerId,
		int $rateLimitPerBooking = self::DEFAULT_RATE_LIMIT_BOOKING_HOURLY,
		int $rateLimitPerOrganizer = self::DEFAULT_RATE_LIMIT_ORGANIZER_DAILY,
	): bool {
		return $this->exceedsRateLimit(
			limit: new NotificationRateLimit(
				bookingId: $bookingId,
				organizerId: $organizerId,
				perBooking: $rateLimitPerBooking,
				perOrganizer: $rateLimitPerOrganizer
			)
		);

	}//end isRateLimited()

	/**
	 * Whether a booking's hourly or an organizer's daily send limit is reached.
	 *
	 * @param NotificationRateLimit $limit The booking, organizer and their limits.
	 *
	 * @return bool True if rate-limited (should NOT send).
	 */
	private function exceedsRateLimit(NotificationRateLimit $limit): bool {
		if ($limit->bookingId === '' && $limit->organizerId === '') {
			return false;
		}

		try {
			return $this->limitReached(limit: $limit);
		} catch (\Throwable $e) {
			$this->logger->warning(
				'Shillinq: rate-limit check failed, defaulting to not limited',
				['exception' => $e->getMessage()]
			);
			return false;
		}//end try

	}//end exceedsRateLimit()

	/**
	 * Check the per-booking hourly limit, then the per-organizer daily limit.
	 *
	 * @param NotificationRateLimit $limit The booking, organizer and their limits.
	 *
	 * @return bool
	 */
	private function limitReached(NotificationRateLimit $limit): bool {
		$registerSlug = $this->notificationRegister();
		return $this->bookingHourFull(limit: $limit, registerSlug: $registerSlug)
			|| $this->organizerDayFull(limit: $limit, registerSlug: $registerSlug);
	}//end limitReached()

	/**
	 * Check the per-booking hourly limit.
	 *
	 * @param NotificationRateLimit $limit The booking and its limit.
	 * @param string $registerSlug The register holding NotificationDelivery.
	 *
	 * @return bool
	 */
	private function bookingHourFull(NotificationRateLimit $limit, string $registerSlug): bool {
		if ($limit->bookingId === '') {
			return false;
		}

		$hourStart = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d\TH:00:00\Z');
		$bookingHit = $this->recentDeliveries(registerSlug: $registerSlug, query: $limit->bookingQuery(since: $hourStart));

		return count($bookingHit) >= $limit->perBooking;
	}//end bookingHourFull()

	/**
	 * Check the per-organizer daily limit.
	 *
	 * @param NotificationRateLimit $limit The organizer and its limit.
	 * @param string $registerSlug The register holding NotificationDelivery.
	 *
	 * @return bool
	 */
	private function organizerDayFull(NotificationRateLimit $limit, string $registerSlug): bool {
		if ($limit->organizerId === '') {
			return false;
		}

		$dayStart = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d\T00:00:00\Z');
		$organizerHit = $this->recentDeliveries(registerSlug: $registerSlug, query: $limit->organizerQuery(since: $dayStart));

		return count($organizerHit) >= $limit->perOrganizer;
	}//end organizerDayFull()

	/**
	 * Query NotificationDelivery rows.
	 *
	 * @param string $registerSlug The register holding NotificationDelivery.
	 * @param array<string,mixed> $query The findAll query.
	 *
	 * @return array<mixed>
	 */
	private function recentDeliveries(string $registerSlug, array $query): array {
		return $this->objectService
			->setRegister($registerSlug)
			->setSchema('NotificationDelivery')
			->findAll($query);
	}//end recentDeliveries()

	/**
	 * The configured register slug, 'shillinq' when unset.
	 *
	 * @return string
	 */
	private function notificationRegister(): string {
		$registerSlug = $this->appConfig->getValueString(AppIdentity::APP_ID, 'register', 'shillinq');
		if ($registerSlug === '') {
			$registerSlug = 'shillinq';
		}

		return $registerSlug;
	}//end notificationRegister()

	/**
	 * Check whether a duplicate notification was recently sent to prevent double-sends.
	 *
	 * A duplicate is defined as the same (bookingId, recipient, triggerType) within
	 * the configured deduplication window (default 5 minutes) per REQ-BNT-006.
	 *
	 * @param string $bookingId UUID of the booking.
	 * @param string $recipient Recipient address.
	 * @param string $triggerType Trigger event type.
	 * @param int $windowMinutes Deduplication window in minutes.
	 *
	 * @return bool True if a duplicate send was detected.
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookings-notification-triggers/tasks.md#task-9
	 */
	public function isDuplicate(
		string $bookingId,
		string $recipient,
		string $triggerType,
		int $windowMinutes = self::DEFAULT_DEDUP_WINDOW_MINUTES,
	): bool {
		return $this->wasRecentlySent(
			key: new NotificationDedupKey(
				bookingId: $bookingId,
				recipient: $recipient,
				triggerType: $triggerType,
				windowMinutes: $windowMinutes
			)
		);

	}//end isDuplicate()

	/**
	 * Whether the same notification was sent within the window.
	 *
	 * @param NotificationDedupKey $key The booking, recipient, trigger type and window.
	 *
	 * @return bool True if a duplicate send was detected.
	 */
	private function wasRecentlySent(NotificationDedupKey $key): bool {
		try {
			return $this->hasRecentSend(key: $key);
		} catch (\Throwable $e) {
			$this->logger->warning(
				'Shillinq: deduplication check failed, defaulting to not duplicate',
				['exception' => $e->getMessage()]
			);
			return false;
		}//end try

	}//end wasRecentlySent()

	/**
	 * Query one matching NotificationDelivery within the window.
	 *
	 * @param NotificationDedupKey $key The booking, recipient, trigger type and window.
	 *
	 * @return bool
	 */
	private function hasRecentSend(NotificationDedupKey $key): bool {
		$registerSlug = $this->notificationRegister();
		$windowStart = (new DateTimeImmutable(
			'-' . $key->windowMinutes . ' minutes',
			new DateTimeZone('UTC')
		))->format('c');

		$existing = $this->recentDeliveries(registerSlug: $registerSlug, query: $key->query(since: $windowStart));
		return empty($existing) === false;
	}//end hasRecentSend()

	/**
	 * Send a notification via openconnector's channel adapter API.
	 *
	 * Makes an HTTP POST to /openconnector/api/notifications/send. Returns null
	 * on success (HTTP 2xx), else the reason it failed (adapter unavailable,
	 * network timeout, non-2xx response) per REQ-BNT-004.
	 *
	 * @param string $channel Delivery channel: email|sms|chat.
	 * @param string $recipient Recipient address.
	 * @param string $subject Rendered notification subject.
	 * @param string $body Rendered notification body.
	 * @param string $templateId UUID of the template used.
	 *
	 * @return string|null Null on successful dispatch, else why it failed.
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookings-notification-triggers/tasks.md#task-5
	 */
	public function sendViaOpenconnector(
		string $channel,
		string $recipient,
		string $subject,
		string $body,
		string $templateId,
	): ?string {
		$notification = new OpenconnectorNotification(
			channel: $channel,
			recipient: $recipient,
			subject: $subject,
			body: $body,
			templateId: $templateId
		);
		return $this->openconnectorFailure(notification: $notification);

	}//end sendViaOpenconnector()

	/**
	 * Post a notification to openconnector and say why it failed.
	 *
	 * @param OpenconnectorNotification $notification The rendered notification on one channel.
	 *
	 * @return string|null Null on HTTP 2xx, else the error or the status openconnector answered.
	 */
	private function openconnectorFailure(OpenconnectorNotification $notification): ?string {
		try {
			$statusCode = $this->openconnectorStatus(notification: $notification);
			if ($statusCode >= 200 && $statusCode < 300) {
				return null;
			}

			return 'The ' . $notification->channel . ' adapter answered HTTP ' . $statusCode;
		} catch (\Throwable $e) {
			$this->logger->warning(
				'Shillinq: openconnector send failed',
				['channel' => $notification->channel, 'exception' => $e->getMessage()]
			);
			return $e->getMessage();
		}//end try

	}//end openconnectorFailure()

	/**
	 * Make the HTTP POST to openconnector's send endpoint and return its status code.
	 *
	 * @param OpenconnectorNotification $notification The rendered notification on one channel.
	 *
	 * @return int
	 */
	private function openconnectorStatus(OpenconnectorNotification $notification): int {
		$clientService = $this->container->get('OCP\Http\Client\IClientService');
		$client = $clientService->newClient();

		$response = $client->post(
			url: self::OPENCONNECTOR_ENDPOINT,
			options: [
				'json' => $notification->payload(),
				'timeout' => 10,
			]
		);

		return $response->getStatusCode();
	}//end openconnectorStatus()

	/**
	 * Load active notification triggers for the given event type.
	 *
	 * Returns both global triggers (bookingId == null) and booking-specific
	 * triggers that match the provided bookingId.
	 *
	 * @param string $eventType Booking event type.
	 * @param string|null $bookingId Optional UUID of the specific booking.
	 *
	 * @return array<mixed> Active trigger objects.
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookings-notification-triggers/tasks.md#task-6
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) $bookingId is accepted
	 *     and documented above as filtering "booking-specific triggers that
	 *     match", but the query below only filters on eventType+active —
	 *     flagged during issue #506 as a possible gap between docblock and
	 *     implementation, not confirmed as intentional. Left unchanged here
	 *     (style/quality pass only); worth a follow-up look.
	 */
	private function loadActiveTriggers(string $eventType, ?string $bookingId): array {
		try {
			$registerSlug = $this->appConfig->getValueString(AppIdentity::APP_ID, 'register', 'shillinq');
			if ($registerSlug === '') {
				$registerSlug = 'shillinq';
			}

			return $this->objectService
				->setRegister($registerSlug)
				->setSchema('BookingNotificationTrigger')
				->findAll(
					[
						'filters' => [
							'eventType' => $eventType,
							'active' => true,
						],
						'limit' => 100,
					]
				);
		} catch (\Throwable $e) {
			$this->logger->error(
				'Shillinq: failed to load notification triggers',
				['exception' => $e->getMessage()]
			);
			return [];
		}//end try

	}//end loadActiveTriggers()

	/**
	 * Load a notification template by trigger ID or fall back to event type default.
	 *
	 * @param string $triggerId UUID of the trigger's preferred template.
	 * @param string $eventType Booking event type (fallback lookup).
	 *
	 * @return array<mixed> Template object, or empty array if none found.
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookings-notification-triggers/tasks.md#task-3
	 */
	private function loadTemplate(string $triggerId, string $eventType): array {
		try {
			$registerSlug = $this->appConfig->getValueString(AppIdentity::APP_ID, 'register', 'shillinq');
			if ($registerSlug === '') {
				$registerSlug = 'shillinq';
			}

			$template = $this->findTemplateById(registerSlug: $registerSlug, triggerId: $triggerId);
			if ($template !== null) {
				return $template;
			}

			return $this->findDefaultTemplate(registerSlug: $registerSlug, eventType: $eventType);
		} catch (\Throwable $e) {
			$this->logger->warning(
				'Shillinq: failed to load notification template',
				['exception' => $e->getMessage()]
			);
			return [];
		}//end try

	}//end loadTemplate()

	/**
	 * Load the trigger's preferred template, or null when there is none.
	 *
	 * @param string $registerSlug The register slug.
	 * @param string $triggerId UUID of the trigger's preferred template ('' for none).
	 *
	 * @return array<mixed>|null The template, or null.
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookings-notification-triggers/tasks.md#task-3
	 */
	private function findTemplateById(string $registerSlug, string $triggerId): array|null {
		if ($triggerId !== '') {
			// ADR-022: use the real ObjectService API (find/findAll);
			// findObject()/findObjects() do not exist on OpenRegister's ObjectService.
			$template = ObjectIdentifier::findScoped(
				scoped: $this->objectService->setRegister($registerSlug)->setSchema('BookingNotificationTemplate'),
				id: $triggerId
			);
			if ($template !== null) {
				return $template->jsonSerialize();
			}
		}

		return null;
	}//end findTemplateById()

	/**
	 * Fallback: find the active template matching the event type.
	 *
	 * @param string $registerSlug The register slug.
	 * @param string $eventType Booking event type.
	 *
	 * @return array<mixed> Template object, or empty array if none found.
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookings-notification-triggers/tasks.md#task-3
	 */
	private function findDefaultTemplate(string $registerSlug, string $eventType): array {
		$results = $this->objectService
			->setRegister($registerSlug)
			->setSchema('BookingNotificationTemplate')
			->findAll(
				[
					'filters' => [
						'trigger' => $eventType,
						'active' => true,
					],
					'limit' => 1,
				]
			);

		$first = ($results[0] ?? []);
		if ($first instanceof \OCA\OpenRegister\Db\ObjectEntity) {
			return $first->jsonSerialize();
		}

		return $first;
	}//end findDefaultTemplate()

	/**
	 * Resolve a recipient's contact address from the booking payload.
	 *
	 * @param string $role Recipient role: customer|organizer|admin_group.
	 * @param array<mixed> $booking Booking payload.
	 *
	 * @return string Email, phone, or chat address; empty string if unresolvable.
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookings-notification-triggers/tasks.md#task-4
	 */
	private function resolveRecipientAddress(string $role, array $booking): string {
		return match ($role) {
			'customer' => (string)($booking['guestEmail'] ?? ''),
			'organizer' => (string)($booking['organizerEmail'] ?? ''),
			'admin_group' => (string)($booking['adminEmail'] ?? ''),
			default => '',
		};

	}//end resolveRecipientAddress()

	/**
	 * Build the Twig variable context from booking and recipient data.
	 *
	 * Returns a flat key=>value map where keys are dot-notation variable names
	 * (e.g. "booking.guestName", "recipient.email", "system.appName").
	 *
	 * @param array<mixed> $booking Booking payload.
	 * @param array<mixed> $recipient Recipient data.
	 *
	 * @return array<string,string>
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookings-notification-triggers/tasks.md#task-3
	 */
	private function buildTemplateContext(array $booking, array $recipient): array {
		$context = [];

		foreach ($booking as $key => $value) {
			$context['booking.' . $key] = (string)($value ?? '');
		}

		foreach ($recipient as $key => $value) {
			if (is_string(value: $value) === true || is_numeric(value: $value) === true) {
				$context['recipient.' . $key] = (string)$value;
			}
		}

		$context['system.appName'] = 'Bookings';

		return $context;
	}//end buildTemplateContext()

	/**
	 * Substitute {{ variable }} and {{ variable | date('format') }} placeholders.
	 *
	 * Missing variables are replaced with empty string (REQ-BNT-002).
	 *
	 * @param string $text Template text with {{ }} placeholders.
	 * @param array<string,string> $context Key=>value variable map.
	 *
	 * @return string Rendered text.
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookings-notification-triggers/tasks.md#task-3
	 */
	private function substituteVariables(string $text, array $context): string {
		// Handle {{ variable | date('format') }} filter.
		$text = preg_replace_callback(
			pattern: '/\{\{\s*([\w.]+)\s*\|\s*date\([\'"](.+?)[\'"]\)\s*\}\}/',
			callback: function (array $m) use ($context): string {
				$raw = ($context[$m[1]] ?? '');
				if ($raw === '') {
					return '';
				}

				try {
					return (new DateTimeImmutable($raw))->format($m[2]);
				} catch (\Throwable) {
					return $raw;
				}
			},
			subject: $text
		) ?? $text;

		// Handle plain {{ variable }}.
		$text = preg_replace_callback(
			pattern: '/\{\{\s*([\w.]+)\s*\}\}/',
			callback: static function (array $m) use ($context): string {
				return ($context[$m[1]] ?? '');
			},
			subject: $text
		) ?? $text;

		return $text;
	}//end substituteVariables()
}//end class
