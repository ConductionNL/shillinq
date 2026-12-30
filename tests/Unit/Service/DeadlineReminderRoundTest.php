<?php

/**
 * Unit tests for DeadlineReminderRound.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use DateTimeImmutable;
use OCA\Shillinq\Service\DeadlineReminderRound;
use OCP\IConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * One user's reminder round: the stored sent-map, day counting and persisting.
 */
#[CoversClass(\OCA\Shillinq\Service\DeadlineReminderRound::class)]
final class DeadlineReminderRoundTest extends TestCase {

	/**
	 * Days until a due date count from today; an unparseable date is null.
	 *
	 * @return void
	 */
	public function testDaysUntilCountsCalendarDaysAndRejectsGarbage(): void {
		$round = new DeadlineReminderRound($this->createMock(IConfig::class), $this->createMock(LoggerInterface::class));
		$round->today = new DateTimeImmutable('2026-12-09T15:30:00Z');

		self::assertSame(3, $round->daysUntil('2026-12-12'));
		self::assertSame(-2, $round->daysUntil('2026-12-07T23:59:00Z'));
		self::assertNull($round->daysUntil('not a date'));

	}//end testDaysUntilCountsCalendarDaysAndRejectsGarbage()

	/**
	 * A stored value that is not a JSON object loads as an empty map.
	 *
	 * @return void
	 */
	public function testACorruptStoredMapLoadsEmpty(): void {
		$config = $this->createMock(IConfig::class);
		$config->expects($this->once())->method('getUserValue')->with('anna', 'shillinq', 'deadline_reminders_sent', '')->willReturn('"just a string"');
		$round = new DeadlineReminderRound($config, $this->createMock(LoggerInterface::class));
		$round->userId = 'anna';
		$round->sent = ['stale' => '2026-01-01'];

		$round->loadSentMap();

		self::assertSame([], $round->sent);

	}//end testACorruptStoredMapLoadsEmpty()

	/**
	 * Pruning a reminder whose deadline is gone saves the map; a failing save is logged, not thrown.
	 *
	 * @return void
	 */
	public function testAFailingSaveIsLoggedNotThrown(): void {
		$config = $this->createMock(IConfig::class);
		$config->expects($this->once())->method('setUserValue')
			->with('anna', 'shillinq', 'deadline_reminders_sent', '{"kept":"2026-12-01"}')
			->willThrowException(new \RuntimeException('db locked'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('debug')->with(
			'ComplianceDeadlineCalendarService: failed to persist sent-reminder map',
			['userId' => 'anna', 'exception' => 'db locked']
		);
		$round = new DeadlineReminderRound($config, $logger);
		$round->userId = 'anna';
		$round->sent = ['kept' => '2026-12-01', 'gone' => '2026-11-01'];
		$round->openIds = ['kept' => true];

		$round->pruneAndSave();

		self::assertSame(['kept' => '2026-12-01'], $round->sent);
		self::assertTrue($round->dirty);

	}//end testAFailingSaveIsLoggedNotThrown()

	/**
	 * A stored map keeps only string id => string date pairs; an empty value loads empty.
	 *
	 * @return void
	 */
	public function testAStoredMapKeepsOnlyStringPairs(): void {
		$config = $this->createMock(IConfig::class);
		$config->method('getUserValue')->willReturnOnConsecutiveCalls('{"d-1":"2026-12-01","d-2":7,"0":"2026-12-02"}', '');
		$round = new DeadlineReminderRound($config, $this->createMock(LoggerInterface::class));
		$round->userId = 'anna';

		$round->loadSentMap();
		self::assertSame(['d-1' => '2026-12-01'], $round->sent);

		$round->loadSentMap();
		self::assertSame([], $round->sent);

	}//end testAStoredMapKeepsOnlyStringPairs()
}
