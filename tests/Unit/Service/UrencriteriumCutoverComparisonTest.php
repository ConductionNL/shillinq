<?php

/**
 * Unit tests for the urencriterium side-by-side count (REQ-H2H-003).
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

use OCA\Shillinq\Guard\UrencriteriumGuard;
use OCA\Shillinq\Service\UrencriteriumCutoverComparison;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Both counts go through the same guard; only the source of the hours differs.
 */
#[CoversClass(\OCA\Shillinq\Service\UrencriteriumCutoverComparison::class)]
#[UsesClass(\OCA\Shillinq\Guard\UrencriteriumGuard::class)]
#[UsesClass(\OCA\Shillinq\Service\HumaniqGuardRecords::class)]
final class UrencriteriumCutoverComparisonTest extends TestCase {

	/**
	 * The comparison over the real guard.
	 *
	 * @return UrencriteriumCutoverComparison
	 */
	private static function comparison(): UrencriteriumCutoverComparison {
		return new UrencriteriumCutoverComparison(new UrencriteriumGuard(new NullLogger()));
	}//end comparison()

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
	 * A full year booked the same in both places is equal, per person.
	 *
	 * @return void
	 */
	public function testAYearBookedTheSameInBothPlacesIsEqual(): void {
		$registered = [
			['personId' => 'user-anna', 'workDate' => '2026-03-02', 'hours' => 8, 'category' => 'billable'],
			['personId' => 'user-anna', 'workDate' => '2026-11-30', 'hours' => 4.25, 'category' => 'billable'],
			['personId' => 'user-anna', 'workDate' => '2026-07-01', 'hours' => 40, 'category' => 'excluded'],
		];
		$humaniq = [
			self::entry('user-anna', '2026-03-02', 8.0),
			self::entry('user-anna', '2026-11-30T17:00:00+01:00', 4.25),
		];

		self::assertSame(
			[['personId' => 'user-anna', 'registered' => 12.25, 'humaniq' => 12.25, 'equal' => true]],
			self::comparison()->perPerson($registered, $humaniq, 2026)
		);
	}//end testAYearBookedTheSameInBothPlacesIsEqual()

	/**
	 * Hours of another year, a rejected entry and an entry without hours do
	 * not count on the humaniq side, so the counts stay equal.
	 *
	 * @return void
	 */
	public function testRejectedAndEmptyEntriesAndOtherYearsDoNotCount(): void {
		$registered = [['personId' => 'user-anna', 'workDate' => '2026-03-02', 'hours' => 8]];
		$humaniq = [
			self::entry('user-anna', '2026-03-02', 8.0),
			self::entry('user-anna', '2026-03-03', 5.0, 'rejected'),
			self::entry('user-anna', '2026-03-04', null),
			self::entry('user-anna', '2025-12-31', 9.0),
		];

		$rows = self::comparison()->perPerson($registered, $humaniq, 2026);

		self::assertSame(8.0, $rows[0]['humaniq']);
		self::assertTrue($rows[0]['equal']);
	}//end testRejectedAndEmptyEntriesAndOtherYearsDoNotCount()

	/**
	 * A person with hours on one side only is listed as a difference, never
	 * dropped; people are sorted.
	 *
	 * @return void
	 */
	public function testAPersonOnOneSideOnlyIsADifference(): void {
		$registered = [['personId' => 'user-bram', 'workDate' => '2026-05-05', 'hours' => 6]];
		$humaniq = [self::entry('user-anna', '2026-05-05', 6.0)];

		self::assertSame(
			[
				['personId' => 'user-anna', 'registered' => 0.0, 'humaniq' => 6.0, 'equal' => false],
				['personId' => 'user-bram', 'registered' => 6.0, 'humaniq' => 0.0, 'equal' => false],
			],
			self::comparison()->perPerson($registered, $humaniq, 2026)
		);
	}//end testAPersonOnOneSideOnlyIsADifference()

	/**
	 * Humaniq entries become the records the guard reads.
	 *
	 * @return void
	 */
	public function testHumaniqEntriesAsGuardRecords(): void {
		self::assertSame(
			[
				['personId' => 'user-anna', 'workDate' => '2026-03-02', 'hours' => 8.0, 'category' => ''],
				['personId' => 'user-anna', 'workDate' => '2026-03-03', 'hours' => 5.0, 'category' => 'excluded'],
			],
			self::comparison()->asGuardRecords([self::entry('user-anna', '2026-03-02', 8.0), self::entry('user-anna', '2026-03-03', 5.0, 'rejected')])
		);
	}//end testHumaniqEntriesAsGuardRecords()

	/**
	 * A guard record names the employee's account, and the employee uuid only when there is none.
	 *
	 * @return void
	 */
	public function testAGuardRecordNamesTheAccount(): void {
		$records = self::comparison()->asGuardRecords(
			[
				['userId' => 'user-anna'] + self::entry('6bdb9099-a06e-428c-8bd6-2e689ef2c76a', '2026-03-02', 8.0),
				['userId' => ''] + self::entry('bf2ac2a3-e211-46db-b198-a09f0554face', '2026-03-02', 4.0),
			]
		);

		self::assertSame(['user-anna', 'bf2ac2a3-e211-46db-b198-a09f0554face'], array_column($records, 'personId'));
	}//end testAGuardRecordNamesTheAccount()

	/**
	 * An UrenRegistratie row counts by its `date`, the only day field that schema has.
	 *
	 * @return void
	 */
	public function testAnUrenRegistratieRowCountsByItsDate(): void {
		$rows = self::comparison()->perPerson(
			[['personId' => 'user-anna', 'date' => '2026-06-03', 'hours' => 2.0]],
			[['userId' => 'user-anna'] + self::entry('6bdb9099-a06e-428c-8bd6-2e689ef2c76a', '2026-06-03', 2.0)],
			2026
		);

		self::assertSame(2.0, $rows[0]['registered']);
		self::assertTrue($rows[0]['equal']);
	}//end testAnUrenRegistratieRowCountsByItsDate()
}//end class
