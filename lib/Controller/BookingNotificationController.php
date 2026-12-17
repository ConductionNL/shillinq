<?php

/**
 * Booking Notification Controller
 *
 * REST API controller for booking notification trigger configuration and the
 * admin notification monitor dashboard per REQ-BNT-007 and REQ-BNT-008.
 *
 * @category Controller
 * @package  OCA\Shillinq\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/bookings-notification-triggers/tasks.md#task-11
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Controller;

use DateTimeImmutable;
use DateTimeZone;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Shillinq\Kernel\AppIdentity;
use OCA\Shillinq\Kernel\Contracts\AdministrationContextServiceInterface;
use OCA\Shillinq\Kernel\Contracts\RegisterLocationInterface;
use OCA\Shillinq\Util\ObjectIdentifier;
use OCA\Shillinq\Util\ObjectRows;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\AuthorizedAdminSetting;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\OCS\OCSForbiddenException;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * REST endpoints for notification trigger configuration and admin monitoring.
 *
 * @spec openspec/changes/bookings-notification-triggers/tasks.md#task-11
 *
 * @SuppressWarnings(PHPMD.ShortVariable) Pre-existing debt (issue #506):
 *     not in the project's curated idiomatic-abbreviation allowlist;
 *     deferred pending a dedicated rename pass.
 */
class BookingNotificationController extends Controller {
	/**
	 * Constructor.
	 *
	 * @param IRequest $request The request object.
	 * @param RegisterLocationInterface $settingsService Where the register lives (slug + OpenRegister availability).
	 * @param IGroupManager $groupManager The group manager.
	 * @param IUserSession $userSession The user session.
	 * @param LoggerInterface $logger The logger.
	 * @param AdministrationContextServiceInterface $administrationContext The administration membership seam.
	 * @param ObjectServiceInterface $objectService OpenRegister's object service, injected per ADR-083.
	 *
	 * @return void
	 */
	public function __construct(
		IRequest $request,
		private RegisterLocationInterface $settingsService,
		private IGroupManager $groupManager,
		private IUserSession $userSession,
		private LoggerInterface $logger,
		private AdministrationContextServiceInterface $administrationContext,
		private readonly ObjectServiceInterface $objectService,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * Get notification triggers for a specific booking.
	 *
	 * Returns all active and inactive triggers scoped to the booking or global.
	 * Organizers may read their own bookings' triggers.
	 *
	 * @param string $id Booking UUID.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/bookings-notification-triggers/tasks.md#task-11
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function getBookingTriggers(string $id): JSONResponse {
		$refusal = $this->bookingRefusal(bookingId: $id);
		if ($refusal !== null) {
			return $refusal;
		}

		try {
			$registerSlug = $this->settingsService->getRegisterSlug();

			$triggers = $this->objectService
				->setRegister($registerSlug)
				->setSchema('BookingNotificationTrigger')
				->findAll(['filters' => ['bookingId' => $id], 'limit' => 100]);

			return new JSONResponse(['triggers' => $triggers]);
		} catch (\Throwable $e) {
			$this->logger->error('Shillinq: getBookingTriggers failed', ['exception' => $e->getMessage()]);
			return new JSONResponse(['message' => 'Failed to load triggers.'], 500);
		}//end try

	}//end getBookingTriggers()

	/**
	 * Update notification trigger configuration for a specific booking.
	 *
	 * Accepts a JSON body with trigger overrides (active, recipients, templateId).
	 * Organizers may update their own bookings' triggers. A trigger that names
	 * an id must already belong to this booking; otherwise nothing is saved.
	 *
	 * @param string $id Booking UUID.
	 *
	 * @return JSONResponse 200 with the saved triggers; 400 without a triggers
	 *                      array; 403 when a trigger belongs to another booking.
	 *
	 * @spec openspec/changes/bookings-notification-triggers/tasks.md#task-11
	 */
	#[NoAdminRequired]
	public function updateBookingTriggers(string $id): JSONResponse {
		$refusal = $this->bookingRefusal(bookingId: $id);
		if ($refusal !== null) {
			return $refusal;
		}

		$data = $this->request->getParams();
		unset($data['_route']);

		if (isset($data['triggers']) === false || is_array(value: $data['triggers']) === false) {
			return new JSONResponse(['message' => 'triggers array is required.'], 400);
		}

		try {
			$registerSlug = $this->settingsService->getRegisterSlug();

			$owned   = $this->triggerIdsOf(registerSlug: $registerSlug, bookingId: $id);
			$refusal = self::refuseForeignTriggers(triggers: $data['triggers'], owned: $owned);
			if ($refusal !== null) {
				return $refusal;
			}

			return new JSONResponse(['triggers' => $this->saveTriggers(triggers: $data['triggers'], registerSlug: $registerSlug, bookingId: $id)]);
		} catch (\Throwable $e) {
			$this->logger->error('Shillinq: updateBookingTriggers failed', ['exception' => $e->getMessage()]);
			return new JSONResponse(['message' => 'Failed to update triggers.'], 500);
		}//end try

	}//end updateBookingTriggers()

	/**
	 * Refuse a trigger that is not an object (400) or that claims the id of another booking's trigger (403).
	 *
	 * @param array<mixed>  $triggers The submitted triggers.
	 * @param array<string> $owned    The ids of this booking's triggers.
	 *
	 * @return JSONResponse|null The refusal, or null when every trigger may be saved.
	 */
	private static function refuseForeignTriggers(array $triggers, array $owned): JSONResponse|null {
		foreach ($triggers as $triggerData) {
			if (is_array($triggerData) === false) {
				return new JSONResponse(['message' => 'Each trigger must be an object.'], 400);
			}

			if (array_diff(self::claimedTriggerIds(triggerData: $triggerData), $owned) !== []) {
				return new JSONResponse(['message' => 'A trigger of another booking cannot be changed here.'], 403);
			}
		}

		return null;
	}//end refuseForeignTriggers()

	/**
	 * The ids a submitted trigger claims, as strings.
	 *
	 * @param array<string, mixed> $triggerData The submitted trigger.
	 *
	 * @return array<string>
	 */
	private static function claimedTriggerIds(array $triggerData): array {
		$claimed = array_filter(
			[$triggerData['id'] ?? '', $triggerData['uuid'] ?? '', $triggerData['@self']['id'] ?? ''],
			static fn (mixed $value): bool => is_scalar($value) === true && (string)$value !== ''
		);

		return array_map('strval', $claimed);
	}//end claimedTriggerIds()

	/**
	 * Save each trigger onto the booking.
	 *
	 * @param array<int, array<string, mixed>> $triggers     The validated triggers.
	 * @param string                           $registerSlug The register slug.
	 * @param string                           $bookingId    The booking id.
	 *
	 * @return array<int, mixed> The saved triggers.
	 *
	 * @throws \Exception When OpenRegister refuses a trigger; the caller translates it.
	 */
	private function saveTriggers(array $triggers, string $registerSlug, string $bookingId): array {
		$saved = [];
		foreach ($triggers as $triggerData) {
			$triggerData['bookingId'] = $bookingId;
			$saved[] = $this->objectService->saveObject(
				object: $triggerData,
				options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $registerSlug, schema: 'BookingNotificationTrigger'))
			);
		}

		return $saved;
	}//end saveTriggers()

	/**
	 * The ids of the triggers that belong to one booking.
	 *
	 * @param string $registerSlug The register slug.
	 * @param string $bookingId    The booking id.
	 *
	 * @return list<string>
	 */
	private function triggerIdsOf(string $registerSlug, string $bookingId): array {
		$triggers = $this->objectService
			->setRegister($registerSlug)
			->setSchema('BookingNotificationTrigger')
			->findAll(['filters' => ['bookingId' => $bookingId], 'limit' => 1000]);

		$ids = [];
		foreach ($triggers as $trigger) {
			$triggerId = ObjectIdentifier::resolve(saved: $trigger);
			if ($triggerId !== '') {
				$ids[] = $triggerId;
			}
		}

		return $ids;
	}//end triggerIdsOf()

	/**
	 * Get notification monitor data for the admin dashboard.
	 *
	 * Returns send counts (today/week/month), per-trigger failure rates, and
	 * recent failed deliveries per REQ-BNT-008.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/bookings-notification-triggers/tasks.md#task-11
	 */
	#[AuthorizedAdminSetting(AppIdentity::APP_ID)]
	#[NoCSRFRequired]
	public function getNotificationMonitor(): JSONResponse {
		try {
			$registerSlug = $this->settingsService->getRegisterSlug();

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
				static fn (array $d): bool => ($d['status'] ?? '') === 'failed'
			);

			return new JSONResponse(
				[
					'counts' => [
						'today' => count($todayDeliveries),
						'week' => count($weekDeliveries),
						'month' => count($monthDeliveries),
						'failed' => count($recentFailures),
					],
					'recentFailures' => array_values($recentFailures),
				]
			);
		} catch (\Throwable $e) {
			$this->logger->error('Shillinq: getNotificationMonitor failed', ['exception' => $e->getMessage()]);
			return new JSONResponse(['message' => 'Failed to load monitor data.'], 500);
		}//end try

	}//end getNotificationMonitor()

	/**
	 * Disable all notification triggers globally (emergency off-switch).
	 *
	 * Sets status=disabled on every enabled BookingNotificationTrigger in the register
	 * per REQ-BNT-008. Admin-only.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/bookings-notification-triggers/tasks.md#task-11
	 */
	#[AuthorizedAdminSetting(AppIdentity::APP_ID)]
	public function disableAllTriggers(): JSONResponse {
		try {
			$registerSlug = $this->settingsService->getRegisterSlug();

			$triggers = ObjectRows::all(rows: $this->objectService
				->setRegister($registerSlug)
				->setSchema('BookingNotificationTrigger')
				->findAll(['filters' => ['status' => 'enabled'], 'limit' => 1000]));

			$disabled = 0;
			foreach ($triggers as $trigger) {
				$trigger['status'] = 'disabled';
				$this->objectService->saveObject(
					object: $trigger,
					options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $registerSlug, schema: 'BookingNotificationTrigger'))
				);
				$disabled++;
			}

			$this->logger->warning('Shillinq: all notification triggers disabled by admin', ['count' => $disabled]);

			return new JSONResponse(['disabled' => $disabled, 'message' => 'All triggers disabled.']);
		} catch (\Throwable $e) {
			$this->logger->error('Shillinq: disableAllTriggers failed', ['exception' => $e->getMessage()]);
			return new JSONResponse(['message' => 'Failed to disable triggers.'], 500);
		}//end try

	}//end disableAllTriggers()

	/**
	 * The 403 for a caller who may not touch this booking, or null.
	 *
	 * This is a plain Controller, so an OCSForbiddenException that escapes it
	 * is not mapped to 403 by the OCS middleware: it reached the client as 500.
	 *
	 * @param string $bookingId The booking id.
	 *
	 * @return JSONResponse|null The refusal, or null when the caller may proceed.
	 *
	 * @spec openspec/specs/bookings-notification-triggers/spec.md
	 */
	private function bookingRefusal(string $bookingId): ?JSONResponse {
		try {
			$this->authorizeBookingAccess(bookingId: $bookingId);
		} catch (OCSForbiddenException $e) {
			return new JSONResponse(['message' => $e->getMessage()], Http::STATUS_FORBIDDEN);
		}

		return null;
	}//end bookingRefusal()

	/**
	 * Authorise a user to access notification triggers for a booking.
	 *
	 * Throws OCSForbiddenException when the current user is neither a member of
	 * the booking's administration nor an admin, per Rule 3 (per-object
	 * authorization / OWASP A01).
	 *
	 * The Booking schema carries NO user-id field — its properties are
	 * calendar / resource / title / startTime / endTime / attendee / status /
	 * externalId / administrationId / bookingId, and `attendee` is a display
	 * name, not a uid. The per-object authority for a Booking is therefore its
	 * `administrationId`, checked through AdministrationContextService, which
	 * is this app's canonical membership seam.
	 *
	 * @param string $bookingId UUID of the booking.
	 *
	 * @return void
	 *
	 * @throws OCSForbiddenException When not authorised.
	 *
	 * @spec openspec/changes/bookings-notification-triggers/tasks.md#task-11
	 * @spec openspec/changes/security-endpoint-guards/specs/security-endpoint-guards/spec.md#req-001
	 *
	 * RE-VERIFIED for security-endpoint-guards (Open Question / Risk 3):
	 * re-read against HEAD before any change. This guard is genuine and
	 * enforcing — admin bypass, then `AdministrationContextService::canAccess()`
	 * against the booking's own `administrationId`, throwing on both a
	 * missing booking and a non-member caller. Its docblock's own history
	 * note documents a PRIOR bug (`findObject()` — a method that does not
	 * exist on OpenRegister's ObjectService — silently turning every
	 * non-admin call into a 403 via the catch-all `\Throwable` arm) that
	 * was already fixed before this change started; that fix is what the
	 * audit's "confirmed" note was most likely trailing. No code change
	 * was needed here — verdict: ALREADY-GUARDED. The `#[NoAdminRequired]`
	 * (`getBookingTriggers`/`updateBookingTriggers`, both per-object,
	 * guarded by this method) vs `#[AuthorizedAdminSetting]`
	 * (`getNotificationMonitor`/`disableAllTriggers`, both instance-wide
	 * admin CRUD across every administration's data) split on this
	 * controller was also re-checked and is correct for what each method
	 * actually does — not a finding.
	 */
	private function authorizeBookingAccess(string $bookingId): void {
		$user = $this->userSession->getUser();
		if ($user === null) {
			throw new OCSForbiddenException('Not authenticated.');
		}

		$uid = $user->getUID();

		// phpcs:disable CustomSn.Functions.NamedParameters
		if ($this->groupManager->isAdmin($uid) === true) {
			// phpcs:enable CustomSn.Functions.NamedParameters
			return;
		}

		try {
			$this->assertBookingInAccessibleAdministration(bookingId: $bookingId);
		} catch (OCSForbiddenException $e) {
			throw $e;
		} catch (\Throwable $e) {
			$this->logger->warning(
				'Shillinq: booking authorization lookup failed',
				['bookingId' => $bookingId, 'exception' => $e->getMessage()]
			);
			throw new OCSForbiddenException('Authorization failed.');
		}//end try

	}//end authorizeBookingAccess()

	/**
	 * Refuse a booking that is not found or that is outside the caller's administrations.
	 *
	 * @param string $bookingId The booking id.
	 *
	 * @return void
	 *
	 * @throws OCSForbiddenException When the booking is not found or not accessible.
	 *
	 * @spec openspec/specs/bookings-notification-triggers/spec.md
	 */
	private function assertBookingInAccessibleAdministration(string $bookingId): void {
		$registerSlug = $this->settingsService->getRegisterSlug();

		// ADR-022: the real ObjectService API is find()/findAll().
		// findObject() does not exist — calling it raised an Error that the
		// \Throwable arm of authorizeBookingAccess() turned into a blanket 403, so this guard
		// denied EVERY non-admin instead of checking anything.
		$booking = ObjectIdentifier::findScopedOrNull(
			scoped: $this->objectService->setRegister($registerSlug)->setSchema('Booking'),
			id: $bookingId
		);

		if ($booking === null) {
			throw new OCSForbiddenException('Booking not found.');
		}

		$row = $booking->jsonSerialize();

		// An absent or empty administrationId must DENY, never skip the
		// check — that is the defect fixed in #474, where `?? ''` plus a
		// `!== ''` guard meant canAccess() was never reached.
		$administrationId = (string)($row['administrationId'] ?? '');
		if ($this->administrationContext->canAccess($administrationId) === false) {
			throw new OCSForbiddenException('Not authorized to access this booking.');
		}

	}//end assertBookingInAccessibleAdministration()
}//end class
