<?php

/**
 * Shillinq Hours Seed Humaniq Command
 *
 * Copies the hours of the UrenRegistratie example set into humaniq, so the
 * side-by-side proof can run on seeded data before a period guard cuts over.
 *
 * @category Command
 * @package  OCA\Shillinq\Command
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

namespace OCA\Shillinq\Command;

use OCA\Shillinq\Kernel\Support\ReadsSourceRowsInBatches;
use OCA\Shillinq\Service\HrmqCostRateAdapter;
use Psr\Container\ContainerInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * `occ shillinq:hours:seed-humaniq [--apply]`.
 *
 * Writes one humaniq `TimeEntry` per `UrenRegistratie` row that has none yet.
 * Each copy keeps the row's uuid in `sourceRef`, so a second run writes
 * nothing. Without `--apply` it only lists what it would write. Exit code 0
 * means the run finished; 1 means a register could not be read or written.
 *
 * @spec openspec/changes/hours-to-humaniq/specs/hours-to-humaniq/spec.md#requirement-req-h2h-003--statutory-hour-counts-are-proven-before-cutover
 */
class HoursSeedHumaniqCommand extends Command {
	use ReadsSourceRowsInBatches;

	/**
	 * The `origin` every copy carries, to tell it from hours people booked.
	 *
	 * It must be one of humaniq's own origins: TimeEntryStampListener stamps any
	 * other value to `manual`, and the rerun check below would then find nothing.
	 * `sourceRef` (REF_PREFIX) is what tells a seeded copy from other migrations.
	 *
	 * @var string
	 */
	public const ORIGIN = 'migration';

	/**
	 * Prefix of the `sourceRef` that names the copied row.
	 *
	 * @var string
	 */
	public const REF_PREFIX = 'shillinq:UrenRegistratie:';

	/**
	 * Wire collaborators.
	 *
	 * @param ContainerInterface $container Container, for the lazy ObjectService resolve.
	 * @param HrmqCostRateAdapter $humaniq  The seam that names humaniq's register.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/hours-to-humaniq/tasks.md#2-prove-there-is-nothing-to-migrate
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly HrmqCostRateAdapter $humaniq,
	) {
		parent::__construct();
	}//end __construct()

	/**
	 * Declare the command.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/hours-to-humaniq/tasks.md#2-prove-there-is-nothing-to-migrate
	 */
	protected function configure(): void {
		$this->setName(name: 'shillinq:hours:seed-humaniq')
			->setDescription(
				description: 'Copy UrenRegistratie hours into humaniq TimeEntry rows that are not there yet. Lists only, unless --apply is given.'
			)
			->addOption(name: 'apply', mode: InputOption::VALUE_NONE, description: 'Write the missing rows. Without it the command only lists them.');
	}//end configure()

	/**
	 * Copy the missing hours.
	 *
	 * @param InputInterface  $input  Console input.
	 * @param OutputInterface $output Console output.
	 *
	 * @return int 0 when the run finished, 1 when a register could not be read or written.
	 *
	 * @spec openspec/changes/hours-to-humaniq/tasks.md#2-prove-there-is-nothing-to-migrate
	 */
	protected function execute(InputInterface $input, OutputInterface $output): int {
		$apply = ($input->getOption('apply') === true);
		try {
			$service = $this->container->get('OCA\\OpenRegister\\Service\\ObjectService');
			$result = $this->seed(service: $service, apply: $apply);
		} catch (\Throwable $e) {
			$output->writeln('<error>could not seed humaniq: ' . $e->getMessage() . '</error>');
			return 1;
		}

		$output->writeln($result['lines']);
		$output->writeln($this->summary(result: $result, apply: $apply));

		return 0;
	}//end execute()

	/**
	 * Go over the UrenRegistratie rows and write the ones humaniq lacks.
	 *
	 * @param object $service The ObjectService.
	 * @param bool   $apply   Whether to write, or only list.
	 *
	 * @return array{written: int, present: int, unlinked: int, lines: list<string>}
	 *
	 * @spec openspec/changes/hours-to-humaniq/tasks.md#2-prove-there-is-nothing-to-migrate
	 */
	private function seed(object $service, bool $apply): array {
		$entries = $this->entriesOf(rows: $this->hourRows(service: $service));
		$seeded = $this->seededRefs(service: $service);
		$missing = array_filter($entries, static fn (array $entry): bool => isset($seeded[$entry['sourceRef']]) === false);
		$employees = $this->employeesByUser(service: $service);
		$linked = array_filter($missing, static fn (array $entry): bool => isset($employees[$entry['employeeId']]) === true);
		$lines = array_map($this->skipLine(...), array_diff_key($missing, $linked));
		foreach ($linked as $entry) {
			$lines[] = sprintf('%s %s %s: %s hours', $this->verb(apply: $apply), $entry['administrationId'], $entry['employeeId'], $entry['hours']);
			if ($apply === true) {
				$this->save(service: $service, entry: ['employeeId' => $employees[$entry['employeeId']]] + $entry);
			}
		}

		return $this->result(counts: [count($linked), count($missing), count($entries)], lines: $lines);
	}//end seed()

	/**
	 * Every UrenRegistratie row.
	 *
	 * @param object $service The ObjectService.
	 *
	 * @return array<int, mixed>
	 *
	 * @spec openspec/changes/hours-to-humaniq/tasks.md#2-prove-there-is-nothing-to-migrate
	 */
	private function hourRows(object $service): array {
		return $this->readAllRows(objectService: $service, registerSlug: 'shillinq', schema: HoursCutoverCompareCommand::HOUR_SCHEMA);
	}//end hourRows()

	/**
	 * The counts and lines of a run.
	 *
	 * @param array{0: int, 1: int, 2: int} $counts Linked entries, missing entries, all entries.
	 * @param array<int|string, string>     $lines  The lines printed.
	 *
	 * @return array{written: int, present: int, unlinked: int, lines: list<string>}
	 *
	 * @spec openspec/changes/hours-to-humaniq/tasks.md#2-prove-there-is-nothing-to-migrate
	 */
	private function result(array $counts, array $lines): array {
		[$linked, $missing, $all] = $counts;

		return ['written' => $linked, 'present' => ($all - $missing), 'unlinked' => ($missing - $linked), 'lines' => array_values($lines)];
	}//end result()

	/**
	 * The line printed for an entry whose user has no humaniq employee.
	 *
	 * @param array<string, mixed> $entry The humaniq entry.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/hours-to-humaniq/tasks.md#2-prove-there-is-nothing-to-migrate
	 */
	private function skipLine(array $entry): string {
		return sprintf('skip %s %s: no humaniq employee is linked to this user', $entry['administrationId'], $entry['employeeId']);
	}//end skipLine()

	/**
	 * Save one entry to humaniq.
	 *
	 * Unscoped like the reads: occ runs without a user, and a data migration must reach every administration.
	 *
	 * @param object               $service The ObjectService.
	 * @param array<string, mixed> $entry   The humaniq entry.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/hours-to-humaniq/tasks.md#2-prove-there-is-nothing-to-migrate
	 */
	private function save(object $service, array $entry): void {
		$service->setRegister($this->humaniq->registerSlug())->setSchema('TimeEntry')->saveObject(object: $entry, _rbac: false, _multitenancy: false);
	}//end save()

	/**
	 * The humaniq employee uuid per Nextcloud user id.
	 *
	 * UrenRegistratie names the person by their Nextcloud user id; a humaniq
	 * TimeEntry names the Employee by uuid, linked through `nextcloudUserId`.
	 *
	 * @param object $service The ObjectService.
	 *
	 * @return array<string, string>
	 *
	 * @spec openspec/changes/hours-to-humaniq/tasks.md#2-prove-there-is-nothing-to-migrate
	 */
	private function employeesByUser(object $service): array {
		$map = [];
		foreach ($this->readAllRows(objectService: $service, registerSlug: $this->humaniq->registerSlug(), schema: 'Employee') as $raw) {
			$employee = $this->rowPayload(row: $raw);
			$user = trim((string)($employee['nextcloudUserId'] ?? ''));
			$uuid = trim((string)($employee['uuid'] ?? ($employee['id'] ?? ($employee['@self']['id'] ?? ''))));
			if ($user !== '' && $uuid !== '') {
				$map[$user] = $uuid;
			}
		}

		return $map;
	}//end employeesByUser()

	/**
	 * The closing line of a run.
	 *
	 * @param array{written: int, present: int, unlinked: int, lines: list<string>} $result The run's counts.
	 * @param bool                                                   $apply  Whether the run wrote.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/hours-to-humaniq/tasks.md#2-prove-there-is-nothing-to-migrate
	 */
	private function summary(array $result, bool $apply): string {
		$what = 'to write (use --apply)';
		if ($apply === true) {
			$what = 'written';
		}

		return sprintf('%d %s, %d already in humaniq, %d without a linked employee.', $result['written'], $what, $result['present'], $result['unlinked']);
	}//end summary()

	/**
	 * The humaniq entries of every complete UrenRegistratie row.
	 *
	 * @param array<int, mixed> $rows The UrenRegistratie rows.
	 *
	 * @return list<array<string, mixed>>
	 *
	 * @spec openspec/changes/hours-to-humaniq/tasks.md#2-prove-there-is-nothing-to-migrate
	 */
	private function entriesOf(array $rows): array {
		$entries = [];
		foreach ($rows as $raw) {
			$entry = $this->copyOf(row: $this->rowPayload(row: $raw));
			if ($entry !== null) {
				$entries[] = $entry;
			}
		}

		return $entries;
	}//end entriesOf()

	/**
	 * The word that starts the line printed for each entry.
	 *
	 * @param bool $apply Whether the run writes.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/hours-to-humaniq/tasks.md#2-prove-there-is-nothing-to-migrate
	 */
	private function verb(bool $apply): string {
		if ($apply === true) {
			return 'write';
		}

		return 'would write';
	}//end verb()

	/**
	 * The `sourceRef` values humaniq already holds from an earlier seed run.
	 *
	 * @param object $service The ObjectService.
	 *
	 * @return array<string, true>
	 *
	 * @spec openspec/changes/hours-to-humaniq/tasks.md#2-prove-there-is-nothing-to-migrate
	 */
	private function seededRefs(object $service): array {
		$rows = $this->readAllRows(
			objectService: $service,
			registerSlug: $this->humaniq->registerSlug(),
			schema: 'TimeEntry',
			filters: ['origin' => self::ORIGIN]
		);
		$refs = [];
		foreach ($rows as $raw) {
			$refs[(string)($this->rowPayload(row: $raw)['sourceRef'] ?? '')] = true;
		}

		return array_filter($refs, static fn (string $ref): bool => str_starts_with($ref, self::REF_PREFIX) === true, ARRAY_FILTER_USE_KEY);
	}//end seededRefs()

	/**
	 * The humaniq entry for one UrenRegistratie row, or null when the row lacks what an entry needs.
	 *
	 * @param array<string, mixed> $row The UrenRegistratie row.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/changes/hours-to-humaniq/tasks.md#2-prove-there-is-nothing-to-migrate
	 */
	private function copyOf(array $row): ?array {
		$uuid = (string)($row['uuid'] ?? ($row['id'] ?? ($row['@self']['id'] ?? '')));
		$person = (string)($row['personId'] ?? '');
		$date = substr((string)($row['date'] ?? ''), 0, 10);
		if ($uuid === '' || $person === '' || $date === '' || is_numeric($row['hours'] ?? null) === false) {
			return null;
		}

		return $this->entryFor(row: $row, key: ['uuid' => $uuid, 'person' => $person, 'date' => $date]);
	}//end copyOf()

	/**
	 * Build the humaniq entry from a valid row.
	 *
	 * @param array<string, mixed>  $row The UrenRegistratie row.
	 * @param array<string, string> $key The row's uuid, person and day.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/hours-to-humaniq/tasks.md#2-prove-there-is-nothing-to-migrate
	 */
	private function entryFor(array $row, array $key): array {
		return [
			'employeeId'       => $key['person'],
			'administrationId' => (string)($row['administrationId'] ?? ''),
			'date'             => $key['date'],
			'hours'            => (float)$row['hours'],
			'description'      => (string)($row['description'] ?? ''),
			'projectId'        => (string)($row['projectId'] ?? ''),
			'wbso'             => ((string)($row['wbsoTagId'] ?? '') !== ''),
			'approvalState'    => 'approved',
			'origin'           => self::ORIGIN,
			'sourceRef'        => self::REF_PREFIX . $key['uuid'],
		];
	}//end entryFor()
}//end class
