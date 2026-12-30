<?php

/**
 * Unit tests for `occ shillinq:hours:seed-humaniq`.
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

use OCA\Shillinq\Command\HoursSeedHumaniqCommand;
use OCA\Shillinq\Service\HrmqCostRateAdapter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * The example-set hours are copied into humaniq once, and only on request.
 */
#[CoversClass(\OCA\Shillinq\Command\HoursSeedHumaniqCommand::class)]
final class HoursSeedHumaniqCommandTest extends TestCase {

	/**
	 * The entries written to humaniq.
	 *
	 * @var list<array<string, mixed>>
	 */
	public array $saved = [];

	/**
	 * The access scope of each write.
	 *
	 * @var list<array{rbac: bool, multitenancy: bool}>
	 */
	public array $scopes = [];

	/**
	 * The uuid of the humaniq employee linked to consultant-1.
	 */
	private const EMPLOYEE = '7a1c2e4b-0d3f-4b8a-9c6e-1f2a3b4c5d6e';

	/**
	 * A tester over UrenRegistratie rows and the humaniq rows already seeded.
	 *
	 * @param list<array<string, mixed>>|null $rows      The UrenRegistratie rows, null when unreadable.
	 * @param list<array<string, mixed>>      $seeded    The humaniq rows an earlier run wrote.
	 * @param list<array<string, mixed>>|null $employees The humaniq employees; null links consultant-1.
	 *
	 * @return CommandTester
	 */
	private function tester(?array $rows, array $seeded = [], ?array $employees = null): CommandTester {
		$employees ??= [['@self' => ['id' => self::EMPLOYEE], 'nextcloudUserId' => 'consultant-1']];
		$objectService = new class($rows, $seeded, $employees, $this) {
			/**
			 * The register the next call reads.
			 *
			 * @var string
			 */
			private string $register = '';

			/**
			 * The schema the next call reads.
			 *
			 * @var string
			 */
			private string $schema = '';

			/**
			 * @param list<array<string, mixed>>|null $rows   The rows.
			 * @param list<array<string, mixed>>      $seeded    The seeded rows.
			 * @param list<array<string, mixed>>      $employees The humaniq employees.
			 * @param HoursSeedHumaniqCommandTest     $test      The test, to record saves.
			 */
			public function __construct(private ?array $rows, private array $seeded, private array $employees, private HoursSeedHumaniqCommandTest $test) {
			}

			/**
			 * @param string $register The register.
			 *
			 * @return self
			 */
			public function setRegister(string $register): self {
				$this->register = $register;
				return $this;
			}

			/**
			 * @param string $schema The schema.
			 *
			 * @return self
			 */
			public function setSchema(string $schema): self {
				$this->schema = $schema;
				return $this;
			}

			/**
			 * @param array<string, mixed> $config The query.
			 *
			 * @return list<array<string, mixed>>
			 */
			public function findAll(array $config): array {
				if ($this->register === 'shillinq') {
					if ($this->rows === null) {
						throw new RuntimeException('register down');
					}

					return array_slice($this->rows, (int)$config['offset'], (int)$config['limit']);
				}

				if ($this->schema === 'Employee') {
					return array_slice($this->employees, (int)$config['offset'], (int)$config['limit']);
				}

				$seeded = array_values(
					array_filter(
						$this->seeded,
						static fn (array $row): bool => ($row['origin'] ?? '') === ($config['filters']['origin'] ?? null)
					)
				);

				return array_slice($seeded, (int)$config['offset'], (int)$config['limit']);
			}

			/**
			 * @param array<string, mixed> $object        The object to save.
			 * @param bool                 $_rbac         Whether the save is scoped to the current user's rights.
			 * @param bool                 $_multitenancy Whether the save is scoped to the current organisation.
			 *
			 * @return array<string, mixed>
			 */
			public function saveObject(array $object, bool $_rbac=true, bool $_multitenancy=true): array {
				$this->test->saved[] = $object;
				$this->test->scopes[] = ['rbac' => $_rbac, 'multitenancy' => $_multitenancy];
				return $object;
			}
		};
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($objectService);

		$adapter = $this->createMock(HrmqCostRateAdapter::class);
		$adapter->method('registerSlug')->willReturn('humaniq');

		return new CommandTester(new HoursSeedHumaniqCommand(container: $container, humaniq: $adapter));
	}//end tester()

	/**
	 * A row of the example set.
	 *
	 * @param string $uuid  The row uuid.
	 * @param float  $hours The hours.
	 *
	 * @return array<string, mixed>
	 */
	private function row(string $uuid, float $hours): array {
		return [
			'uuid'             => $uuid,
			'administrationId' => 'adm-1',
			'personId'         => 'consultant-1',
			'date'             => '2026-03-02',
			'hours'            => $hours,
			'description'      => 'Build',
			'wbsoTagId'        => 'tag-1',
		];
	}//end row()

	/**
	 * Without --apply the missing rows are listed and nothing is written.
	 *
	 * @return void
	 */
	public function testDryRunWritesNothing(): void {
		$tester = $this->tester([$this->row('u-1', 2.0)]);

		$this->assertSame(0, $tester->execute([]));
		$this->assertSame([], $this->saved);
		$this->assertStringContainsString('would write adm-1 consultant-1', $tester->getDisplay());
		$this->assertStringContainsString('1 to write (use --apply)', $tester->getDisplay());
	}//end testDryRunWritesNothing()

	/**
	 * With --apply every missing row becomes one approved humaniq entry that names its source.
	 *
	 * @return void
	 */
	public function testApplyWritesOneEntryPerRow(): void {
		$tester = $this->tester([$this->row('u-1', 2.0), $this->row('u-2', 1.5)]);

		$this->assertSame(0, $tester->execute(['--apply' => true]));
		$this->assertCount(2, $this->saved);
		$this->assertSame(self::EMPLOYEE, $this->saved[0]['employeeId'], 'the Nextcloud user becomes the linked employee uuid');
		$this->assertSame(2.0, $this->saved[0]['hours']);
		$this->assertSame('approved', $this->saved[0]['approvalState']);
		$this->assertSame('migration', $this->saved[0]['origin']);
		$this->assertSame('shillinq:UrenRegistratie:u-2', $this->saved[1]['sourceRef']);
		$this->assertTrue($this->saved[0]['wbso']);
		$this->assertStringContainsString('2 written', $tester->getDisplay());
	}//end testApplyWritesOneEntryPerRow()

	/**
	 * The write is unscoped like the reads, because occ runs without a user.
	 *
	 * @return void
	 */
	public function testApplyWritesWithoutUserScope(): void {
		$tester = $this->tester([$this->row('u-1', 2.0)]);

		$this->assertSame(0, $tester->execute(['--apply' => true]));
		$this->assertSame([['rbac' => false, 'multitenancy' => false]], $this->scopes);
	}//end testApplyWritesWithoutUserScope()

	/**
	 * A row whose user has no linked humaniq employee is listed and not written.
	 *
	 * @return void
	 */
	public function testRowWithoutLinkedEmployeeIsSkipped(): void {
		$tester = $this->tester([$this->row('u-1', 2.0)], [], [['@self' => ['id' => self::EMPLOYEE], 'nextcloudUserId' => 'someone-else']]);

		$this->assertSame(0, $tester->execute(['--apply' => true]));
		$this->assertSame([], $this->saved);
		$this->assertStringContainsString('skip adm-1 consultant-1: no humaniq employee is linked to this user', $tester->getDisplay());
		$this->assertStringContainsString('0 written, 0 already in humaniq, 1 without a linked employee', $tester->getDisplay());
	}//end testRowWithoutLinkedEmployeeIsSkipped()

	/**
	 * A row an earlier run already copied is not written again.
	 *
	 * @return void
	 */
	public function testSecondRunWritesNothing(): void {
		$tester = $this->tester(
			[$this->row('u-1', 2.0), $this->row('u-2', 1.5)],
			[['sourceRef' => 'shillinq:UrenRegistratie:u-1', 'origin' => 'migration'], ['sourceRef' => 'legacy:u-2', 'origin' => 'migration']]
		);

		$this->assertSame(0, $tester->execute(['--apply' => true]));
		$this->assertCount(1, $this->saved);
		$this->assertSame('shillinq:UrenRegistratie:u-2', $this->saved[0]['sourceRef']);
		$this->assertStringContainsString('1 written, 1 already in humaniq', $tester->getDisplay());
	}//end testSecondRunWritesNothing()

	/**
	 * A row without a person, a date or numeric hours is skipped.
	 *
	 * @return void
	 */
	public function testIncompleteRowIsSkipped(): void {
		$tester = $this->tester([['uuid' => 'u-1', 'administrationId' => 'adm-1', 'date' => '2026-03-02', 'hours' => 'x']]);

		$this->assertSame(0, $tester->execute(['--apply' => true]));
		$this->assertSame([], $this->saved);
	}//end testIncompleteRowIsSkipped()

	/**
	 * An unreadable register exits 1 and names the reason.
	 *
	 * @return void
	 */
	public function testUnreadableRegisterExitsOne(): void {
		$tester = $this->tester(null);

		$this->assertSame(1, $tester->execute(['--apply' => true]));
		$this->assertStringContainsString('could not seed humaniq: register down', $tester->getDisplay());
	}//end testUnreadableRegisterExitsOne()
}//end class
