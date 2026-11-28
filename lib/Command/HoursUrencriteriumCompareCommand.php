<?php

/**
 * Shillinq Hours Urencriterium Compare Command
 *
 * Prints the urencriterium count of one year twice, per administration and
 * person: from UrenRegistratie and from humaniq, before the guard cuts over.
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
use OCA\Shillinq\Service\UrencriteriumCutoverComparison;
use Psr\Container\ContainerInterface;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * `occ shillinq:hours:compare-urencriterium --year=YYYY`.
 *
 * Read-only. A wrong 1225-hour count costs a self-employed person a real
 * deduction, so the urencriterium guard reads humaniq only once both counts
 * agree over the same year and administration (REQ-H2H-003, task 4.5). Every
 * administration with UrenRegistratie rows is compared, one humaniq read each.
 *
 * Exit code 0 means every person's two counts are equal; 1 means a count
 * differs or UrenRegistratie could not be read; 2 means humaniq did not
 * answer for an administration, so nothing about that one is proven.
 *
 * @spec openspec/changes/hours-to-humaniq/specs/hours-to-humaniq/spec.md#requirement-req-h2h-003--statutory-hour-counts-are-proven-before-cutover
 */
class HoursUrencriteriumCompareCommand extends HoursCutoverCompareCommand {

	/**
	 * The closing line when a count differs.
	 *
	 * @var string
	 */
	protected const DIFFERS = 'The counts differ: the urencriterium guard must keep reading UrenRegistratie.';

	/**
	 * The closing line when every count is equal.
	 *
	 * @var string
	 */
	protected const EQUAL = 'Every count is equal.';

	/**
	 * Wire collaborators.
	 *
	 * @param ContainerInterface             $container  Container, for the lazy ObjectService resolve.
	 * @param HumaniqHoursReader             $humaniq    The humaniq hours of an administration and period.
	 * @param UrencriteriumCutoverComparison $comparison Both counts through the same guard.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/hours-to-humaniq/tasks.md#4-repoint-each-consumer-statutory-ones-last
	 */
	public function __construct(
		ContainerInterface $container,
		HumaniqHoursReader $humaniq,
		private readonly UrencriteriumCutoverComparison $comparison,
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
		$this->setName(name: 'shillinq:hours:compare-urencriterium')
			->setDescription(
				description: 'Compare the urencriterium hours of a year from UrenRegistratie and from humaniq, per administration and person. Read-only.'
			)
			->addOption(name: 'year', mode: InputOption::VALUE_REQUIRED, description: 'The calendar year, e.g. 2026.');
	}//end configure()

	/**
	 * Run the comparison.
	 *
	 * @param InputInterface  $input  Console input.
	 * @param OutputInterface $output Console output.
	 *
	 * @return int 0 when every count is equal, 1 when one differs, 2 when humaniq did not answer.
	 *
	 * @spec openspec/changes/hours-to-humaniq/specs/hours-to-humaniq/spec.md#requirement-req-h2h-003--statutory-hour-counts-are-proven-before-cutover
	 */
	protected function execute(InputInterface $input, OutputInterface $output): int {
		$year = filter_var($input->getOption('year'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1900, 'max_range' => 9999]]);
		if ($year === false) {
			$output->writeln('<error>--year must be a calendar year, e.g. --year=2026</error>');
			return 1;
		}

		return $this->compare(output: $output, filters: [], from: $year . '-01-01', until: $year . '-12-31');
	}//end execute()

	/**
	 * Per person: the urencriterium count of the year from each side.
	 *
	 * @param list<array<string, mixed>>              $registered The administration's UrenRegistratie rows.
	 * @param array<int|string, array<string, mixed>> $entries    The administration's humaniq entries.
	 * @param string                                  $from       The first day of the year.
	 * @param string                                  $until      The last day of the year.
	 *
	 * @return list<array{0: string, 1: string, 2: bool}>
	 *
	 * @spec openspec/changes/hours-to-humaniq/specs/hours-to-humaniq/spec.md#requirement-req-h2h-003--statutory-hour-counts-are-proven-before-cutover
	 */
	protected function lines(array $registered, array $entries, string $from, string $until): array {
		$lines = [];
		$year = (int)substr($from, 0, 4);
		foreach ($this->comparison->perPerson(registered: $registered, humaniq: $entries, year: $year) as $row) {
			$lines[] = [
				$row['personId'],
				sprintf('UrenRegistratie %.2f, humaniq %.2f', $row['registered'], $row['humaniq']),
				$row['equal'],
			];
		}

		return $lines;
	}//end lines()
}//end class
