<?php

/**
 * Booking Access Guard
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Who may touch the notification triggers of a booking: an admin, or a member of its administration.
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
 * @spec openspec/specs/bookings-notification-triggers/spec.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Shillinq\Kernel\Contracts\AdministrationContextServiceInterface;
use OCA\Shillinq\Kernel\Contracts\RegisterLocationInterface;
use OCA\Shillinq\Util\ObjectIdentifier;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\OCS\OCSForbiddenException;
use OCP\IGroupManager;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * Who may touch the notification triggers of a booking: an admin, or a member of its administration.
 *
 * @spec openspec/specs/bookings-notification-triggers/spec.md
 */
class BookingAccessGuard {
	/**
	 * Constructor.
	 *
	 * @param RegisterLocationInterface             $settingsService       Where the register lives.
	 * @param IGroupManager                         $groupManager          The group manager.
	 * @param IUserSession                          $userSession           The user session.
	 * @param LoggerInterface                       $logger                The logger.
	 * @param AdministrationContextServiceInterface $administrationContext The administration membership seam.
	 * @param ObjectServiceInterface                $objectService         OpenRegister's object service.
	 */
	public function __construct(
		private readonly RegisterLocationInterface $settingsService,
		private readonly IGroupManager $groupManager,
		private readonly IUserSession $userSession,
		private readonly LoggerInterface $logger,
		private readonly AdministrationContextServiceInterface $administrationContext,
		private readonly ObjectServiceInterface $objectService,
	) {
	}//end __construct()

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
	public function bookingRefusal(string $bookingId): ?JSONResponse {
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
