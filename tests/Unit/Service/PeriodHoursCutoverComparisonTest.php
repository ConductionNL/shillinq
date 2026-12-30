<?php

/**
 * Unit tests for the period hours cutover comparison.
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
 * @spec openspec/changes/hours-to-humaniq/specs/hours-to-humaniq/spec.md#requirement-req-h2h-003--statutory-hour-counts-are-proven-before-cutover
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\Shillinq\Service\PeriodHoursCutoverComparison;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Both sides are counted over the same period; only the source of the hours differs.
 */
#[CoversClass(\OCA\Shillinq\Service\PeriodHoursCutoverComparison::class)]
final class PeriodHoursCutoverComparisonTest extends TestCase {

	/**
	 * One humaniq entry as HumaniqHoursReader normalises it.
	 *
	 * @param string     $person The person.
	 * @param string     $date   The date.
	 * @param float|null $hours  The hours.
	 * @param string     $state  The approval state.
	 *
	 * @return array<string, mixed>
	 */
	private static function entry(string $person, string $date, ?float $hours, string $state = 'approved'): array {
		return ['uuid' => $person . $date, 'personId' => $person, 'date' => $date, 'hours' => $hours, 'approvalState' => $state];
	}//end entry()

	/**
	 * The same entries on both sides are equal, per person and sorted.
	 *
	 * @return void
	 */
	public function testTheSameEntriesAreEqual(): void {
		$rows = (new PeriodHoursCutoverComparison())->perPerson(
			[
				['personId' => 'user-bram', 'date' => '2026-03-02', 'hours' => 2.25],
				['personId' => 'user-anna', 'date' => '2026-03-01', 'hours' => 7.5],
				['personId' => 'user-anna', 'date' => '2026-03-03T00:00:00+00:00', 'hours' => 0.25],
			],
			[
				self::entry('user-anna', '2026-03-01', 7.5),
				self::entry('user-anna', '2026-03-03', 0.25),
				self::entry('user-bram', '2026-03-02', 2.25),
			],
			'2026-03-01',
			'2026-03-31'
		);

		self::assertSame(
			[
				['personId' => 'user-anna', 'registeredEntries' => 2, 'registeredHours' => 7.75, 'humaniqEntries' => 2, 'humaniqHours' => 7.75, 'equal' => true],
				['personId' => 'user-bram', 'registeredEntries' => 1, 'registeredHours' => 2.25, 'humaniqEntries' => 1, 'humaniqHours' => 2.25, 'equal' => true],
			],
			$rows
		);
	}//end testTheSameEntriesAreEqual()

	/**
	 * The same hours split over a different number of entries is a difference.
	 *
	 * @return void
	 */
	public function testADifferentEntryCountIsADifference(): void {
		$rows = (new PeriodHoursCutoverComparison())->perPerson(
			[['personId' => 'user-anna', 'date' => '2026-03-01', 'hours' => 8]],
			[self::entry('user-anna', '2026-03-01', 4.0), self::entry('user-anna', '2026-03-01', 4.0)],
			'2026-03-01',
			'2026-03-31'
		);

		self::assertSame(8.0, $rows[0]['registeredHours']);
		self::assertSame(8.0, $rows[0]['humaniqHours']);
		self::assertFalse($rows[0]['equal']);
	}//end testADifferentEntryCountIsADifference()

	/**
	 * A person with hours on one side only is listed as a difference.
	 *
	 * @return void
	 */
	public function testAPersonOnOneSideOnlyIsListed(): void {
		$rows = (new PeriodHoursCutoverComparison())->perPerson(
			[['personId' => 'user-anna', 'date' => '2026-03-01', 'hours' => 1]],
			[self::entry('user-anna', '2026-03-01', 1.0), self::entry('user-cor', '2026-03-05', 3.0)],
			'2026-03-01',
			'2026-03-31'
		);

		self::assertSame(['user-anna', 'user-cor'], array_column($rows, 'personId'));
		self::assertTrue($rows[0]['equal']);
		self::assertSame(
			['personId' => 'user-cor', 'registeredEntries' => 0, 'registeredHours' => 0.0, 'humaniqEntries' => 1, 'humaniqHours' => 3.0, 'equal' => false],
			$rows[1]
		);
	}//end testAPersonOnOneSideOnlyIsListed()

	/**
	 * A humaniq entry is matched on the employee's account, not on the employee uuid.
	 *
	 * @return void
	 */
	public function testAHumaniqEntryIsMatchedOnItsAccount(): void {
		$rows = (new PeriodHoursCutoverComparison())->perPerson(
			[['personId' => 'user-anna', 'date' => '2026-03-01', 'hours' => 2]],
			[['userId' => 'user-anna'] + self::entry('6bdb9099-a06e-428c-8bd6-2e689ef2c76a', '2026-03-01', 2.0)],
			'2026-03-01',
			'2026-03-31'
		);

		self::assertSame(['user-anna'], array_column($rows, 'personId'));
		self::assertTrue($rows[0]['equal']);
	}//end testAHumaniqEntryIsMatchedOnItsAccount()

	/**
	 * Rejected humaniq entries, entries without hours, entries outside the period
	 * and records without a person do not count.
	 *
	 * @return void
	 */
	public function testWhatIsNotAnHourInThePeriodDoesNotCount(): void {
		$rows = (new PeriodHoursCutoverComparison())->perPerson(
			[
				['personId' => 'user-anna', 'date' => '2026-03-01', 'hours' => 2],
				['personId' => 'user-anna', 'date' => '2026-04-01', 'hours' => 9],
				['personId' => '', 'date' => '2026-03-01', 'hours' => 9],
				['personId' => 'user-anna', 'hours' => 9],
			],
			[
				self::entry('user-anna', '2026-03-01', 2.0),
				self::entry('user-anna', '2026-03-02', 5.0, 'rejected'),
				self::entry('user-anna', '2026-03-03', null),
				self::entry('user-anna', '2026-02-28', 6.0),
			],
			'2026-03-01',
			'2026-03-31'
		);

		self::assertSame(
			[['personId' => 'user-anna', 'registeredEntries' => 1, 'registeredHours' => 2.0, 'humaniqEntries' => 1, 'humaniqHours' => 2.0, 'equal' => true]],
			$rows
		);
	}//end testWhatIsNotAnHourInThePeriodDoesNotCount()

	/**
	 * Only a humaniq entry with a number of hours that is not rejected is an hour.
	 *
	 * @return void
	 */
	public function testHumaniqCounts(): void {
		$comparison = new PeriodHoursCutoverComparison();

		self::assertTrue($comparison->humaniqCounts(self::entry('a', '2026-03-01', 1.0)));
		self::assertTrue($comparison->humaniqCounts(['hours' => 1, 'approvalState' => 'submitted']));
		self::assertFalse($comparison->humaniqCounts(self::entry('a', '2026-03-01', 1.0, 'rejected')));
		self::assertFalse($comparison->humaniqCounts(self::entry('a', '2026-03-01', null)));
		self::assertFalse($comparison->humaniqCounts(['hours' => '1']));
	}//end testHumaniqCounts()
}//end class
