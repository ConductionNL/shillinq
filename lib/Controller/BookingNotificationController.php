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
 * @spec openspec/changes/archive/2026-06-14-bookings-notification-triggers/tasks.md#task-11
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Controller;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Shillinq\Kernel\AppIdentity;
use OCA\Shillinq\Kernel\Contracts\RegisterLocationInterface;
use OCA\Shillinq\Service\BookingAccessGuard;
use OCA\Shillinq\Service\NotificationDeliveryCounts;
use OCA\Shillinq\Util\ObjectIdentifier;
use OCA\Shillinq\Util\ObjectRows;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\AuthorizedAdminSetting;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use Psr\Log\LoggerInterface;

/**
 * REST endpoints for notification trigger configuration and admin monitoring.
 *
 * @spec openspec/changes/archive/2026-06-14-bookings-notification-triggers/tasks.md#task-11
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
	 * @param BookingAccessGuard $accessGuard Who may touch the triggers of a booking.
	 * @param LoggerInterface $logger The logger.
	 * @param ObjectServiceInterface $objectService OpenRegister's object service, injected per ADR-083.
	 *
	 * @return void
	 */
	public function __construct(
		IRequest $request,
		private RegisterLocationInterface $settingsService,
		private BookingAccessGuard $accessGuard,
		private LoggerInterface $logger,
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
	 * @spec openspec/changes/archive/2026-06-14-bookings-notification-triggers/tasks.md#task-11
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function getBookingTriggers(string $id): JSONResponse {
		$refusal = $this->accessGuard->bookingRefusal(bookingId: $id);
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
	 * @spec openspec/changes/archive/2026-06-14-bookings-notification-triggers/tasks.md#task-11
	 */
	#[NoAdminRequired]
	public function updateBookingTriggers(string $id): JSONResponse {
		$refusal = $this->accessGuard->bookingRefusal(bookingId: $id);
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
	 * @spec openspec/changes/archive/2026-06-14-bookings-notification-triggers/tasks.md#task-11
	 */
	#[AuthorizedAdminSetting(AppIdentity::APP_ID)]
	#[NoCSRFRequired]
	public function getNotificationMonitor(): JSONResponse {
		try {
			$registerSlug = $this->settingsService->getRegisterSlug();

			$counts = (new NotificationDeliveryCounts(objectService: $this->objectService))->read(registerSlug: $registerSlug);

			return new JSONResponse($counts);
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
	 * @spec openspec/changes/archive/2026-06-14-bookings-notification-triggers/tasks.md#task-11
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

}//end class
