<?php

/**
 * Publish outcomes of the pipelinq customer bridge.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * What a timeline publish answers and logs, split out of the adapter.
 *
 * @category Service
 * @package  OCA\Shillinq\Service\Pipelinq
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-06-14-bookings-pipelinq-customer-bridge-03-contact-read/tasks.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service\Pipelinq;

use OCA\Shillinq\Kernel\AppIdentity;
use OCA\Shillinq\Kernel\Exception\PipelinqTransportException;
use OCA\Shillinq\Kernel\Model\TimelineEventDto;
use OCA\Shillinq\Kernel\Model\TimelinePublishOutcome;
use Psr\Log\LoggerInterface;

/**
 * What a timeline publish answers and logs, split out of the adapter.
 *
 * @spec openspec/changes/archive/2026-06-14-bookings-pipelinq-customer-bridge-03-contact-read/tasks.md
 */
class PipelinqPublishOutcomes {
	/**
	 * Constructor.
	 *
	 * @param LoggerInterface                   $logger  PSR logger.
	 * @param CustomerBridgeMetricsService|null $metrics Optional metrics aggregator.
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
		private readonly ?CustomerBridgeMetricsService $metrics = null,
	) {
	}//end __construct()

	/**
	 * Log and count a successful publish.
	 *
	 * @param TimelineEventDto $event The published event.
	 *
	 * @return TimelinePublishOutcome
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookings-pipelinq-customer-bridge-08-lifecycle-events/tasks.md
	 */
	public function recordPublishSuccess(TimelineEventDto $event): TimelinePublishOutcome {
		$this->logger->info(
			'pipelinq timeline publish succeeded',
			$this->timelineLogContext(event: $event)
		);
		$this->metrics?->recordTimelinePublishSuccess();

		return TimelinePublishOutcome::Success;

	}//end recordPublishSuccess()

	/**
	 * Log a failed publish and classify it as auth-rejected or transient.
	 *
	 * @param TimelineEventDto           $event The event that failed to publish.
	 * @param PipelinqTransportException $error The publish failure.
	 * @param string                     $breakerState The circuit breaker's state.
	 *
	 * @return TimelinePublishOutcome
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookings-pipelinq-customer-bridge-08-lifecycle-events/tasks.md
	 */
	public function publishFailureOutcome(TimelineEventDto $event, PipelinqTransportException $error, string $breakerState): TimelinePublishOutcome {
		// 401 is a permanent failure — the configured token is
		// invalid / revoked. Log ERROR with the *config key* (not
		// the token value, ADR-005) so an operator can rotate the
		// secret. Slice 08's spec REQ also requires no retry; the
		// listener honours that by NOT enqueueing on AuthRejected.
		if ($error->statusCode() === 401) {
			return $this->rejectInvalidToken(event: $event);
		}

		$this->logger->warning(
			'pipelinq timeline publish failed',
			[
				...$this->timelineLogContext(event: $event),
				'status' => $error->statusCode(),
				'breaker' => $breakerState,
				'reason' => $this->publishFailureReason(error: $error),
			]
		);
		return TimelinePublishOutcome::Transient;

	}//end publishFailureOutcome()

	/**
	 * Log a 401 publish at ERROR, naming the config key and never the token.
	 *
	 * @param TimelineEventDto $event The event that was refused.
	 *
	 * @return TimelinePublishOutcome
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookings-pipelinq-customer-bridge-08-lifecycle-events/tasks.md
	 */
	public function rejectInvalidToken(TimelineEventDto $event): TimelinePublishOutcome {
		$this->logger->error(
			'Invalid pipelinq API token; check config',
			array_merge(
				$this->timelineLogContext(event: $event),
				[
					'configKey' => PipelinqContactAdapter::CONFIG_KEY_BEARER,
					'status' => 401,
				]
			)
		);
		return TimelinePublishOutcome::AuthRejected;

	}//end rejectInvalidToken()

	/**
	 * The failure reason logged for a transient publish failure.
	 *
	 * @param PipelinqTransportException $error The publish failure.
	 *
	 * @return string 'breaker_open' or 'transport'.
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookings-pipelinq-customer-bridge-08-lifecycle-events/tasks.md
	 */
	public function publishFailureReason(PipelinqTransportException $error): string {
		if ($error->isCircuitOpen() === true) {
			return 'breaker_open';
		}

		return 'transport';

	}//end publishFailureReason()

	/**
	 * Log context naming a timeline event: app, type, externalId, contactId.
	 *
	 * @param TimelineEventDto $event The event.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookings-pipelinq-customer-bridge-08-lifecycle-events/tasks.md
	 */
	public function timelineLogContext(TimelineEventDto $event): array {
		return [
			'app' => AppIdentity::APP_ID,
			'type' => $event->type(),
			'externalId' => $event->externalId(),
			'contactId' => $event->contactId(),
		];

	}//end timelineLogContext()
}//end class
