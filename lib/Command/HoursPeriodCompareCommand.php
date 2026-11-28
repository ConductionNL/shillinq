<?php

/**
 * Shillinq Hours Period Compare Command
 *
 * Prints the hours of one period twice, per administration and person: from
 * UrenRegistratie and from humaniq, before a period guard cuts over.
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
use OCA\Shillinq\Service\HumaniqHoursReader;
use OCA\Shillinq\Service\PeriodHoursCutoverComparison;
use Psr\Container\ContainerInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * `occ shillinq:hours:compare-period --from=YYYY-MM-DD --until=YYYY-MM-DD`.
 *
 * Read-only. The export validation guard reads every UrenRegistratie entry
 * of an administration in the export period; it reads humaniq only once both
 * sides hold the same entries and hours per person over the same period and
 * administration (REQ-H2H-003, task 4.4). Every administration with
 * UrenRegistratie rows in the period is compared, one humaniq read each.
 *
 * Exit code 0 means every person's two sides are equal; 1 means one differs,
 * the period is not valid or UrenRegistratie could not be read; 2 means
 * humaniq did not answer for an administration, so nothing about that one
 * is proven.
 *
 * @spec openspec/changes/hours-to-humaniq/specs/hours-to-humaniq/spec.md#requirement-req-h2h-003--statutory-hour-counts-are-proven-before-cutover
 */
class HoursPeriodCompareCommand extends Command {
	use ReadsSourceRowsInBatches;

	/**
	 * The hour schema the period guards read today.
	 *
	 * @var string
	 */
	public const HOUR_SCHEMA = 'UrenRegistratie';

	/**
	 * Exit code while humaniq does not answer.
	 *
	 * @var int
	 */
	public const UNPROVEN = 2;

	/**
	 * Wire collaborators.
	 *
	 * @param ContainerInterface           $container  Container, for the lazy ObjectService resolve.
	 * @param HumaniqHoursReader           $humaniq    The humaniq hours of an administration and period.
	 * @param PeriodHoursCutoverComparison $comparison Both sides per person.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/hours-to-humaniq/tasks.md#4-repoint-each-consumer-statutory-ones-last
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly HumaniqHoursReader $humaniq,
		private readonly PeriodHoursCutoverComparison $comparison,
	) {
		parent::__construct();
	}//end __construct()

	/**
	 * Declare the command.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/hours-to-humaniq/tasks.md#4-repoint-each-consumer-statutory-ones-last
	 */
	protected function configure(): void {
		$this->setName(name: 'shillinq:hours:compare-period')
			->setDescription(
				description: 'Compare the hour entries of a period from UrenRegistratie and from humaniq, per administration and person. Read-only.'
			)
			->addOption(name: 'from', mode: InputOption::VALUE_REQUIRED, description: 'The first day of the period, e.g. 2026-01-01.')
			->addOption(name: 'until', mode: InputOption::VALUE_REQUIRED, description: 'The last day of the period, e.g. 2026-12-31.');
	}//end configure()

	/**
	 * Run the comparison.
	 *
	 * @param InputInterface  $input  Console input.
	 * @param OutputInterface $output Console output.
	 *
	 * @return int 0 when every side is equal, 1 when one differs, 2 when humaniq did not answer.
	 *
	 * @spec openspec/changes/hours-to-humaniq/specs/hours-to-humaniq/spec.md#requirement-req-h2h-003--statutory-hour-counts-are-proven-before-cutover
	 */
	protected function execute(InputInterface $input, OutputInterface $output): int {
		$from = $this->day(value: $input->getOption('from'));
		$until = $this->day(value: $input->getOption('until'));
		if ($from === null || $until === null || $from > $until) {
			$output->writeln('<error>--from and --until must be days, from not after until, e.g. --from=2026-01-01 --until=2026-12-31</error>');
			return 1;
		}

		try {
			$objectService = $this->container->get('OCA\OpenRegister\Service\ObjectService');
			$rows = $this->readAllRows(
				objectService: $objectService,
				registerSlug: 'shillinq',
				schema: self::HOUR_SCHEMA,
				filters: ['date' => ['gte' => $from, 'lte' => $until]]
			);
		} catch (\Throwable $e) {
			$output->writeln('<error>could not read ' . self::HOUR_SCHEMA . ': ' . $e->getMessage() . '</error>');
			return 1;
		}

		$exit = 0;
		foreach ($this->perAdministration(rows: $rows) as $administration => $registered) {
			$exit = max(
				$exit,
				$this->compareAdministration(output: $output, administration: $administration, registered: $registered, from: $from, until: $until)
			);
		}

		$output->writeln($this->verdict(exit: $exit));

		return $exit;
	}//end execute()

	/**
	 * A YYYY-MM-DD day that exists, or null.
	 *
	 * @param mixed $value The option value.
	 *
	 * @return string|null
	 *
	 * @spec openspec/changes/hours-to-humaniq/specs/hours-to-humaniq/spec.md#requirement-req-h2h-003--statutory-hour-counts-are-proven-before-cutover
	 */
	private function day(mixed $value): ?string {
		if (is_string($value) === false || preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $parts) !== 1) {
			return null;
		}

		if (checkdate((int)$parts[2], (int)$parts[3], (int)$parts[1]) === false) {
			return null;
		}

		return $value;
	}//end day()

	/**
	 * Compare one administration and print a line per person.
	 *
	 * @param OutputInterface            $output         Console output.
	 * @param string                     $administration The administration.
	 * @param list<array<string, mixed>> $registered     Its UrenRegistratie rows.
	 * @param string                     $from           The first day of the period.
	 * @param string                     $until          The last day of the period.
	 *
	 * @return int 0 when equal, 1 when a side differs, 2 when humaniq did not answer.
	 *
	 * @spec openspec/changes/hours-to-humaniq/specs/hours-to-humaniq/spec.md#requirement-req-h2h-003--statutory-hour-counts-are-proven-before-cutover
	 */
	private function compareAdministration(OutputInterface $output, string $administration, array $registered, string $from, string $until): int {
		$entries = $this->humaniq->entriesInPeriod(administrationId: $administration, from: $from, until: $until);
		if ($entries === null) {
			$output->writeln(sprintf('%s: humaniq did not answer, nothing compared', $administration));
			return self::UNPROVEN;
		}

		$exit = 0;
		foreach ($this->comparison->perPerson(registered: $registered, humaniq: $entries, from: $from, until: $until) as $row) {
			$label = 'equal';
			if ($row['equal'] === false) {
				$label = 'DIFFERENT';
				$exit = 1;
			}

			$output->writeln(
				sprintf(
					'%s %s: UrenRegistratie %d entries %.2f hours, humaniq %d entries %.2f hours, %s',
					$administration,
					$row['personId'],
					$row['registeredEntries'],
					$row['registeredHours'],
					$row['humaniqEntries'],
					$row['humaniqHours'],
					$label
				)
			);
		}//end foreach

		return $exit;
	}//end compareAdministration()

	/**
	 * The UrenRegistratie rows grouped by administration, sorted; rows without one are left out.
	 *
	 * @param array<int, mixed> $rows The rows as read.
	 *
	 * @return array<string, list<array<string, mixed>>>
	 *
	 * @spec openspec/changes/hours-to-humaniq/specs/hours-to-humaniq/spec.md#requirement-req-h2h-003--statutory-hour-counts-are-proven-before-cutover
	 */
	private function perAdministration(array $rows): array {
		$grouped = [];
		foreach ($rows as $raw) {
			$row = $this->rowPayload(row: $raw);
			$administration = $row['administrationId'] ?? null;
			if (is_scalar($administration) === true && (string)$administration !== '') {
				$grouped[(string)$administration][] = $row;
			}
		}

		ksort($grouped, SORT_STRING);

		return $grouped;
	}//end perAdministration()

	/**
	 * The closing line for an exit code.
	 *
	 * @param int $exit The exit code.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/hours-to-humaniq/specs/hours-to-humaniq/spec.md#requirement-req-h2h-003--statutory-hour-counts-are-proven-before-cutover
	 */
	private function verdict(int $exit): string {
		if ($exit === self::UNPROVEN) {
			return '<comment>Not proven: humaniq did not answer for an administration.</comment>';
		}

		if ($exit === 1) {
			return '<comment>The hours differ: the period guards must keep reading UrenRegistratie.</comment>';
		}

		return 'Every side is equal.';
	}//end verdict()
}//end class
