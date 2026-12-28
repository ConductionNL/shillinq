<?php

/**
 * Period hours cutover comparison
 *
 * Lists one administration's hours over a period twice: from the
 * UrenRegistratie rows a period guard reads today, and from the humaniq
 * TimeEntry rows it is to read after the cutover.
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

/**
 * The side-by-side proof REQ-H2H-003 asks for before a period guard cuts over.
 *
 * A period guard (the export validation of task 4.4) reads every hour entry
 * of an administration whose date falls in the period. Per person this lists
 * how many entries and how many hours each side holds in that period. A
 * humaniq entry that is rejected, or that carries no number of hours, does
 * not count on the humaniq side: it is not an hour, and it is not zero hours.
 *
 * @spec openspec/changes/hours-to-humaniq/specs/hours-to-humaniq/spec.md#requirement-req-h2h-003--statutory-hour-counts-are-proven-before-cutover
 */
class PeriodHoursCutoverComparison {

	/**
	 * The humaniq approval state of an hour that does not count.
	 *
	 * @var string
	 */
	private const REJECTED = 'rejected';

	/**
	 * Both sides per person over one administration and period, sorted by person.
	 *
	 * Every person with hours on either side is listed, so a person who has
	 * hours on one side only shows up as a difference, never drops out.
	 *
	 * @param array<int|string, array<string, mixed>> $registered The administration's UrenRegistratie rows.
	 * @param array<int|string, array<string, mixed>> $humaniq    The administration's humaniq entries, as HumaniqHoursReader normalises them.
	 * @param string                                  $from       The first day of the period, YYYY-MM-DD.
	 * @param string                                  $until      The last day of the period, YYYY-MM-DD.
	 *
	 * @return list<array{personId: string, registeredEntries: int, registeredHours: float, humaniqEntries: int, humaniqHours: float, equal: bool}>
	 *
	 * @spec openspec/changes/hours-to-humaniq/specs/hours-to-humaniq/spec.md#requirement-req-h2h-003--statutory-hour-counts-are-proven-before-cutover
	 */
	public function perPerson(array $registered, array $humaniq, string $from, string $until): array {
		$old = $this->totals(records: $registered, period: ['from' => $from, 'until' => $until]);
		$byAccount = array_map($this->byAccount(...), $humaniq);
		$new = $this->totals(records: $byAccount, period: ['from' => $from, 'until' => $until], counts: $this->humaniqCounts(...));

		$people = array_unique(array_merge(array_keys($old), array_keys($new)));
		sort($people, SORT_STRING);

		$rows = [];
		foreach ($people as $personId) {
			$before = ($old[$personId] ?? ['entries' => 0, 'hours' => 0.0]);
			$after = ($new[$personId] ?? ['entries' => 0, 'hours' => 0.0]);
			$rows[] = $this->row(personId: (string)$personId, sides: ['before' => $before, 'after' => $after]);
		}

		return $rows;
	}//end perPerson()

	/**
	 * One person's two sides and whether they are equal.
	 *
	 * @param string                             $personId The person.
	 * @param array<string, array<string, mixed>> $sides    UrenRegistratie's (`before`) and humaniq's (`after`) entries and hours.
	 *
	 * @return array<string, mixed>
	 */
	private function row(string $personId, array $sides): array {
		$before = $sides['before'];
		$after = $sides['after'];

		return [
			'personId' => $personId,
			'registeredEntries' => $before['entries'],
			'registeredHours' => $before['hours'],
			'humaniqEntries' => $after['entries'],
			'humaniqHours' => $after['hours'],
			// Compare in hundredths: two sums of the same quarter hours may differ in the last float bit.
			'equal' => $before['entries'] === $after['entries']
				&& (int)round($before['hours'] * 100) === (int)round($after['hours'] * 100),
		];
	}//end row()

	/**
	 * The humaniq entry keyed by the person's Nextcloud account, as UrenRegistratie keys it.
	 *
	 * A humaniq entry names its Employee by uuid and carries the account in `userId`;
	 * an entry without an account keeps the employee uuid, so it shows up as its own person.
	 *
	 * @param array<string, mixed> $entry The normalised humaniq entry.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/hours-to-humaniq/specs/hours-to-humaniq/spec.md#requirement-req-h2h-003--statutory-hour-counts-are-proven-before-cutover
	 */
	private function byAccount(array $entry): array {
		$account = trim((string)($entry['userId'] ?? ''));
		if ($account !== '') {
			$entry['personId'] = $account;
		}

		return $entry;
	}//end byAccount()

	/**
	 * Whether a humaniq entry is an hour: not rejected, and carrying a number of hours.
	 *
	 * @param array<string, mixed> $entry The normalised humaniq entry.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/hours-to-humaniq/specs/hours-to-humaniq/spec.md#requirement-req-h2h-003--statutory-hour-counts-are-proven-before-cutover
	 */
	public function humaniqCounts(array $entry): bool {
		$hours = ($entry['hours'] ?? null);

		return (is_float($hours) === true || is_int($hours) === true) && ($entry['approvalState'] ?? '') !== self::REJECTED;
	}//end humaniqCounts()

	/**
	 * Entries and hours per person, for the records in the period that count.
	 *
	 * @param array<int|string, array<string, mixed>> $records The hour records.
	 * @param array{from: string, until: string}      $period  The first and the last day of the period.
	 * @param (callable(array<string, mixed>): bool)|null $counts Whether a record counts; null counts every record.
	 *
	 * @return array<string, array{entries: int, hours: float}>
	 *
	 * @spec openspec/changes/hours-to-humaniq/specs/hours-to-humaniq/spec.md#requirement-req-h2h-003--statutory-hour-counts-are-proven-before-cutover
	 */
	private function totals(array $records, array $period, ?callable $counts = null): array {
		$from = $period['from'];
		$until = $period['until'];
		$totals = [];
		foreach ($records as $record) {
			$person = (string)($record['personId'] ?? '');
			$date = substr((string)($record['date'] ?? ''), 0, 10);
			if ($person === '' || $date < $from || $date > $until || $this->counted(record: $record, counts: $counts) === false) {
				continue;
			}

			$totals[$person] ??= ['entries' => 0, 'hours' => 0.0];
			$totals[$person]['entries']++;
			$totals[$person]['hours'] += (float)($record['hours'] ?? 0);
		}

		return $totals;
	}//end totals()

	/**
	 * Whether the record counts: always when no predicate is given.
	 *
	 * @param array<string, mixed>                        $record The hour record.
	 * @param (callable(array<string, mixed>): bool)|null $counts The predicate, or null.
	 *
	 * @return bool
	 */
	private function counted(array $record, ?callable $counts): bool {
		return $counts === null || $counts($record) !== false;
	}//end counted()
}//end class
