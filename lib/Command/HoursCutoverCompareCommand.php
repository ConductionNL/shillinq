<?php

/**
 * Shillinq Hours Cutover Compare Command
 *
 * The shared run of the read-only commands that print an hour figure twice,
 * per administration and person: from UrenRegistratie and from humaniq,
 * before a consumer of the hours cuts over.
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
use Psr\Container\ContainerInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Reads UrenRegistratie once, then humaniq once per administration, and
 * prints one line per person with the figure from each side.
 *
 * Exit code 0 means every person's two sides are equal; 1 means one differs
 * or UrenRegistratie could not be read; 2 means humaniq did not answer for
 * an administration, so nothing about that one is proven (REQ-H2H-003).
 *
 * @spec openspec/changes/hours-to-humaniq/specs/hours-to-humaniq/spec.md#requirement-req-h2h-003--statutory-hour-counts-are-proven-before-cutover
 */
abstract class HoursCutoverCompareCommand extends Command {
	use ReadsSourceRowsInBatches;

	/**
	 * The hour schema the consumers read today.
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
	 * The closing line when a side differs.
	 *
	 * @var string
	 */
	protected const DIFFERS = 'The sides differ: keep reading UrenRegistratie.';

	/**
	 * The closing line when every side is equal.
	 *
	 * @var string
	 */
	protected const EQUAL = 'Every side is equal.';

	/**
	 * Wire collaborators.
	 *
	 * @param ContainerInterface $container Container, for the lazy ObjectService resolve.
	 * @param HumaniqHoursReader $humaniq   The humaniq hours of an administration and period.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/hours-to-humaniq/tasks.md#4-repoint-each-consumer-statutory-ones-last
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly HumaniqHoursReader $humaniq,
	) {
		parent::__construct();
	}//end __construct()

	/**
	 * Per person: the person, the figures of both sides as text, and whether they are equal.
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
	abstract protected function lines(array $registered, array $entries, string $from, string $until): array;

	/**
	 * Compare every administration with UrenRegistratie rows over the period.
	 *
	 * @param OutputInterface      $output  Console output.
	 * @param array<string, mixed> $filters The UrenRegistratie read filters.
	 * @param string               $from    The first day of the period.
	 * @param string               $until   The last day of the period.
	 *
	 * @return int 0 when every side is equal, 1 when one differs or the read failed, 2 when humaniq did not answer.
	 *
	 * @spec openspec/changes/hours-to-humaniq/specs/hours-to-humaniq/spec.md#requirement-req-h2h-003--statutory-hour-counts-are-proven-before-cutover
	 */
	protected function compare(OutputInterface $output, array $filters, string $from, string $until): int {
		try {
			$objectService = $this->container->get('OCA\OpenRegister\Service\ObjectService');
			$rows = $this->readAllRows(objectService: $objectService, registerSlug: 'shillinq', schema: self::HOUR_SCHEMA, filters: $filters);
		} catch (\Throwable $e) {
			$output->writeln('<error>could not read ' . self::HOUR_SCHEMA . ': ' . $e->getMessage() . '</error>');
			return 1;
		}

		$exit = 0;
		foreach ($this->perAdministration(rows: $rows) as $administration => $registered) {
			$entries = $this->humaniq->entriesInPeriod(administrationId: $administration, from: $from, until: $until);
			if ($entries === null) {
				$output->writeln(sprintf('%s: humaniq did not answer, nothing compared', $administration));
				$exit = self::UNPROVEN;
				continue;
			}

			foreach ($this->lines(registered: $registered, entries: $entries, from: $from, until: $until) as [$personId, $figures, $equal]) {
				$output->writeln(sprintf('%s %s: %s, %s', $administration, $personId, $figures, $this->label(equal: $equal)));
				if ($equal === false && $exit === 0) {
					$exit = 1;
				}
			}
		}//end foreach

		$output->writeln($this->verdict(exit: $exit));

		return $exit;
	}//end compare()

	/**
	 * The label of one person's line.
	 *
	 * @param bool $equal Whether both sides are equal.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/hours-to-humaniq/specs/hours-to-humaniq/spec.md#requirement-req-h2h-003--statutory-hour-counts-are-proven-before-cutover
	 */
	private function label(bool $equal): string {
		if ($equal === true) {
			return 'equal';
		}

		return 'DIFFERENT';
	}//end label()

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
			return '<comment>' . static::DIFFERS . '</comment>';
		}

		return static::EQUAL;
	}//end verdict()
}//end class
