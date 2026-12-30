<?php

/**
 * Humaniq hours reader
 *
 * Reads the hours humaniq holds for one administration and period, in one
 * batched read, for the ledger paths that book or count them.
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
 * @spec openspec/changes/hours-to-humaniq/tasks.md#3-move-the-hour
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service;

use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * The hour lives in humaniq; shillinq reads it per run, not per hour.
 *
 * Shape 1 of design.md: shillinq derives a cost line per humaniq `TimeEntry`
 * and keeps on its own booking only what the ledger needs. A booking run
 * (an invoice run, a WBSO export, the yearly urencriterium count) covers one
 * administration over one period, so the read is one query over that scope,
 * keyed by the entry uuid the booking references.
 *
 * ABSENT IS NOT ZERO (REQ-H2H-002). The read answers null when humaniq does
 * not answer, and an empty list when humaniq answers with no hours. A caller
 * that collapses the two reproduces the dossiq tile that reported 0 hours on
 * every case. The register slug comes from {@see HrmqCostRateAdapter}, the one
 * place that knows where humaniq lives.
 *
 * @spec openspec/changes/hours-to-humaniq/specs/hours-to-humaniq/spec.md#requirement-req-h2h-001--hours-on-a-domain-object-live-in-humaniq
 */
class HumaniqHoursReader {

	/**
	 * Humaniq's hour schema.
	 *
	 * @var string
	 */
	private const HOURS_SCHEMA = 'TimeEntry';

	/**
	 * Wire collaborators.
	 *
	 * @param ContainerInterface  $container Container, for the lazy ObjectService resolve.
	 * @param HrmqCostRateAdapter $humaniq   The one place that knows humaniq's register slug.
	 * @param LoggerInterface     $logger    PSR logger.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/hours-to-humaniq/tasks.md#3-move-the-hour
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly HrmqCostRateAdapter $humaniq,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The hours of one administration over a period, keyed by entry uuid.
	 *
	 * @param string $administrationId The administration the run books for.
	 * @param string $from             First day, `YYYY-MM-DD`, inclusive.
	 * @param string $until            Last day, `YYYY-MM-DD`, inclusive.
	 *
	 * @return array<string, array{uuid: string, personId: string, userId: string, date: string, hours: float|null,
	 *     billable: bool, wbso: bool, approvalState: string, projectId: string, domainObjectType: string,
	 *     domainObjectRef: string, administrationId: string, description: string}>|null
	 *     The entries, [] when humaniq holds none, null when humaniq does not answer.
	 *
	 * @spec openspec/changes/hours-to-humaniq/specs/hours-to-humaniq/spec.md#requirement-req-h2h-002--an-hours-surface-never-reports-zero-for-a-missing-app
	 */
	public function entriesInPeriod(string $administrationId, string $from, string $until): ?array {
		// An unscoped read would hand one administration's hours to another.
		return $this->scopedEntries(scope: ['field' => 'administrationId', 'value' => $administrationId], window: ['from' => $from, 'until' => $until]);
	}//end entriesInPeriod()

	/**
	 * The hours booked to one project over a period, keyed by entry uuid.
	 *
	 * The invoice generator reads hours per project (sales-time-and-expense-billing
	 * task 2.3). The caller has already checked that the project belongs to the
	 * customer in its administration; rows booked to another project are dropped
	 * here even when the register ignores the filter.
	 *
	 * @param string $projectId The project the hours were worked on.
	 * @param string $from      First day, `YYYY-MM-DD`, inclusive.
	 * @param string $until     Last day, `YYYY-MM-DD`, inclusive.
	 *
	 * @return array<string, array<string, mixed>>|null The entries, [] when humaniq holds none, null when humaniq does not answer.
	 *
	 * @spec openspec/changes/archive/2026-11-25-sales-time-and-expense-billing/tasks.md#task-2.3
	 */
	public function entriesForProject(string $projectId, string $from, string $until): ?array {
		// An unscoped read would list every project's hours.
		return $this->scopedEntries(scope: ['field' => 'projectId', 'value' => $projectId], window: ['from' => $from, 'until' => $until]);
	}//end entriesForProject()

	/**
	 * Every hour the caller may read over a period, keyed by entry uuid.
	 *
	 * The financial dashboard reports over everything the signed-in user may
	 * read, as its ledger reads do; OpenRegister's access checks decide that
	 * scope, so the period is the only filter here. Booking runs use the
	 * administration or project reads above, never this one.
	 *
	 * @param string $from  First day, `YYYY-MM-DD`, inclusive.
	 * @param string $until Last day, `YYYY-MM-DD`, inclusive.
	 *
	 * @return array<string, array<string, mixed>>|null The entries, [] when humaniq holds none, null when humaniq does not answer.
	 *
	 * @spec openspec/changes/hours-to-humaniq/tasks.md#4-repoint-each-consumer-statutory-ones-last
	 */
	public function entriesBetween(string $from, string $until): ?array {
		if (trim($from) === '' || trim($until) === '') {
			return [];
		}

		$from = trim($from);
		$until = trim($until);

		return $this->keyedEntries(
			filters: ['date' => ['gte' => $from, 'lte' => $until]],
			keep: fn (array $entry): bool => $this->inPeriod(date: $entry['date'], from: $from, until: $until)
		);
	}//end entriesBetween()

	/**
	 * Whether a `YYYY-MM-DD` date lies in the period; a register that ignores
	 * the date filter must not widen the report.
	 *
	 * @param string $date  The entry date (a longer ISO string is cut to its day).
	 * @param string $from  First day, inclusive.
	 * @param string $until Last day, inclusive.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/hours-to-humaniq/tasks.md#4-repoint-each-consumer-statutory-ones-last
	 */
	private function inPeriod(string $date, string $from, string $until): bool {
		$day = substr($date, 0, 10);

		return ($day !== '' && $day >= $from && $day <= $until);
	}//end inPeriod()

	/**
	 * One read of humaniq's hours with the given filters.
	 *
	 * @param array<string, mixed> $filters The register filters.
	 *
	 * @return array<int|string, mixed>|null The rows, null when humaniq does not answer.
	 *
	 * @spec openspec/changes/archive/2026-11-25-sales-time-and-expense-billing/tasks.md#task-2.3
	 */
	private function rows(array $filters): ?array {
		try {
			$rows = $this->container->get('OCA\OpenRegister\Service\ObjectService')
				->setRegister($this->humaniq->registerSlug())
				->setSchema(self::HOURS_SCHEMA)
				->findAll(['filters' => $filters]);
		} catch (\Throwable $e) {
			$this->logger->debug('HumaniqHoursReader: humaniq hours not readable: ' . $e->getMessage());
			return null;
		}

		if (is_array($rows) === false) {
			return null;
		}

		return $rows;
	}//end rows()

	/**
	 * One read scoped to a field and a period, keyed by uuid.
	 *
	 * The register filter already scopes the read; the check on each row holds
	 * when a register ignores a filter, because a row outside the scope must
	 * never reach its ledger or invoice. An empty scope reads nothing.
	 *
	 * @param array{field: string, value: string} $scope The field that scopes the read (`administrationId` or `projectId`) and its value.
	 * @param array{from: string, until: string} $window First and last day, `YYYY-MM-DD`, inclusive.
	 *
	 * @return array<string, array<string, mixed>>|null The entries, null when humaniq does not answer.
	 *
	 * @spec openspec/changes/archive/2026-11-25-sales-time-and-expense-billing/tasks.md#task-2.3
	 */
	private function scopedEntries(array $scope, array $window): ?array {
		$field = $scope['field'];
		$value = trim($scope['value']);
		$from = $window['from'];
		$until = $window['until'];
		if ($value === '' || trim($from) === '' || trim($until) === '') {
			return [];
		}

		return $this->keyedEntries(
			filters: [$field => $value, 'date' => ['gte' => trim($from), 'lte' => trim($until)]],
			keep: static fn (array $entry): bool => $entry[$field] === $value
		);
	}//end scopedEntries()

	/**
	 * One read, normalised and keyed by uuid, keeping the rows `keep` accepts.
	 *
	 * @param array<string, mixed>                 $filters The register filters.
	 * @param callable(array<string, mixed>): bool $keep    Whether a normalised entry belongs to the read.
	 *
	 * @return array<string, array<string, mixed>>|null The entries, null when humaniq does not answer.
	 *
	 * @spec openspec/changes/hours-to-humaniq/tasks.md#4-repoint-each-consumer-statutory-ones-last
	 */
	private function keyedEntries(array $filters, callable $keep): ?array {
		$rows = $this->rows(filters: $filters);
		if ($rows === null) {
			return null;
		}

		$entries = [];
		foreach ($rows as $row) {
			$entry = $this->normalised(row: $this->toArray(row: $row));
			if ($entry !== null && $keep($entry) === true) {
				$entries[$entry['uuid']] = $entry;
			}
		}

		return $entries;
	}//end keyedEntries()

	/**
	 * One stored row as the ledger reads it, or null when it has no uuid.
	 *
	 * Hours stay null when the row carries none: a missing number is not zero
	 * hours, and the consumer decides how to refuse it.
	 *
	 * @param array<string, mixed>|null $row The row.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/changes/hours-to-humaniq/tasks.md#3-move-the-hour
	 */
	private function normalised(?array $row): ?array {
		if ($row === null) {
			return null;
		}

		$uuid = trim((string)($row['uuid'] ?? ($row['id'] ?? ($row['@self']['id'] ?? ''))));
		if ($uuid === '') {
			return null;
		}

		$hours = null;
		if (is_numeric($row['hours'] ?? null) === true) {
			$hours = (float)$row['hours'];
		}

		return [
			'uuid' => $uuid,
			...$this->people(row: $row),
			'date' => trim((string)($row['date'] ?? '')),
			'hours' => $hours,
			...$this->flags(row: $row),
			'approvalState' => trim((string)($row['approvalState'] ?? '')),
			'projectId' => trim((string)($row['projectId'] ?? '')),
			'domainObjectType' => trim((string)($row['domainObjectType'] ?? '')),
			'domainObjectRef' => trim((string)($row['domainObjectRef'] ?? '')),
			'administrationId' => trim((string)($row['administrationId'] ?? '')),
			'description' => trim((string)($row['description'] ?? '')),
		];
	}//end normalised()

	/**
	 * The employee uuid and the employee's Nextcloud account of an entry.
	 *
	 * The account is what UrenRegistratie uses as the key of a person.
	 *
	 * @param array<string, mixed> $row The humaniq row.
	 *
	 * @return array{personId: string, userId: string}
	 */
	private function people(array $row): array {
		return [
			'personId' => trim((string)($row['employeeId'] ?? '')),
			'userId'   => trim((string)($row['userId'] ?? '')),
		];
	}//end people()

	/**
	 * The two true/false marks of an hour: billable, and the WBSO tag, which lives on humaniq's time entry (ADR-107 decision 6).
	 * Only a stored `true` counts, so a humaniq without the field reads as not tagged.
	 *
	 * @param array<string, mixed> $row The row.
	 *
	 * @return array{billable: bool, wbso: bool}
	 *
	 * @spec openspec/changes/hours-to-humaniq/tasks.md#4-repoint-each-consumer-statutory-ones-last
	 */
	private function flags(array $row): array {
		return [
			'billable' => (($row['billable'] ?? false) === true),
			'wbso'     => (($row['wbso'] ?? false) === true),
		];
	}//end flags()

	/**
	 * Normalise an ObjectService row to an array: jsonSerialize(), then getObject().
	 *
	 * @param mixed $row The row.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/changes/hours-to-humaniq/tasks.md#3-move-the-hour
	 */
	private function toArray(mixed $row): ?array {
		if (is_array($row) === true) {
			return $row;
		}

		foreach (['jsonSerialize', 'getObject'] as $method) {
			if (is_object($row) === true && method_exists($row, $method) === true) {
				$out = $row->$method();
				if (is_array($out) === true) {
					return $out;
				}
			}
		}

		return null;
	}//end toArray()
}//end class
