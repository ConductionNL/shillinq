<?php

/**
 * Project Utilisation
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Utilisation per person over a period (REQ-CPA-011): billable hours divided
 * by capacity hours. The people are those with a ProjectAssignment in the
 * administration that runs in the period (REQ-CPA-013: a row per person
 * assigned to a project this period). Capacity is the person's
 * `capacityHoursPerWeek` (the highest over their assignments, default 40)
 * times the working weeks in the period, counted as weekdays / 5. Billable
 * hours are humaniq's approved-or-pending billable TimeEntry hours.
 *
 * ABSENT IS NOT ZERO (REQ-H2H-002): when humaniq does not answer the result
 * says so (`available: false`) instead of reporting everyone at 0 %.
 *
 * @category Service
 * @package  OCA\Shillinq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bookkeeping-consultancy-project-accounting/spec.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service;

use DateInterval;
use DateTimeImmutable;
use DateTimeInterface;
use OCP\IUserManager;
use Psr\Log\LoggerInterface;

/**
 * Computes the utilisation per assigned person over a period.
 *
 * @spec openspec/specs/bookkeeping-consultancy-project-accounting/spec.md
 */
class ProjectUtilisation {

	/**
	 * The assignment schema.
	 *
	 * @var string
	 */
	public const SCHEMA = 'ProjectAssignment';

	/**
	 * Weekly capacity when an assignment names none (REQ-CPA-011).
	 *
	 * @var float
	 */
	public const DEFAULT_WEEKLY_CAPACITY = 40.0;

	/**
	 * Construct the service.
	 *
	 * @param ShillinqRegister   $register The shillinq register (assignments).
	 * @param LoggerInterface    $logger   Logger, never receives a record body.
	 * @param HumaniqHoursReader $hours    Humaniq's hours.
	 * @param IUserManager       $users    Display names of the people.
	 */
	public function __construct(
		private readonly ShillinqRegister $register,
		private readonly LoggerInterface $logger,
		private readonly HumaniqHoursReader $hours,
		private readonly IUserManager $users,
	) {
	}//end __construct()

	/**
	 * Utilisation per assigned person between two dates, highest first.
	 *
	 * @param string $administrationId The administration, already access-checked.
	 * @param string $from             First day, `YYYY-MM-DD`, inclusive.
	 * @param string $until            Last day, `YYYY-MM-DD`, inclusive.
	 *
	 * @return array{from:string,until:string,available:bool,people:list<string>,personIds:list<string>,utilisation:list<float>,billableHours:list<float>,capacityHours:list<float>}
	 *
	 * @spec openspec/specs/bookkeeping-consultancy-project-accounting/spec.md
	 */
	public function between(string $administrationId, string $from, string $until): array {
		$weekly = $this->weeklyCapacities(administrationId: $administrationId, from: $from, until: $until);
		$hours  = $this->hours->entriesInPeriod(administrationId: $administrationId, from: $from, until: $until);
		$rows   = [];
		if ($hours !== null) {
			$billable = self::billableByPerson(entries: $hours);
			$weeks    = self::weekdays(from: $from, until: $until) / 5;
			foreach ($weekly as $personId => $perWeek) {
				$rows[] = self::row(personId: (string)$personId, billable: ($billable[$personId] ?? 0.0), capacity: $perWeek * $weeks);
			}

			usort($rows, static fn (array $a, array $b): int => [$b['utilisation'], $a['personId']] <=> [$a['utilisation'], $b['personId']]);
		}

		return [
			'from'          => $from,
			'until'         => $until,
			'available'     => $hours !== null,
			'people'        => array_map(fn (array $row): string => $this->displayName(userId: $row['personId']), $rows),
			'personIds'     => array_column($rows, 'personId'),
			'utilisation'   => array_column($rows, 'utilisation'),
			'billableHours' => array_column($rows, 'billable'),
			'capacityHours' => array_column($rows, 'capacity'),
		];
	}//end between()

	/**
	 * The weekly capacity per person over the assignments that run in the period.
	 *
	 * @param string $administrationId The administration.
	 * @param string $from             First day.
	 * @param string $until            Last day.
	 *
	 * @return array<string,float> Person id to weekly capacity hours.
	 */
	private function weeklyCapacities(string $administrationId, string $from, string $until): array {
		$query = new RegisterQuery(
			register: $this->register,
			failureLog: new QueryFailureLog(logger: $this->logger, component: 'ProjectUtilisation'),
		);

		$weekly = [];
		foreach ($query->rows(schema: self::SCHEMA, filters: ['administrationId' => $administrationId]) as $assignment) {
			$personId = trim((string)($assignment['personId'] ?? ''));
			if ($personId === '' || self::runsIn(assignment: $assignment, from: $from, until: $until) === false) {
				continue;
			}

			$perWeek = (float)($assignment['capacityHoursPerWeek'] ?? 0);
			if ($perWeek <= 0) {
				$perWeek = self::DEFAULT_WEEKLY_CAPACITY;
			}

			$weekly[$personId] = max($weekly[$personId] ?? 0.0, $perWeek);
		}

		return $weekly;
	}//end weeklyCapacities()

	/**
	 * Whether an assignment overlaps the period and is not cancelled.
	 *
	 * @param array<string,mixed> $assignment The assignment.
	 * @param string              $from       First day.
	 * @param string              $until      Last day.
	 *
	 * @return boolean
	 */
	private static function runsIn(array $assignment, string $from, string $until): bool {
		if (in_array(($assignment['state'] ?? ''), ['cancelled', 'canceled'], true) === true) {
			return false;
		}

		$start = substr((string)($assignment['startDate'] ?? ''), 0, 10);
		$end   = substr((string)($assignment['endDate'] ?? ''), 0, 10);

		return ($start === '' || $start <= $until) && ($end === '' || $end >= $from);
	}//end runsIn()

	/**
	 * Billable hours per person; rejected entries and entries without hours do not count.
	 *
	 * @param array<int|string,array<string,mixed>> $entries Humaniq's entries.
	 *
	 * @return array<string,float> Person id to billable hours.
	 */
	private static function billableByPerson(array $entries): array {
		$billable = [];
		foreach ($entries as $entry) {
			if (($entry['billable'] ?? false) !== true || ($entry['hours'] ?? null) === null || ($entry['approvalState'] ?? '') === 'rejected') {
				continue;
			}

			$personId = (string)($entry['personId'] ?? '');
			$billable[$personId] = (($billable[$personId] ?? 0.0) + (float)$entry['hours']);
		}

		return $billable;
	}//end billableByPerson()

	/**
	 * One person's row.
	 *
	 * @param string $personId The person.
	 * @param float  $billable Billable hours.
	 * @param float  $capacity Capacity hours.
	 *
	 * @return array{personId:string,billable:float,capacity:float,utilisation:float}
	 */
	private static function row(string $personId, float $billable, float $capacity): array {
		$utilisation = 0.0;
		if ($capacity > 0) {
			$utilisation = round(($billable / $capacity) * 100, 1);
		}

		return [
			'personId'    => $personId,
			'billable'    => round($billable, 2),
			'capacity'    => round($capacity, 2),
			'utilisation' => $utilisation,
		];
	}//end row()

	/**
	 * Weekdays (Monday to Friday) from one date to another, both inclusive.
	 *
	 * @param string $from  First day.
	 * @param string $until Last day.
	 *
	 * @return integer The number of weekdays.
	 *
	 * @spec openspec/specs/bookkeeping-consultancy-project-accounting/spec.md
	 */
	public static function weekdays(string $from, string $until): int {
		$day  = new DateTimeImmutable($from);
		$last = new DateTimeImmutable($until);
		$days = 0;
		while ($day <= $last) {
			if ((int)$day->format('N') <= 5) {
				$days++;
			}

			$day = $day->add(new DateInterval('P1D'));
		}

		return $days;
	}//end weekdays()

	/**
	 * The calendar quarter a day falls in.
	 *
	 * @param DateTimeInterface $day The day.
	 *
	 * @return array{0:string,1:string} First and last day.
	 *
	 * @spec openspec/specs/bookkeeping-consultancy-project-accounting/spec.md
	 */
	public function quarterOf(DateTimeInterface $day): array {
		$month = (intdiv(((int)$day->format('n') - 1), 3) * 3) + 1;
		$first = DateTimeImmutable::createFromInterface($day)->setDate(year: (int)$day->format('Y'), month: $month, day: 1);

		return [$first->format('Y-m-d'), $first->modify('+2 months')->format('Y-m-t')];
	}//end quarterOf()

	/**
	 * A period of two strict `YYYY-MM-DD` dates, from not after until and at
	 * most `$maxDays` days long; null otherwise.
	 *
	 * @param string  $from    First day.
	 * @param string  $until   Last day.
	 * @param integer $maxDays The longest period in days.
	 *
	 * @return array{0:string,1:string}|null First and last day.
	 *
	 * @spec openspec/specs/bookkeeping-consultancy-project-accounting/spec.md
	 */
	public function period(string $from, string $until, int $maxDays): ?array {
		$first = self::strictDate(value: $from);
		$last  = self::strictDate(value: $until);
		if ($first === null || $last === null || $first > $last || $first->diff($last)->days >= $maxDays) {
			return null;
		}

		return [$from, $until];
	}//end period()

	/**
	 * A strict `YYYY-MM-DD` date, null otherwise.
	 *
	 * @param string $value The raw value.
	 *
	 * @return DateTimeImmutable|null The date.
	 */
	private static function strictDate(string $value): ?DateTimeImmutable {
		$date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
		if ($date === false || $date->format('Y-m-d') !== $value) {
			return null;
		}

		return $date;
	}//end strictDate()

	/**
	 * A person's display name, their id when the account is unknown.
	 *
	 * @param string $userId The Nextcloud user id.
	 *
	 * @return string The name.
	 */
	private function displayName(string $userId): string {
		$name = $this->users->getDisplayName($userId);
		if (is_string($name) === true && $name !== '') {
			return $name;
		}

		return $userId;
	}//end displayName()
}//end class
