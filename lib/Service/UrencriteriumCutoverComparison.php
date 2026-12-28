<?php

/**
 * Urencriterium cutover comparison
 *
 * Counts one administration's urencriterium hours twice over the same year:
 * from the UrenRegistratie rows the guard reads today, and from the humaniq
 * TimeEntry rows it is to read after the cutover, through the same guard.
 *
 * @category Service
 * @package  OCA\Shillinq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://shillinq.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/hours-to-humaniq/specs/hours-to-humaniq/spec.md#requirement-req-h2h-003--statutory-hour-counts-are-proven-before-cutover
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service;

use OCA\Shillinq\Guard\UrencriteriumGuard;

/**
 * The side-by-side proof REQ-H2H-003 asks for before the urencriterium cuts over.
 *
 * Both counts go through {@see UrencriteriumGuard::currentYtdHours()}, so the
 * only difference between them is where the hours come from. A humaniq entry
 * enters the guard as the record it would read after the cutover: its person,
 * its date as the work date and its hours. A rejected entry, or one without a
 * number of hours, is marked `excluded`: it does not qualify, and it is not
 * counted as zero hours either.
 *
 * @spec openspec/changes/hours-to-humaniq/specs/hours-to-humaniq/spec.md#requirement-req-h2h-003--statutory-hour-counts-are-proven-before-cutover
 */
class UrencriteriumCutoverComparison {

	/**
	 * The category the guard leaves out.
	 *
	 * @var string
	 */
	private const EXCLUDED = 'excluded';

	/**
	 * The humaniq approval state of an hour that does not count.
	 *
	 * @var string
	 */
	private const REJECTED = 'rejected';

	/**
	 * Wire collaborators.
	 *
	 * @param UrencriteriumGuard $guard The guard both counts go through.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/hours-to-humaniq/tasks.md#4-repoint-each-consumer-statutory-ones-last
	 */
	public function __construct(
		private readonly UrencriteriumGuard $guard,
	) {
	}//end __construct()

	/**
	 * Both counts per person over one administration and year, sorted by person.
	 *
	 * Every person with hours on either side is listed, so a person who has
	 * hours on one side only shows up as a difference, never drops out.
	 *
	 * @param array<int|string, array<string, mixed>> $registered The administration's UrenRegistratie rows.
	 * @param array<int|string, array<string, mixed>> $humaniq    The administration's humaniq entries, as HumaniqHoursReader normalises them.
	 * @param int                                     $year       The calendar year.
	 *
	 * @return list<array{personId: string, registered: float, humaniq: float, equal: bool}>
	 *
	 * @spec openspec/changes/hours-to-humaniq/specs/hours-to-humaniq/spec.md#requirement-req-h2h-003--statutory-hour-counts-are-proven-before-cutover
	 */
	public function perPerson(array $registered, array $humaniq, int $year): array {
		$records = $this->asGuardRecords(entries: $humaniq);
		// UrenRegistratie names the day `date`; the guard reads `workDate`.
		$dated = array_map(static fn (array $row): array => $row + ['workDate' => substr((string)($row['date'] ?? ''), 0, 10)], array_values($registered));
		$people = array_unique(array_merge($this->peopleOf(records: $registered), $this->peopleOf(records: $records)));
		sort($people, SORT_STRING);

		$rows = [];
		foreach ($people as $personId) {
			$old = $this->guard->currentYtdHours(hourRecords: $dated, personId: $personId, year: $year);
			$new = $this->guard->currentYtdHours(hourRecords: $records, personId: $personId, year: $year);
			$rows[] = $this->row(personId: $personId, hours: [$old, $new]);
		}

		return $rows;
	}//end perPerson()

	/**
	 * One person's two year-to-date hours and whether they are equal.
	 *
	 * @param string            $personId The person.
	 * @param array{0: float, 1: float} $hours    UrenRegistratie's hours, then humaniq's.
	 *
	 * @return array<string, mixed>
	 */
	private function row(string $personId, array $hours): array {
		[$old, $new] = $hours;

		return [
			'personId' => $personId,
			'registered' => $old,
			'humaniq' => $new,
			// Compare in hundredths: two sums of the same quarter hours may differ in the last float bit.
			'equal' => ((int)round($old * 100) === (int)round($new * 100)),
		];
	}//end row()

	/**
	 * Humaniq entries as the records the guard reads.
	 *
	 * @param array<int|string, array<string, mixed>> $entries The humaniq entries.
	 *
	 * @return list<array{personId: string, workDate: string, hours: float, category: string}>
	 *
	 * @spec openspec/changes/hours-to-humaniq/specs/hours-to-humaniq/spec.md#requirement-req-h2h-003--statutory-hour-counts-are-proven-before-cutover
	 */
	public function asGuardRecords(array $entries): array {
		$records = [];
		foreach ($entries as $entry) {
			$hours = ($entry['hours'] ?? null);
			$counts = (is_float($hours) === true || is_int($hours) === true) && ($entry['approvalState'] ?? '') !== self::REJECTED;
			$category = '';
			if ($counts === false) {
				$category = self::EXCLUDED;
			}

			$records[] = [
				'personId' => $this->accountOf(entry: $entry),
				'workDate' => substr((string)($entry['date'] ?? ''), 0, 10),
				'hours' => (float)$hours,
				'category' => $category,
			];
		}

		return $records;
	}//end asGuardRecords()

	/**
	 * The person of a humaniq entry as UrenRegistratie names them: their Nextcloud account.
	 *
	 * An entry without an account keeps its employee uuid, so it shows up as its own person.
	 *
	 * @param array<string, mixed> $entry The normalised humaniq entry.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/hours-to-humaniq/specs/hours-to-humaniq/spec.md#requirement-req-h2h-003--statutory-hour-counts-are-proven-before-cutover
	 */
	private function accountOf(array $entry): string {
		$account = trim((string)($entry['userId'] ?? ''));
		if ($account !== '') {
			return $account;
		}

		return (string)($entry['personId'] ?? '');
	}//end accountOf()

	/**
	 * The people named by a set of hour records.
	 *
	 * @param array<int|string, array<string, mixed>> $records The records.
	 *
	 * @return list<string>
	 *
	 * @spec openspec/changes/hours-to-humaniq/specs/hours-to-humaniq/spec.md#requirement-req-h2h-003--statutory-hour-counts-are-proven-before-cutover
	 */
	private function peopleOf(array $records): array {
		$people = [];
		foreach ($records as $record) {
			$person = (string)($record['personId'] ?? '');
			if ($person !== '') {
				$people[] = $person;
			}
		}

		return $people;
	}//end peopleOf()
}//end class
