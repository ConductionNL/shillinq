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
	 * @var string
	 */
	public const ORIGIN = 'shillinq-seed';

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
			$counts = $this->seed(output: $output, apply: $apply);
		} catch (\Throwable $e) {
			$output->writeln('<error>could not seed humaniq: ' . $e->getMessage() . '</error>');
			return 1;
		}

		$summary = 'to write (use --apply)';
		if ($apply === true) {
			$summary = 'written';
		}

		$output->writeln(sprintf('%d %s, %d already in humaniq.', $counts['written'], $summary, $counts['present']));

		return 0;
	}//end execute()

	/**
	 * Go over the UrenRegistratie rows and write the ones humaniq lacks.
	 *
	 * @param OutputInterface $output Console output.
	 * @param bool            $apply  Whether to write, or only list.
	 *
	 * @return array{written: int, present: int}
	 *
	 * @spec openspec/changes/hours-to-humaniq/tasks.md#2-prove-there-is-nothing-to-migrate
	 */
	private function seed(OutputInterface $output, bool $apply): array {
		$service = $this->container->get('OCA\OpenRegister\Service\ObjectService');
		$rows = $this->readAllRows(objectService: $service, registerSlug: 'shillinq', schema: HoursCutoverCompareCommand::HOUR_SCHEMA);
		$seeded = $this->seededRefs(service: $service);
		$counts = ['written' => 0, 'present' => 0];
		foreach ($rows as $raw) {
			$entry = $this->copyOf(row: $this->rowPayload(row: $raw));
			if ($entry === null) {
				continue;
			}

			$kind = $this->kindOf(entry: $entry, seeded: $seeded);
			$counts[$kind]++;
			if ($kind === 'written') {
				$this->write(service: $service, output: $output, entry: $entry, apply: $apply);
			}
		}

		return $counts;
	}//end seed()

	/**
	 * Whether an entry still has to be written or humaniq already holds it.
	 *
	 * @param array<string, mixed> $entry  The humaniq entry.
	 * @param array<string, true>  $seeded The refs humaniq already holds.
	 *
	 * @return string 'written' or 'present'.
	 *
	 * @spec openspec/changes/hours-to-humaniq/tasks.md#2-prove-there-is-nothing-to-migrate
	 */
	private function kindOf(array $entry, array $seeded): string {
		if (isset($seeded[$entry['sourceRef']]) === true) {
			return 'present';
		}

		return 'written';
	}//end kindOf()

	/**
	 * Print one entry, and save it when applying.
	 *
	 * @param object               $service The ObjectService.
	 * @param OutputInterface      $output  Console output.
	 * @param array<string, mixed> $entry   The humaniq entry.
	 * @param bool                 $apply   Whether to write.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/hours-to-humaniq/tasks.md#2-prove-there-is-nothing-to-migrate
	 */
	private function write(object $service, OutputInterface $output, array $entry, bool $apply): void {
		$verb = 'would write';
		if ($apply === true) {
			$verb = 'write';
			$service->setRegister($this->humaniq->registerSlug())->setSchema('TimeEntry')->saveObject(object: $entry);
		}

		$output->writeln(sprintf('%s %s %s: %s hours', $verb, $entry['administrationId'], $entry['employeeId'], $entry['hours']));
	}//end write()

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

		unset($refs['']);

		return $refs;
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
