<?php

/**
 * PipelinqPublishOutcomesTest — how a timeline publish result is logged and classified.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service\Pipelinq
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/bookings-pipelinq-customer-bridge-03-contact-read/tasks.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service\Pipelinq;

use DateTimeImmutable;
use DateTimeZone;
use OCA\Shillinq\Kernel\Exception\PipelinqTransportException;
use OCA\Shillinq\Kernel\Model\TimelineEventDto;
use OCA\Shillinq\Kernel\Model\TimelinePublishOutcome;
use OCA\Shillinq\Service\Pipelinq\PipelinqContactAdapter;
use OCA\Shillinq\Service\Pipelinq\PipelinqPublishOutcomes;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Covers OCA\Shillinq\Service\Pipelinq\PipelinqPublishOutcomes.
 */
final class PipelinqPublishOutcomesTest extends TestCase {

	private function event(): TimelineEventDto {
		return new TimelineEventDto(
			type: TimelineEventDto::TYPE_BOOKING_CREATED,
			externalId: 'booking-1',
			timestamp: new DateTimeImmutable('2026-06-06T12:34:56Z', new DateTimeZone('UTC')),
			contactId: 'contact-42',
			metadata: []
		);
	}

	public function testALogContextNamesTheEventButNotItsMetadata(): void {
		$outcomes = new PipelinqPublishOutcomes($this->createMock(LoggerInterface::class));

		$context = $outcomes->timelineLogContext($this->event());

		$this->assertSame(TimelineEventDto::TYPE_BOOKING_CREATED, $context['type']);
		$this->assertSame('booking-1', $context['externalId']);
		$this->assertSame('contact-42', $context['contactId']);
		$this->assertArrayNotHasKey('metadata', $context);
	}

	public function testASuccessIsLoggedAtInfoAndReportedAsSuccess(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('info')->with('pipelinq timeline publish succeeded', $this->arrayHasKey('externalId'));

		$this->assertSame(TimelinePublishOutcome::Success, (new PipelinqPublishOutcomes($logger))->recordPublishSuccess($this->event()));
	}

	public function testAnInvalidTokenIsLoggedAsAnErrorNamingTheConfigKeyAndIsAuthRejected(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with(
			'Invalid pipelinq API token; check config',
			$this->callback(
				static fn (array $context): bool => $context['configKey'] === PipelinqContactAdapter::CONFIG_KEY_BEARER
					&& $context['status'] === 401
					&& $context['externalId'] === 'booking-1'
			)
		);

		$this->assertSame(TimelinePublishOutcome::AuthRejected, (new PipelinqPublishOutcomes($logger))->rejectInvalidToken($this->event()));
	}

	public function testA401FailureIsAuthRejectedAndNotRetried(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('warning');
		$outcomes = new PipelinqPublishOutcomes($logger);

		$outcome = $outcomes->publishFailureOutcome($this->event(), new PipelinqTransportException('denied', 401), 'closed');

		$this->assertSame(TimelinePublishOutcome::AuthRejected, $outcome);
	}

	public function testAnyOtherFailureIsTransientAndLoggedWithStatusBreakerAndReason(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'pipelinq timeline publish failed',
			$this->callback(
				static fn (array $context): bool => $context['status'] === 503
					&& $context['breaker'] === 'half-open'
					&& $context['reason'] === 'transport'
			)
		);
		$outcomes = new PipelinqPublishOutcomes($logger);

		$outcome = $outcomes->publishFailureOutcome($this->event(), new PipelinqTransportException('unavailable', 503), 'half-open');

		$this->assertSame(TimelinePublishOutcome::Transient, $outcome);
	}

	public function testAFailureWhileTheBreakerIsOpenIsNamedBreakerOpen(): void {
		$outcomes = new PipelinqPublishOutcomes($this->createMock(LoggerInterface::class));

		$this->assertSame('breaker_open', $outcomes->publishFailureReason(new PipelinqTransportException('circuit breaker open', 0)));
		$this->assertSame('transport', $outcomes->publishFailureReason(new PipelinqTransportException('circuit breaker open', 503)));
		$this->assertSame('transport', $outcomes->publishFailureReason(new PipelinqTransportException('timeout', 0)));
	}
}
