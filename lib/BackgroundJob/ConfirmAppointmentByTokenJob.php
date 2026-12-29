<?php

/**
 * Confirm Appointment By Token Job.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Confirms an appointment whose emailed token names no issuing user (a
 * token issued before tokens recorded their issuer, or one nobody stands
 * behind). The confirmation endpoint validated the token and queued this
 * job; the job runs the declared `confirmViaToken` transition as the
 * system, off the request path (ADR-099 rule 9), then redeems the token.
 * A token that is no longer the appointment's active one (redeemed by an
 * earlier run, revoked by a resend, expired) is left alone.
 *
 * @category Cron
 * @package  OCA\Shillinq\BackgroundJob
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

namespace OCA\Shillinq\BackgroundJob;

use OCA\Shillinq\Kernel\Contracts\ConfirmationTokenServiceInterface;
use OCA\Shillinq\Kernel\Contracts\ObjectTransitionRunnerInterface;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\QueuedJob;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Run one queued token confirmation as the system.
 *
 * @spec openspec/changes/archive/2026-06-14-bookings-confirm-flow/tasks.md#task-10
 */
class ConfirmAppointmentByTokenJob extends QueuedJob {

	/**
	 * Construct the job.
	 *
	 * @param ITimeFactory                      $time        Time factory for the job runner.
	 * @param ConfirmationTokenServiceInterface $tokens      Token lookup and redemption.
	 * @param ObjectTransitionRunnerInterface   $transitions Runs the declared confirm transition.
	 * @param LoggerInterface                   $logger      Logger.
	 */
	public function __construct(
		ITimeFactory $time,
		private readonly ConfirmationTokenServiceInterface $tokens,
		private readonly ObjectTransitionRunnerInterface $transitions,
		private readonly LoggerInterface $logger,
	) {
		parent::__construct(time: $time);

	}//end __construct()

	/**
	 * Confirm the appointment when the queued token is still its active one.
	 *
	 * @param mixed $argument `{appointmentUuid, appointmentId, tokenId, confirmedAt}`.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookings-confirm-flow/tasks.md#task-10
	 */
	protected function run($argument): void {
		$job = [];
		if (is_array($argument) === true) {
			$job = $argument;
		}

		$appointmentId = (string)($job['appointmentId'] ?? '');
		$token = $this->tokens->findActiveTokenForAppointment($appointmentId);
		if ($token === null || (string)($token['tokenId'] ?? '') !== (string)($job['tokenId'] ?? '')) {
			$this->logger->info(
				'ConfirmAppointmentByTokenJob: token no longer active, nothing confirmed',
				['appointmentId' => $appointmentId]
			);
			return;
		}

		try {
			$this->transitions->runAsSystem(
				objectId: (string)($job['appointmentUuid'] ?? ''),
				action: 'confirmViaToken',
				data: [
					'confirmedAt' => (string)($job['confirmedAt'] ?? ''),
					'confirmationTokenId' => (string)$token['tokenId'],
				],
			);
		} catch (Throwable $e) {
			$this->logger->warning(
				'ConfirmAppointmentByTokenJob: confirm transition refused',
				['appointmentId' => $appointmentId, 'exception' => $e->getMessage()]
			);
			return;
		}

		$this->tokens->markRedeemed($token);

	}//end run()
}//end class
