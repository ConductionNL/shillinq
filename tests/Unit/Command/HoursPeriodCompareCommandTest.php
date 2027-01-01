<?php

/**
 * Unit tests for `occ shillinq:hours:compare-period`.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Command
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/hours-to-humaniq/specs/hours-to-humaniq/spec.md#requirement-req-h2h-003--statutory-hour-counts-are-proven-before-cutover
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters

namespace OCA\Shillinq\Tests\Unit\Command;

use OCA\Shillinq\Command\HoursPeriodCompareCommand;
use OCA\Shillinq\Service\HumaniqHoursReader;
use OCA\Shillinq\Service\PeriodHoursCutoverComparison;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * The side-by-side proof printed per administration and person.
 */
#[CoversClass(\OCA\Shillinq\Command\HoursPeriodCompareCommand::class)]
#[CoversClass(\OCA\Shillinq\Command\HoursCutoverCompareCommand::class)]
#[UsesClass(\OCA\Shillinq\Service\PeriodHoursCutoverComparison::class)]
final class HoursPeriodCompareCommandTest extends TestCase {

	/**
	 * The UrenRegistratie filters each read was given.
	 *
	 * @var list<array<string, mixed>>
	 */
	public array $filters = [];

	/**
	 * The humaniq reads, as `administration from..until`.
	 *
	 * @var list<string>
	 */
	public array $asked = [];

	/**
	 * A tester over UrenRegistratie rows and humaniq answers per administration.
	 *
	 * @param list<array<string, mixed>>|null                        $rows    The UrenRegistratie rows, null when unreadable.
	 * @param array<string, array<string, array<string, mixed>>|null> $humaniq Humaniq's answer per administration.
	 *
	 * @return CommandTester
	 */
	private function tester(?array $rows, array $humaniq): CommandTester {
		$objectService = new class($rows, $this) {
			/**
			 * @param list<array<string, mixed>>|null $rows The rows.
			 * @param HoursPeriodCompareCommandTest   $test The test, to record the filters.
			 */
			public function __construct(private ?array $rows, private HoursPeriodCompareCommandTest $test) {
			}

			/**
			 * @param string $register The register.
			 *
			 * @return self
			 */
			public function setRegister(string $register): self {
				return $this;
			}

			/**
			 * @param string $schema The schema.
			 *
			 * @return self
			 */
			public function setSchema(string $schema): self {
				return $this;
			}

			/**
			 * @param array<string, mixed> $config The query.
			 *
			 * @return list<array<string, mixed>>
			 */
			public function findAll(array $config): array {
				$this->test->filters[] = $config['filters'];
				if ($this->rows === null) {
					throw new RuntimeException('register down');
				}

				return array_slice($this->rows, (int)$config['offset'], (int)$config['limit']);
			}
		};
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($objectService);

		$reader = $this->createMock(HumaniqHoursReader::class);
		$reader->method('entriesInPeriod')->willReturnCallback(
			function (string $administrationId, string $from, string $until) use ($humaniq): ?array {
				$this->asked[] = $administrationId . ' ' . $from . '..' . $until;
				if (array_key_exists($administrationId, $humaniq) === false) {
					return [];
				}

				return $humaniq[$administrationId];
			}
		);

		return new CommandTester(
			new HoursPeriodCompareCommand(
				container: $container,
				humaniq: $reader,
				comparison: new PeriodHoursCutoverComparison()
			)
		);
	}//end tester()

	/**
	 * Equal sides in every administration exit 0, one humaniq read each over the period.
	 *
	 * @return void
	 */
	public function testEqualSidesExitZero(): void {
		$tester = $this->tester(
			[
				['administrationId' => 'adm-2', 'personId' => 'user-bram', 'date' => '2026-02-02', 'hours' => 3],
				['administrationId' => 'adm-1', 'personId' => 'user-anna', 'date' => '2026-01-05', 'hours' => 7.5],
				['personId' => 'user-nobody', 'date' => '2026-01-05', 'hours' => 1],
			],
			[
				'adm-1' => [['personId' => 'user-anna', 'date' => '2026-01-05', 'hours' => 7.5, 'approvalState' => 'approved']],
				'adm-2' => [['personId' => 'user-bram', 'date' => '2026-02-02', 'hours' => 3.0, 'approvalState' => 'approved']],
			]
		);

		self::assertSame(0, $tester->execute(['--from' => '2026-01-01', '--until' => '2026-06-30']));
		self::assertSame(['adm-1 2026-01-01..2026-06-30', 'adm-2 2026-01-01..2026-06-30'], $this->asked);
		self::assertSame(['date' => ['gte' => '2026-01-01', 'lte' => '2026-06-30']], $this->filters[0]);
		self::assertSame(
			"adm-1 user-anna: UrenRegistratie 1 entries 7.50 hours, humaniq 1 entries 7.50 hours, equal\n"
			. "adm-2 user-bram: UrenRegistratie 1 entries 3.00 hours, humaniq 1 entries 3.00 hours, equal\n"
			. "Every side is equal.\n",
			$tester->getDisplay()
		);
	}//end testEqualSidesExitZero()

	/**
	 * A side that differs exits 1 and names the person.
	 *
	 * @return void
	 */
	public function testADifferenceExitsOne(): void {
		$tester = $this->tester(
			[['administrationId' => 'adm-1', 'personId' => 'user-anna', 'date' => '2026-01-05', 'hours' => 8]],
			['adm-1' => [['personId' => 'user-anna', 'date' => '2026-01-05', 'hours' => 7.0, 'approvalState' => 'approved']]]
		);

		self::assertSame(1, $tester->execute(['--from' => '2026-01-01', '--until' => '2026-12-31']));
		self::assertStringContainsString(
			'adm-1 user-anna: UrenRegistratie 1 entries 8.00 hours, humaniq 1 entries 7.00 hours, DIFFERENT',
			$tester->getDisplay()
		);
		self::assertStringContainsString('must keep reading UrenRegistratie', $tester->getDisplay());
	}//end testADifferenceExitsOne()

	/**
	 * While humaniq does not answer nothing is proven: exit 2, never zero hours.
	 *
	 * @return void
	 */
	public function testAnUnansweredHumaniqIsUnproven(): void {
		$tester = $this->tester(
			[['administrationId' => 'adm-1', 'personId' => 'user-anna', 'date' => '2026-01-05', 'hours' => 8]],
			['adm-1' => null]
		);

		self::assertSame(HoursPeriodCompareCommand::UNPROVEN, $tester->execute(['--from' => '2026-01-01', '--until' => '2026-12-31']));
		self::assertStringContainsString('adm-1: humaniq did not answer, nothing compared', $tester->getDisplay());
		self::assertStringContainsString('Not proven', $tester->getDisplay());
		self::assertStringNotContainsString('0.00 hours', $tester->getDisplay());
	}//end testAnUnansweredHumaniqIsUnproven()

	/**
	 * An unanswered administration outweighs a difference in another: exit 2.
	 *
	 * @return void
	 */
	public function testAnUnansweredAdministrationOutweighsADifference(): void {
		$tester = $this->tester(
			[
				['administrationId' => 'adm-1', 'personId' => 'user-anna', 'date' => '2026-01-05', 'hours' => 8],
				['administrationId' => 'adm-2', 'personId' => 'user-bram', 'date' => '2026-01-05', 'hours' => 8],
				['administrationId' => 'adm-3', 'personId' => 'user-cor', 'date' => '2026-01-05', 'hours' => 8],
			],
			[
				'adm-1' => [['personId' => 'user-anna', 'date' => '2026-01-05', 'hours' => 6.0, 'approvalState' => 'approved']],
				'adm-2' => null,
				'adm-3' => [['personId' => 'user-cor', 'date' => '2026-01-05', 'hours' => 1.0, 'approvalState' => 'approved']],
			]
		);

		self::assertSame(HoursPeriodCompareCommand::UNPROVEN, $tester->execute(['--from' => '2026-01-01', '--until' => '2026-12-31']));
		self::assertSame(['adm-1 2026-01-01..2026-12-31', 'adm-2 2026-01-01..2026-12-31', 'adm-3 2026-01-01..2026-12-31'], $this->asked);
		self::assertStringContainsString('adm-3 user-cor:', $tester->getDisplay());
		self::assertStringContainsString('Not proven', $tester->getDisplay());
	}//end testAnUnansweredAdministrationOutweighsADifference()

	/**
	 * A missing, malformed, impossible or reversed period exits 1 without reading.
	 *
	 * @return void
	 */
	public function testAnInvalidPeriodExitsOne(): void {
		$periods = [
			[],
			['--from' => '2026-01-01'],
			['--from' => '2026-1-1', '--until' => '2026-12-31'],
			['--from' => '2026-02-30', '--until' => '2026-12-31'],
			['--from' => '2026-12-31', '--until' => '2026-01-01'],
		];
		foreach ($periods as $period) {
			$tester = $this->tester([], []);
			self::assertSame(1, $tester->execute($period));
			self::assertStringContainsString('--from and --until must be days', $tester->getDisplay());
		}

		self::assertSame([], $this->filters);
		self::assertSame([], $this->asked);
	}//end testAnInvalidPeriodExitsOne()

	/**
	 * An unreadable register exits 1 without asking humaniq.
	 *
	 * @return void
	 */
	public function testAnUnreadableRegisterExitsOne(): void {
		$tester = $this->tester(null, []);

		self::assertSame(1, $tester->execute(['--from' => '2026-01-01', '--until' => '2026-12-31']));
		self::assertStringContainsString('could not read UrenRegistratie: register down', $tester->getDisplay());
		self::assertSame([], $this->asked);
	}//end testAnUnreadableRegisterExitsOne()

	/**
	 * The command is named for what it does.
	 *
	 * @return void
	 */
	public function testTheCommandIsNamed(): void {
		$command = new HoursPeriodCompareCommand(
			container: $this->createMock(ContainerInterface::class),
			humaniq: $this->createMock(HumaniqHoursReader::class),
			comparison: new PeriodHoursCutoverComparison()
		);

		self::assertSame('shillinq:hours:compare-period', $command->getName());
	}//end testTheCommandIsNamed()
}//end class
