<?php

/**
 * Unit tests for DeadlineCalendarEvents' stale sweep: which search results
 * are app-owned, live events and so are cancelled.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/compliance-deadline-calendar/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\Shillinq\Service\DeadlineCalendarEvents;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * The stale sweep over a searchable calendar.
 */
#[CoversClass(\OCA\Shillinq\Service\DeadlineCalendarEvents::class)]
final class DeadlineCalendarEventsSweepTest extends TestCase {

	/**
	 * Only app-owned, live events not desired are cancelled: a non-record
	 * result, a foreign UID and an all-cancelled event are left alone; an
	 * event with a non-record object counts as live.
	 *
	 * @return void
	 */
	public function testOnlyLiveAppEventsNotDesiredAreCancelled(): void {
		$calendar = new SweepCalendar(
			[
				'garbage',
				['uid' => 'birthday:jan'],
				['uid' => 'contract:c-done', 'objects' => [['STATUS' => ['CANCELLED']]]],
				['uid' => 'contract:c-live', 'objects' => ['not-a-record']],
				['uid' => 'btw-filing:vr-1'],
				['uid' => 'contract:c-live'],
			]
		);
		$events = new DeadlineCalendarEvents(logger: new NullLogger());

		$removed = $events->cancelUndesired(calendar: $calendar, desired: ['btw-filing:vr-1' => []]);

		self::assertSame(1, $removed);
		self::assertSame(['shillinq-contract-c-live.ics'], array_keys($calendar->written));
		$vevent = $calendar->written['shillinq-contract-c-live.ics'];
		self::assertStringContainsString('CATEGORIES:contract', $vevent);
		self::assertStringContainsString('STATUS:CANCELLED', $vevent);
		self::assertSame(5, $calendar->searches, 'the UID search and one search per category');

	}//end testOnlyLiveAppEventsNotDesiredAreCancelled()

	/**
	 * A calendar that cannot search, or whose search fails, sweeps nothing;
	 * the failure is logged.
	 *
	 * @return void
	 */
	public function testACalendarThatCannotSearchSweepsNothing(): void {
		$events = new DeadlineCalendarEvents(logger: new NullLogger());
		self::assertSame(0, $events->cancelUndesired(calendar: new \stdClass(), desired: []));

		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::once())->method('debug')->with(
			'ComplianceDeadlineCalendarService: calendar search unavailable — skipping stale sweep',
			['exception' => 'search offline']
		);
		$failing = new SweepCalendar([['uid' => 'contract:c-live']], new RuntimeException('search offline'));

		self::assertSame(0, (new DeadlineCalendarEvents(logger: $logger))->cancelUndesired(calendar: $failing, desired: []));
		self::assertSame([], $failing->written);

	}//end testACalendarThatCannotSearchSweepsNothing()
}//end class

/**
 * A calendar that answers the UID search with fixed results and records writes.
 */
final class SweepCalendar {

	/**
	 * Written events by name.
	 *
	 * @var array<string,string>
	 */
	public array $written = [];

	/**
	 * Searches made.
	 *
	 * @var int
	 */
	public int $searches = 0;

	/**
	 * Construct the calendar.
	 *
	 * @param array<int,mixed>       $results What the UID search finds.
	 * @param RuntimeException|null $failure What search() throws, if anything.
	 */
	public function __construct(private readonly array $results, private readonly ?RuntimeException $failure = null) {
	}//end __construct()

	/**
	 * Search: the results for the UID search, nothing per category.
	 *
	 * @param string             $pattern    The pattern.
	 * @param array<int,string>  $properties The properties.
	 * @param array<string,mixed> $options   The options.
	 *
	 * @return array<int,mixed>
	 */
	public function search(string $pattern, array $properties, array $options): array {
		if ($this->failure !== null) {
			throw $this->failure;
		}

		$this->searches++;
		if ($properties === ['UID']) {
			return $this->results;
		}

		return [];
	}//end search()

	/**
	 * Record a write.
	 *
	 * @param string $name   The object name.
	 * @param string $vevent The payload.
	 *
	 * @return void
	 */
	public function createFromString(string $name, string $vevent): void {
		$this->written[$name] = $vevent;
	}//end createFromString()
}//end class
