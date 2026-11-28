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

use OCA\Shillinq\Service\HumaniqHoursReader;
use OCA\Shillinq\Service\PeriodHoursCutoverComparison;
use Psr\Container\ContainerInterface;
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
class HoursPeriodCompareCommand extends HoursCutoverCompareCommand {

	/**
	 * The closing line when a side differs.
	 *
	 * @var string
	 */
	protected const DIFFERS = 'The hours differ: the period guards must keep reading UrenRegistratie.';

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
		ContainerInterface $container,
		HumaniqHoursReader $humaniq,
		private readonly PeriodHoursCutoverComparison $comparison,
	) {
		parent::__construct(container: $container, humaniq: $humaniq);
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

		return $this->compare(output: $output, filters: ['date' => ['gte' => $from, 'lte' => $until]], from: $from, until: $until);
	}//end execute()

	/**
	 * Per person: the entries and hours of the period from each side.
	 *
	 * @param list<array<string, mixed>>              $registered The administration's UrenRegistratie rows.
	 * @param array<int|string, array<string, mixed>> $entries    The administration's humaniq entries.
	 * @param string                                  $from       The first day of the period.
	 * @param string                                  $until      The last day of the period.
	 *
	 * @return list<array{0: string, 1: string, 2: bool}>
	 *
	 * @spec openspec/changes/hours-to-humaniq/specs/hours-to-humaniq/spec.md#requirement-req-h2h-003--statutory-hour-counts-are-proven-before-cutover
	 */
	protected function lines(array $registered, array $entries, string $from, string $until): array {
		$lines = [];
		foreach ($this->comparison->perPerson(registered: $registered, humaniq: $entries, from: $from, until: $until) as $row) {
			$lines[] = [
				$row['personId'],
				sprintf(
					'UrenRegistratie %d entries %.2f hours, humaniq %d entries %.2f hours',
					$row['registeredEntries'],
					$row['registeredHours'],
					$row['humaniqEntries'],
					$row['humaniqHours']
				),
				$row['equal'],
			];
		}

		return $lines;
	}//end lines()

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
}//end class
