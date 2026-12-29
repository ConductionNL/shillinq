<?php

/**
 * Token Confirmation Runner.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Confirms the appointment of a validated confirmation token without ever
 * running as the system on the request path (ADR-099 rule 9). The token
 * records the user it was issued for (`createdBy`); the declared
 * `confirmViaToken` transition runs on that user's behalf through
 * OpenRegister's actor-bound transition, so its checks, guards and audit
 * entry see a real user and nothing is granted. A token that names no
 * issuer, or one whose user is gone, is confirmed by the queued
 * ConfirmAppointmentByTokenJob instead.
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
 * @spec openspec/changes/archive/2026-06-14-bookings-confirm-flow/tasks.md#task-10
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service\Booking;

use OCA\Shillinq\BackgroundJob\ConfirmAppointmentByTokenJob;
use OCA\Shillinq\Kernel\Contracts\ObjectTransitionRunnerInterface;
use OCA\Shillinq\Kernel\Contracts\TokenConfirmationRunnerInterface;
use OCP\BackgroundJob\IJobList;
use OCP\IUser;
use OCP\IUserManager;

/**
 * Confirm on behalf of the token's issuer, or queue it.
 *
 * @spec openspec/changes/archive/2026-06-14-bookings-confirm-flow/tasks.md#task-10
 */
class TokenConfirmationRunner implements TokenConfirmationRunnerInterface {

	/**
	 * Constructor.
	 *
	 * @param ObjectTransitionRunnerInterface $transitions Runs the declared confirm transition.
	 * @param IUserManager                    $users       Resolves the user a token was issued for.
	 * @param IJobList                        $jobs        Queues the confirmation of a token without an issuer.
	 */
	public function __construct(
		private readonly ObjectTransitionRunnerInterface $transitions,
		private readonly IUserManager $users,
		private readonly IJobList $jobs,
	) {
	}//end __construct()

	/**
	 * Confirm the appointment of a validated token: on behalf of the user the
	 * token was issued for, or, when it names none, through a queued job.
	 *
	 * @param array<string,mixed> $token           The validated token record.
	 * @param string              $appointmentId   The appointment's business id.
	 * @param string              $appointmentUuid The appointment's object uuid.
	 * @param string              $confirmedAt     The confirmation time (ISO 8601).
	 *
	 * @return array{queued: bool, saved: mixed} The saved appointment, or queued.
	 *
	 * @throws \Throwable Whatever the transition throws: a refused check or guard, a state it cannot leave.
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookings-confirm-flow/tasks.md#task-10
	 */
	public function confirm(array $token, string $appointmentId, string $appointmentUuid, string $confirmedAt): array {
		$tokenId = (string)($token['tokenId'] ?? '');
		$issuer = $this->issuerOf(token: $token);
		if ($issuer === null) {
			$this->jobs->add(
				ConfirmAppointmentByTokenJob::class,
				[
					'appointmentUuid' => $appointmentUuid,
					'appointmentId' => $appointmentId,
					'tokenId' => $tokenId,
					'confirmedAt' => $confirmedAt,
				]
			);
			return ['queued' => true, 'saved' => null];
		}

		$saved = $this->transitions->runOnBehalfOf(
			actor: $issuer,
			objectId: $appointmentUuid,
			action: 'confirmViaToken',
			data: [
				'confirmedAt' => $confirmedAt,
				'confirmationTokenId' => $tokenId,
			],
		);

		return ['queued' => false, 'saved' => $saved];
	}//end confirm()

	/**
	 * The user the token was issued for, or null when it names none or that
	 * user no longer exists.
	 *
	 * @param array<string,mixed> $token The token record.
	 *
	 * @return IUser|null The issuing user.
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookings-confirm-flow/tasks.md#task-10
	 */
	private function issuerOf(array $token): ?IUser {
		$issuer = trim((string)($token['createdBy'] ?? ''));
		if ($issuer === '' || $issuer === 'system') {
			return null;
		}

		return $this->users->get($issuer);
	}//end issuerOf()
}//end class
