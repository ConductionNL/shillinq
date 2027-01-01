<?php

/**
 * Unit tests for `occ shillinq:hours:compare-urencriterium`.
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

use OCA\Shillinq\Command\HoursUrencriteriumCompareCommand;
use OCA\Shillinq\Guard\UrencriteriumGuard;
use OCA\Shillinq\Service\HumaniqHoursReader;
use OCA\Shillinq\Service\UrencriteriumCutoverComparison;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;
use RuntimeException;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * The side-by-side proof printed per administration and person.
 */
#[CoversClass(\OCA\Shillinq\Command\HoursUrencriteriumCompareCommand::class)]
#[UsesClass(\OCA\Shillinq\Command\HoursCutoverCompareCommand::class)]
#[UsesClass(\OCA\Shillinq\Service\UrencriteriumCutoverComparison::class)]
#[UsesClass(\OCA\Shillinq\Guard\UrencriteriumGuard::class)]
#[UsesClass(\OCA\Shillinq\Service\HumaniqGuardRecords::class)]
final class HoursUrencriteriumCompareCommandTest extends TestCase {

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
		$objectService = new class($rows) {
			/**
			 * @param list<array<string, mixed>>|null $rows The rows.
			 */
			public function __construct(private ?array $rows) {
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
			new HoursUrencriteriumCompareCommand(
				container: $container,
				humaniq: $reader,
				comparison: new UrencriteriumCutoverComparison(new UrencriteriumGuard(new NullLogger()))
			)
		);
	}//end tester()

	/**
	 * Equal counts in every administration exit 0, one humaniq read each.
	 *
	 * @return void
	 */
	public function testEqualCountsExitZero(): void {
		$tester = $this->tester(
			[
				['administrationId' => 'adm-2', 'personId' => 'user-bram', 'workDate' => '2026-02-02', 'hours' => 3],
				['administrationId' => 'adm-1', 'personId' => 'user-anna', 'workDate' => '2026-01-05', 'hours' => 7.5],
				['personId' => 'user-nobody', 'workDate' => '2026-01-05', 'hours' => 1],
			],
			[
				'adm-1' => [['personId' => 'user-anna', 'date' => '2026-01-05', 'hours' => 7.5, 'approvalState' => 'approved']],
				'adm-2' => [['personId' => 'user-bram', 'date' => '2026-02-02', 'hours' => 3.0, 'approvalState' => 'approved']],
			]
		);

		self::assertSame(0, $tester->execute(['--year' => '2026']));
		self::assertSame(['adm-1 2026-01-01..2026-12-31', 'adm-2 2026-01-01..2026-12-31'], $this->asked);
		self::assertSame(
			"adm-1 user-anna: UrenRegistratie 7.50, humaniq 7.50, equal\n"
			. "adm-2 user-bram: UrenRegistratie 3.00, humaniq 3.00, equal\n"
			. "Every count is equal.\n",
			$tester->getDisplay()
		);
	}//end testEqualCountsExitZero()

	/**
	 * A count that differs exits 1 and names the person.
	 *
	 * @return void
	 */
	public function testADifferenceExitsOne(): void {
		$tester = $this->tester(
			[['administrationId' => 'adm-1', 'personId' => 'user-anna', 'workDate' => '2026-01-05', 'hours' => 8]],
			['adm-1' => [['personId' => 'user-anna', 'date' => '2026-01-05', 'hours' => 7.0, 'approvalState' => 'approved']]]
		);

		self::assertSame(1, $tester->execute(['--year' => '2026']));
		self::assertStringContainsString('adm-1 user-anna: UrenRegistratie 8.00, humaniq 7.00, DIFFERENT', $tester->getDisplay());
		self::assertStringContainsString('must keep reading UrenRegistratie', $tester->getDisplay());
	}//end testADifferenceExitsOne()

	/**
	 * While humaniq does not answer nothing is proven: exit 2, never a zero count.
	 *
	 * @return void
	 */
	public function testAnUnansweredHumaniqIsUnproven(): void {
		$tester = $this->tester(
			[['administrationId' => 'adm-1', 'personId' => 'user-anna', 'workDate' => '2026-01-05', 'hours' => 8]],
			['adm-1' => null]
		);

		self::assertSame(HoursUrencriteriumCompareCommand::UNPROVEN, $tester->execute(['--year' => '2026']));
		self::assertStringContainsString('adm-1: humaniq did not answer, nothing compared', $tester->getDisplay());
		self::assertStringNotContainsString('humaniq 0.00', $tester->getDisplay());
	}//end testAnUnansweredHumaniqIsUnproven()

	/**
	 * A missing year, or an unreadable register, exits 1 without comparing.
	 *
	 * @return void
	 */
	public function testAMissingYearOrAnUnreadableRegisterExitsOne(): void {
		$tester = $this->tester([], []);
		self::assertSame(1, $tester->execute([]));
		self::assertStringContainsString('--year must be a calendar year', $tester->getDisplay());

		$tester = $this->tester(null, []);
		self::assertSame(1, $tester->execute(['--year' => '2026']));
		self::assertStringContainsString('could not read UrenRegistratie: register down', $tester->getDisplay());
		self::assertSame([], $this->asked);
	}//end testAMissingYearOrAnUnreadableRegisterExitsOne()

	/**
	 * Spec zzp-urencriterium-tracker (hours-to-humaniq delta), "An identical
	 * year allows the cutover": both sources count 1,312 hours for Femke Jansen
	 * in 2026, so the comparison exits 0 for that administration.
	 *
	 * @return void
	 */
	public function testAnIdenticalYearAllowsTheCutover(): void {
		$registered = [];
		$humaniq = [];
		foreach (range(1, 164) as $day) {
			$date = date('Y-m-d', strtotime('2026-01-01 +' . ($day - 1) . ' days'));
			$registered[] = ['administrationId' => 'adm-femke', 'personId' => 'femke-jansen', 'workDate' => $date, 'hours' => 8];
			$humaniq[] = ['personId' => 'femke-jansen', 'date' => $date, 'hours' => 8.0, 'approvalState' => 'approved'];
		}

		$tester = $this->tester($registered, ['adm-femke' => $humaniq]);

		self::assertSame(0, $tester->execute(['--year' => '2026']));
		self::assertSame(
			"adm-femke femke-jansen: UrenRegistratie 1312.00, humaniq 1312.00, equal\n"
			. "Every count is equal.\n",
			$tester->getDisplay()
		);
	}//end testAnIdenticalYearAllowsTheCutover()

	/**
	 * Spec zzp-urencriterium-tracker (hours-to-humaniq delta), "One differing
	 * person blocks it": humaniq holds a rejected entry of 8 hours that
	 * UrenRegistratie counts as approved, so the comparison exits 1, names the
	 * person with both counts and says the guard keeps reading UrenRegistratie.
	 *
	 * @return void
	 */
	public function testOneDifferingPersonBlocksTheCutover(): void {
		$tester = $this->tester(
			[
				['administrationId' => 'adm-1', 'personId' => 'user-anna', 'workDate' => '2026-03-02', 'hours' => 8],
				['administrationId' => 'adm-1', 'personId' => 'user-bram', 'workDate' => '2026-03-02', 'hours' => 6],
				['administrationId' => 'adm-1', 'personId' => 'user-bram', 'workDate' => '2026-03-03', 'hours' => 8],
			],
			[
				'adm-1' => [
					['personId' => 'user-anna', 'date' => '2026-03-02', 'hours' => 8.0, 'approvalState' => 'approved'],
					['personId' => 'user-bram', 'date' => '2026-03-02', 'hours' => 6.0, 'approvalState' => 'approved'],
					['personId' => 'user-bram', 'date' => '2026-03-03', 'hours' => 8.0, 'approvalState' => 'rejected'],
				],
			]
		);

		self::assertSame(1, $tester->execute(['--year' => '2026']));
		$display = $tester->getDisplay();
		self::assertStringContainsString('adm-1 user-anna: UrenRegistratie 8.00, humaniq 8.00, equal', $display);
		self::assertStringContainsString('adm-1 user-bram: UrenRegistratie 14.00, humaniq 6.00, DIFFERENT', $display);
		self::assertStringContainsString('the urencriterium guard must keep reading UrenRegistratie', $display);
		self::assertStringNotContainsString('Every count is equal', $display);
	}//end testOneDifferingPersonBlocksTheCutover()

	/**
	 * The command is named for what it does.
	 *
	 * @return void
	 */
	public function testTheCommandIsNamed(): void {
		$command = new HoursUrencriteriumCompareCommand(
			container: $this->createMock(ContainerInterface::class),
			humaniq: $this->createMock(HumaniqHoursReader::class),
			comparison: new UrencriteriumCutoverComparison(new UrencriteriumGuard(new NullLogger()))
		);

		self::assertSame('shillinq:hours:compare-urencriterium', $command->getName());
	}//end testTheCommandIsNamed()
}//end class
