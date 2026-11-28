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

use OCA\Shillinq\Kernel\Support\ReadsSourceRowsInBatches;
use OCA\Shillinq\Service\HumaniqHoursReader;
use OCA\Shillinq\Service\UrencriteriumCutoverComparison;
use Psr\Container\ContainerInterface;
use Symfony\Component\Console\Command\Command;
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
class HoursUrencriteriumCompareCommand extends Command {
	use ReadsSourceRowsInBatches;

	/**
	 * The hour schema the guard reads today.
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
	 * @param ContainerInterface             $container  Container, for the lazy ObjectService resolve.
	 * @param HumaniqHoursReader             $humaniq    The humaniq hours of an administration and period.
	 * @param UrencriteriumCutoverComparison $comparison Both counts through the same guard.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/hours-to-humaniq/tasks.md#4-repoint-each-consumer-statutory-ones-last
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly HumaniqHoursReader $humaniq,
		private readonly UrencriteriumCutoverComparison $comparison,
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

		try {
			$objectService = $this->container->get('OCA\OpenRegister\Service\ObjectService');
			$rows = $this->readAllRows(objectService: $objectService, registerSlug: 'shillinq', schema: self::HOUR_SCHEMA);
		} catch (\Throwable $e) {
			$output->writeln('<error>could not read ' . self::HOUR_SCHEMA . ': ' . $e->getMessage() . '</error>');
			return 1;
		}

		$exit = 0;
		foreach ($this->perAdministration(rows: $rows) as $administration => $registered) {
			$exit = max($exit, $this->compareAdministration(output: $output, administration: $administration, registered: $registered, year: $year));
		}

		$output->writeln($this->verdict(exit: $exit));

		return $exit;
	}//end execute()

	/**
	 * Compare one administration and print a line per person.
	 *
	 * @param OutputInterface                  $output         Console output.
	 * @param string                           $administration The administration.
	 * @param list<array<string, mixed>>       $registered     Its UrenRegistratie rows.
	 * @param int                              $year           The calendar year.
	 *
	 * @return int 0 when equal, 1 when a count differs, 2 when humaniq did not answer.
	 *
	 * @spec openspec/changes/hours-to-humaniq/specs/hours-to-humaniq/spec.md#requirement-req-h2h-003--statutory-hour-counts-are-proven-before-cutover
	 */
	private function compareAdministration(OutputInterface $output, string $administration, array $registered, int $year): int {
		$entries = $this->humaniq->entriesInPeriod(administrationId: $administration, from: $year . '-01-01', until: $year . '-12-31');
		if ($entries === null) {
			$output->writeln(sprintf('%s: humaniq did not answer, nothing compared', $administration));
			return self::UNPROVEN;
		}

		$exit = 0;
		foreach ($this->comparison->perPerson(registered: $registered, humaniq: $entries, year: $year) as $row) {
			$label = 'equal';
			if ($row['equal'] === false) {
				$label = 'DIFFERENT';
				$exit = 1;
			}

			$output->writeln(
				sprintf('%s %s: UrenRegistratie %.2f, humaniq %.2f, %s', $administration, $row['personId'], $row['registered'], $row['humaniq'], $label)
			);
		}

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
			return '<comment>The counts differ: the urencriterium guard must keep reading UrenRegistratie.</comment>';
		}

		return 'Every count is equal.';
	}//end verdict()
}//end class
