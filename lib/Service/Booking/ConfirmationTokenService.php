<?php

/**
 * Confirmation Token Service.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Encapsulates the lifecycle of ConfirmationToken records: creation on
 * appointment.create (REQ-BCF-001), revoke + reissue on customer resend
 * (REQ-BCF-006), validate-and-redeem on confirmation (REQ-BCF-004), and
 * dispatch of the confirmation email + ICS attachment through
 * openconnector (REQ-BCF-003).
 *
 * All persistence flows through OpenRegister via the runtime container:
 *
 *   $this->container->get('OCA\\OpenRegister\\Service\\ObjectService')
 *       ->setRegister(<slug>)->setSchema('ConfirmationToken')
 *       ->saveObject(...) | ->findAll(...) | ->updateObject(...);
 *
 * — the real OR API surface (find / findAll / saveObject / createObject
 * / updateObject / deleteObject); no invented `createFromArray` /
 * `deleteFromId` (cf. reference_or-objectservice-api).
 *
 * @category Service
 * @package  OCA\Shillinq\Service\Booking
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/bookings-confirm-flow/tasks.md#task-11
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service\Booking;

use DateTimeZone;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Shillinq\Kernel\Contracts\ConfirmationTokenServiceInterface;
use OCA\Shillinq\Service\IcsService;
use OCA\Shillinq\Service\RegisterLocation;
use OCA\Shillinq\Util\TokenValidator;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IURLGenerator;
use OCP\Mail\IMailer;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Confirmation token lifecycle and confirmation-email dispatcher.
 *
 * The service deliberately avoids any direct SMTP. Per ADR-022 + design D4
 * email delivery is routed through OpenConnector's email channel which the
 * service looks up lazily from the container — when openconnector is not
 * installed (dev / smoke), the service logs the prepared payload and
 * returns success so the rest of the flow remains exercisable.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 *
 * @spec openspec/changes/bookings-confirm-flow/tasks.md#task-11
 */
class ConfirmationTokenService implements ConfirmationTokenServiceInterface {

	/**
	 * Default confirmation deadline: 48 hours after appointment creation
	 * (design.md D6 "48–72 hours is typical").
	 */
	public const DEFAULT_DEADLINE_SECONDS = (48 * 60 * 60);

	/**
	 * Construct the service with DI dependencies.
	 *
	 * @param ContainerInterface $container DI container for lazy OR /
	 *                                      openconnector resolution.
	 * @param RegisterLocation $settings Where the register lives (slug + OpenRegister availability).
	 *                                  OR availability).
	 * @param IcsService $ics ICS generator for the email
	 *                        attachment.
	 * @param ITimeFactory $time Server clock (test-friendly).
	 * @param IURLGenerator $urls Absolute URL builder for the web
	 *                            confirmation portal.
	 * @param LoggerInterface $logger Logger for fail-soft diagnostics.
	 * @param IMailer $mailer Nextcloud's mailer, which sends the confirmation request.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly RegisterLocation $settings,
		private readonly IcsService $ics,
		private readonly ITimeFactory $time,
		private readonly IURLGenerator $urls,
		private readonly LoggerInterface $logger,
		private readonly IMailer $mailer,
	) {
	}//end __construct()

	/**
	 * Issue a fresh token for an appointment.
	 *
	 * @param string $appointmentId Appointment business-key.
	 * @param string $createdBy Actor that triggered creation ('system',
	 *                          admin or customer id).
	 *
	 * @return array{tokenId:string,plaintext:string,record:array<string,mixed>}
	 *                                                                           The new record (as OR returned it) and the plaintext token —
	 *                                                                           the plaintext MUST be discarded immediately after dispatch
	 *                                                                           and is NEVER persisted alongside the hash.
	 */
	public function issueToken(string $appointmentId, string $createdBy = 'system'): array {
		$now = $this->nowIso();
		$plaintext = TokenValidator::generate();
		$hash = TokenValidator::hash($plaintext);
		$tokenId = $this->buildTokenId();

		$payload = [
			'tokenId' => $tokenId,
			'appointmentId' => $appointmentId,
			'tokenString' => $hash,
			'expiresAt' => TokenValidator::expiresAtFor($now),
			'status' => 'active',
			'createdAt' => $now,
			'createdBy' => $createdBy,
		];

		$record = $this->saveToken(token: $payload);
		return [
			'tokenId' => $tokenId,
			'plaintext' => $plaintext,
			'record' => $record,
		];

	}//end issueToken()

	/**
	 * Generate a token + persist it + send the confirmation email. Used by
	 * appointment.create flow (REQ-BCF-001/003).
	 *
	 * @param array<string, mixed> $appointment Appointment record (must
	 *                                          contain `appointmentId`,
	 *                                          `startTime`, `endTime`;
	 *                                          `customerId`, `serviceName`,
	 *                                          `customerEmail` optional).
	 * @param array<string, mixed> $customer Customer descriptor — at
	 *                                       minimum `id` and `email`.
	 *                                       Optional `userId`, `name`.
	 * @param string $issuedBy The user the token is issued for: the
	 *                         confirmation runs on that user's behalf.
	 *                         'system' when nobody stands behind it.
	 *
	 * @return array{tokenId:string,sent:bool} Outcome — `sent` is FALSE
	 *                                         when openconnector is unavailable (email is logged for
	 *                                         operator review).
	 *
	 * @spec openspec/changes/bookings-confirm-flow/tasks.md#task-10
	 */
	public function issueAndSend(array $appointment, array $customer, string $issuedBy = 'system'): array {
		$appointmentId = (string)($appointment['appointmentId'] ?? '');
		if ($appointmentId === '') {
			return [
				'tokenId' => '',
				'sent' => false,
			];
		}

		$issued = $this->issueToken(appointmentId: $appointmentId, createdBy: $issuedBy);
		$confirmUrl = $this->buildConfirmUrl(appointmentId: $appointmentId, plaintext: $issued['plaintext']);
		$context = [
			'serviceName' => (string)($appointment['serviceName'] ?? 'Appointment'),
			'location' => (string)($appointment['location'] ?? ''),
			'organizerEmail' => (string)($appointment['organizerEmail'] ?? ''),
		];

		$ics = $this->ics->generateIcs(
			appointment: $appointment,
			customer: $customer,
			confirmUrl: $confirmUrl,
			context: $context,
		);
		$sent = $this->dispatchEmail(
			booking: ['customer' => $customer, 'appointment' => $appointment],
			delivery: ['confirmUrl' => $confirmUrl, 'ics' => $ics],
		);
		$this->recordRequest(appointment: $appointment, sent: $sent);

		return [
			'tokenId' => $issued['tokenId'],
			'sent' => $sent,
		];

	}//end issueAndSend()

	/**
	 * Validate a presented (plaintext) token against the active token for
	 * the given appointment without mutating any state.
	 *
	 * @param string $appointmentId Appointment id.
	 * @param string $plaintext Plaintext token from the URL / portal.
	 *
	 * @return array{ok:bool,reason:string,token?:array<string,mixed>} Status — `ok`
	 *                                                                 TRUE iff the token verifies, is active and not expired. `reason`
	 *                                                                 encodes the failure mode for the controller to map onto an HTTP
	 *                                                                 status (REQ-BCF-004 scenarios).
	 */
	public function validate(string $appointmentId, string $plaintext): array {
		if ($appointmentId === '' || $plaintext === '') {
			return [
				'ok' => false,
				'reason' => 'invalid_input',
			];
		}

		$token = $this->findActiveTokenForAppointment(appointmentId: $appointmentId);
		if ($token === null) {
			return [
				'ok' => false,
				'reason' => 'not_found',
			];
		}

		$reason = $this->tokenVerdict(token: $token, plaintext: $plaintext);

		return [
			'ok' => ($reason === 'ok'),
			'reason' => $reason,
			'token' => $token,
		];

	}//end validate()

	/**
	 * Why the active token does not accept the presented plaintext, or `ok` when it does.
	 *
	 * @param array<string,mixed> $token     The appointment's active token.
	 * @param string              $plaintext Plaintext token from the URL / portal.
	 *
	 * @return string One of `already_redeemed`, `revoked`, `expired`, `invalid` or `ok`.
	 */
	private function tokenVerdict(array $token, string $plaintext): string {
		$status = (string)($token['status'] ?? '');
		if ($status === 'redeemed') {
			return 'already_redeemed';
		}

		if ($status === 'revoked') {
			return 'revoked';
		}

		if ($this->isExpiredToken(token: $token) === true) {
			return 'expired';
		}

		if (TokenValidator::verify($plaintext, (string)($token['tokenString'] ?? '')) === false) {
			return 'invalid';
		}

		return 'ok';
	}//end tokenVerdict()

	/**
	 * Whether the token is marked expired or has passed its expiry time.
	 *
	 * @param array<string,mixed> $token The token record.
	 *
	 * @return bool True when expired.
	 */
	private function isExpiredToken(array $token): bool {
		$status = (string)($token['status'] ?? '');
		return $status === 'expired'
			|| TokenValidator::isExpired((string)($token['expiresAt'] ?? ''), $this->nowIso()) === true;
	}//end isExpiredToken()

	/**
	 * Mark the given token as redeemed.
	 *
	 * @param array<string, mixed> $token OR record for the token to redeem.
	 *
	 * @return array<string, mixed> The updated record.
	 */
	public function markRedeemed(array $token): array {
		$now = $this->nowIso();
		$token['status'] = 'redeemed';
		$token['redeemedAt'] = $now;
		return $this->saveToken(token: $token);
	}//end markRedeemed()

	/**
	 * Revoke the active token for an appointment (REQ-BCF-006). Returns the
	 * record or NULL if no active token exists.
	 *
	 * @param string $appointmentId Appointment id.
	 *
	 * @return array<string, mixed>|null The updated record, or NULL.
	 */
	public function revokeActiveForAppointment(string $appointmentId): ?array {
		$token = $this->findActiveTokenForAppointment(appointmentId: $appointmentId);
		if ($token === null) {
			return null;
		}

		$token['status'] = 'revoked';
		return $this->saveToken(token: $token);
	}//end revokeActiveForAppointment()

	/**
	 * Resend the confirmation email — revoke current token, issue a new one
	 * + dispatch (REQ-BCF-006).
	 *
	 * @param array<string, mixed> $appointment Appointment record.
	 * @param array<string, mixed> $customer Customer descriptor.
	 * @param string $actor User id that triggered resend
	 *                      (the customer or an admin).
	 *
	 * @return array{tokenId:string,sent:bool} Outcome — same shape as
	 *                                         {@see ConfirmationTokenService::issueAndSend()}.
	 */
	public function resend(array $appointment, array $customer, string $actor = 'system'): array {
		$appointmentId = (string)($appointment['appointmentId'] ?? '');
		if ($appointmentId === '') {
			return [
				'tokenId' => '',
				'sent' => false,
			];
		}

		$this->revokeActiveForAppointment(appointmentId: $appointmentId);
		$issued = $this->issueToken(appointmentId: $appointmentId, createdBy: $actor);
		$confirmUrl = $this->buildConfirmUrl(appointmentId: $appointmentId, plaintext: $issued['plaintext']);
		$context = [
			'serviceName' => (string)($appointment['serviceName'] ?? 'Appointment'),
			'location' => (string)($appointment['location'] ?? ''),
			'organizerEmail' => (string)($appointment['organizerEmail'] ?? ''),
		];

		$ics = $this->ics->generateIcs(
			appointment: $appointment,
			customer: $customer,
			confirmUrl: $confirmUrl,
			context: $context,
		);
		$sent = $this->dispatchEmail(
			booking: ['customer' => $customer, 'appointment' => $appointment],
			delivery: ['confirmUrl' => $confirmUrl, 'ics' => $ics],
		);
		$this->recordRequest(appointment: $appointment, sent: $sent);

		return [
			'tokenId' => $issued['tokenId'],
			'sent' => $sent,
		];

	}//end resend()

	/**
	 * Build the absolute web-portal URL pre-loaded with a plaintext token.
	 *
	 * @param string $appointmentId Appointment id (path segment).
	 * @param string $plaintext Plaintext token to embed as ?token=...
	 *
	 * @return string Absolute URL.
	 */
	public function buildConfirmUrl(string $appointmentId, string $plaintext): string {
		$relative = $this->urls->linkToRoute('shillinq.dashboard.page')
			. 'confirm/' . rawurlencode($appointmentId) . '?token=' . rawurlencode($plaintext);
		return $this->urls->getAbsoluteURL($relative);
	}//end buildConfirmUrl()

	/**
	 * Locate the active ConfirmationToken for an appointment (REQ-BCF-006
	 * picks the first active row when more than one exists).
	 *
	 * @param string $appointmentId Appointment id.
	 *
	 * @return array<string, mixed>|null OR record (flat array) or NULL.
	 */
	public function findActiveTokenForAppointment(string $appointmentId): ?array {
		if ($this->settings->isOpenRegisterAvailable() === false) {
			return null;
		}

		try {
			$objectService = $this->container->get('OCA\\OpenRegister\\Service\\ObjectService');
			$records = $objectService
				->setRegister($this->settings->getRegisterSlug())
				->setSchema('ConfirmationToken')
				->findAll(
					config: [
						'filters' => [
							'appointmentId' => $appointmentId,
							'status' => 'active',
						],
						'limit' => 5,
					],
					// Tokens are server-issued and redeemed by anonymous customers holding the link.
					_rbac: false,
				);
		} catch (Throwable $e) {
			$this->logger->error(
				'ConfirmationTokenService: lookup failed',
				['exception' => $e->getMessage(), 'appointmentId' => $appointmentId]
			);
			return null;
		}//end try

		foreach ($records as $record) {
			return $this->toArray(object: $record);
		}

		return null;
	}//end findActiveTokenForAppointment()

	/**
	 * Persist a token record via OR's saveObject contract.
	 *
	 * @param array<string, mixed> $token Token payload (with or without `id`).
	 *
	 * @return array<string, mixed> The saved record (flat array).
	 */
	private function saveToken(array $token): array {
		if ($this->settings->isOpenRegisterAvailable() === false) {
			// Dev fallback: return the payload unchanged so callers can keep
			// exercising the flow when OR is not wired up (smoke / unit).
			return $token;
		}

		try {
			$objectService = $this->container->get('OCA\\OpenRegister\\Service\\ObjectService');
			$saved = $objectService->saveObject(
				object: $token,
				options: new ObjectSaveOptions(target: new ObjectFindTarget(
						register: $this->settings->getRegisterSlug(),
						schema: 'ConfirmationToken'
					)),
				_rbac: false
			);
			return $this->toArray(object: $saved);
		} catch (Throwable $e) {
			$this->logger->error(
				'ConfirmationTokenService: save failed',
				['exception' => $e->getMessage(), 'tokenId' => (string)($token['tokenId'] ?? '')]
			);
			return $token;
		}

	}//end saveToken()

	/**
	 * Record on the appointment whether the confirmation request reached the
	 * mail server, so a failed send shows and can be resent (REQ-BCF-013).
	 *
	 * Only a stored appointment (one with an id) is written. Best-effort: a
	 * failed write is logged, because the request itself was already tried.
	 *
	 * @param array<string, mixed> $appointment The appointment as stored.
	 * @param bool                 $sent        Whether the mailer accepted the request.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-24-bookings-messages-and-embedding/specs/bookings-confirm-flow/spec.md#requirement-the-confirmation-request-reaches-the-customer-by-email-req-bcf-013
	 */
	private function recordRequest(array $appointment, bool $sent): void {
		$id = (string)($appointment['id'] ?? ($appointment['uuid'] ?? ''));
		if ($id === '' || $this->settings->isOpenRegisterAvailable() === false) {
			return;
		}

		$status = 'failed';
		if ($sent === true) {
			$status = 'sent';
		}

		$appointment['confirmationRequestStatus'] = $status;
		$appointment['confirmationRequestAt'] = $this->nowIso();
		$this->saveRequestStatus(appointment: $appointment);

	}//end recordRequest()

	/**
	 * Save the appointment with its request status, logging a failed write.
	 *
	 * @param array<string, mixed> $appointment The appointment with its request status.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-24-bookings-messages-and-embedding/specs/bookings-confirm-flow/spec.md#requirement-the-confirmation-request-reaches-the-customer-by-email-req-bcf-013
	 */
	private function saveRequestStatus(array $appointment): void {
		try {
			$this->container->get('OCA\\OpenRegister\\Service\\ObjectService')->saveObject(
				object: $appointment,
				options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $this->settings->getRegisterSlug(), schema: 'Appointment')),
				_rbac: false
			);
		} catch (Throwable $e) {
			$this->logger->error(
				'ConfirmationTokenService: the send could not be recorded on the appointment',
				['appointmentId' => (string)($appointment['appointmentId'] ?? ''), 'exception' => $e->getMessage()]
			);
		}
	}//end saveRequestStatus()

	/**
	 * Send the confirmation request through Nextcloud's mailer: the confirm
	 * link in the body and the appointment as an ICS attachment.
	 *
	 * Best-effort: a failure is logged, never thrown, because the token
	 * already exists and the customer or an operator can ask for a resend.
	 *
	 * @param array{customer:array<string, mixed>,appointment:array<string, mixed>} $booking Customer descriptor and appointment record.
	 * @param array{confirmUrl:string,ics:string} $delivery Absolute web-portal URL and ICS payload (may be empty).
	 *
	 * @return bool TRUE when the mailer accepted the email, FALSE when nothing was sent.
	 *
	 * @spec openspec/changes/archive/2026-11-24-bookings-messages-and-embedding/tasks.md#task-1.1
	 */
	private function dispatchEmail(array $booking, array $delivery): bool {
		$customer = $booking['customer'];
		$appointment = $booking['appointment'];
		$confirmUrl = $delivery['confirmUrl'];
		$ics = $delivery['ics'];
		$email = (string)($customer['email'] ?? '');
		$appointmentId = (string)($appointment['appointmentId'] ?? '');
		if ($email === '') {
			$this->logger->warning(
				'ConfirmationTokenService: no customer email; skipping dispatch.',
				['appointmentId' => $appointmentId]
			);
			return false;
		}

		$subject = $this->requestSubject(appointment: $appointment);

		try {
			$message = $this->mailer->createMessage();
			$message->setTo([$email => (string)($customer['name'] ?? $email)]);
			$message->setSubject($subject);
			$message->setPlainBody($this->requestBody(customer: $customer, appointment: $appointment, confirmUrl: $confirmUrl));
			if ($ics !== '') {
				$message->attach($this->mailer->createAttachment($ics, 'appointment.ics', 'text/calendar; charset=utf-8'));
			}

			$failed = $this->mailer->send($message);
		} catch (Throwable $e) {
			$this->logger->error(
				'ConfirmationTokenService: the confirmation request could not be sent',
				['appointmentId' => $appointmentId, 'exception' => $e->getMessage()]
			);
			return false;
		}

		if ($failed !== []) {
			$this->logger->warning(
				'ConfirmationTokenService: the mail server refused the confirmation request',
				['appointmentId' => $appointmentId]
			);
			return false;
		}

		return true;
	}//end dispatchEmail()

	/**
	 * The subject line of the confirmation request.
	 *
	 * @param array<string, mixed> $appointment Appointment record.
	 *
	 * @return string The subject.
	 *
	 * @spec openspec/changes/archive/2026-11-24-bookings-messages-and-embedding/tasks.md#task-1.1
	 */
	private function requestSubject(array $appointment): string {
		$serviceName = (string)($appointment['serviceName'] ?? '');
		$startTime = (string)($appointment['startTime'] ?? '');
		if ($serviceName === '') {
			$serviceName = 'your appointment';
		}

		return 'Confirmation needed: ' . $serviceName . ' on ' . $startTime;
	}//end requestSubject()

	/**
	 * The plain-text body of the confirmation request.
	 *
	 * @param array<string, mixed> $customer Customer descriptor.
	 * @param array<string, mixed> $appointment Appointment record.
	 * @param string $confirmUrl Absolute web-portal URL.
	 *
	 * @return string The body.
	 */
	private function requestBody(array $customer, array $appointment, string $confirmUrl): string {
		$greeting = 'Hello,';
		$name = (string)($customer['name'] ?? '');
		if ($name !== '') {
			$greeting = 'Hello ' . $name . ',';
		}

		$lines = [
			$greeting,
			'',
			'Please confirm your appointment:',
			'Service: ' . (string)($appointment['serviceName'] ?? ''),
			'When: ' . (string)($appointment['startTime'] ?? ''),
		];
		$location = (string)($appointment['location'] ?? '');
		if ($location !== '') {
			$lines[] = 'Where: ' . $location;
		}

		$lines[] = '';
		$lines[] = 'Confirm here: ' . $confirmUrl;
		$lines[] = '';
		$lines[] = 'The attached calendar file adds the appointment to your calendar.';

		return implode("\n", $lines);
	}//end requestBody()

	/**
	 * Generate a sortable token id (tok-YYYYMMDDHHMMSS-rrrr).
	 *
	 * @return string Token id.
	 */
	private function buildTokenId(): string {
		return 'tok-' . gmdate('YmdHis') . '-' . bin2hex(random_bytes(2));
	}//end buildTokenId()

	/**
	 * Current server time as ISO 8601 UTC.
	 *
	 * @return string ISO 8601 UTC ("...Z").
	 */
	private function nowIso(): string {
		return $this->time->getDateTime()
			->setTimezone(new DateTimeZone('UTC'))
			->format('Y-m-d\TH:i:s\Z');

	}//end nowIso()

	/**
	 * Normalise an OR record (Entity, array, or JSON-serialisable) into a
	 * flat array.
	 *
	 * @param mixed $object OR ObjectService payload.
	 *
	 * @return array<string, mixed>
	 */
	private function toArray(mixed $object): array {
		if (is_array($object) === true) {
			return $object;
		}

		if (is_object($object) === true) {
			if (method_exists($object, 'jsonSerialize') === true) {
				$serialised = $object->jsonSerialize();
				if (is_array($serialised) === true) {
					return $serialised;
				}
			}

			if (method_exists($object, 'getObject') === true) {
				$inner = $object->getObject();
				if (is_array($inner) === true) {
					return $inner;
				}
			}

			return (array)$object;
		}

		return [];
	}//end toArray()
}//end class
