<?php

/**
 * Branch tests for the FoldIntoOrder repair step: unavailable services,
 * missing admins, unreadable schemas, failing saves, odd row shapes and
 * unparsable dates.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Repair
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Repair;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Shillinq\Kernel\Contracts\RegisterLocationInterface;
use OCA\Shillinq\Repair\FoldIntoOrder;
use OCP\IGroup;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Branch tests for FoldIntoOrder.
 */
#[CoversClass(\OCA\Shillinq\Repair\FoldIntoOrder::class)]
// phpcs:disable CustomSniffs.Functions.NamedParameters
final class FoldIntoOrderBranchesTest extends TestCase {

	/**
	 * Container mock.
	 *
	 * @var ContainerInterface&MockObject
	 */
	private ContainerInterface&MockObject $container;

	/**
	 * Logger mock.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * Group manager mock.
	 *
	 * @var IGroupManager&MockObject
	 */
	private IGroupManager&MockObject $groupManager;

	/**
	 * Output collecting warnings and infos.
	 *
	 * @var IOutput&MockObject
	 */
	private IOutput&MockObject $output;

	/**
	 * Collected output lines.
	 *
	 * @var array<int,string>
	 */
	private array $lines = [];

	/**
	 * Set up mocks with one admin user.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->container = $this->createMock(ContainerInterface::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->groupManager = $this->createMock(IGroupManager::class);
		$this->output = $this->createMock(IOutput::class);
		$lines = &$this->lines;
		$this->output->method('warning')->willReturnCallback(
			static function (string $message) use (&$lines): void {
				$lines[] = 'W ' . $message;
			}
		);
		$this->output->method('info')->willReturnCallback(
			static function (string $message) use (&$lines): void {
				$lines[] = 'I ' . $message;
			}
		);

	}//end setUp()

	/**
	 * Build the step with the given admin users.
	 *
	 * @param array<int,IUser>|null $admins Admin users, or null for no admin group.
	 *
	 * @return FoldIntoOrder
	 */
	private function step(?array $admins): FoldIntoOrder {
		$group = null;
		if ($admins !== null) {
			$group = $this->createMock(IGroup::class);
			$group->method('getUsers')->willReturn($admins);
		}

		$this->groupManager->method('get')->with('admin')->willReturn($group);
		$location = $this->createMock(RegisterLocationInterface::class);
		$location->method('getRegisterSlug')->willReturn('shillinq');

		return new FoldIntoOrder(
			registerLocation: $location,
			logger: $this->logger,
			groupManager: $this->groupManager,
			container: $this->container,
		);

	}//end step()

	/**
	 * A scriptable object service.
	 *
	 * @param array<string,array<int,mixed>> $rows      Rows per schema.
	 * @param array<string,bool>             $throwFind Schemas whose findAll() throws.
	 * @param array<string,bool>             $throwSave Order numbers whose save throws.
	 *
	 * @return object
	 */
	private function objectService(array $rows, array $throwFind = [], array $throwSave = []): object {
		// phpcs:disable Generic.Commenting.DocComment,Squiz.Commenting,PEAR.Commenting
		return new class($rows, $throwFind, $throwSave) {

			private string $schema = '';

			/** @var array<int,array<string,mixed>> */
			public array $saved = [];

			public function __construct(private array $rows, private array $throwFind, private array $throwSave) {
			}

			public function setRegister(string $register): static {
				return $this;
			}

			public function setSchema(string $schema): static {
				$this->schema = $schema;
				return $this;
			}

			public function findAll(array $params): array {
				if (isset($this->throwFind[$this->schema]) === true) {
					throw new RuntimeException('no table');
				}

				if ((int)($params['offset'] ?? 0) > 0) {
					return [];
				}

				return ($this->rows[$this->schema] ?? []);
			}

			public function saveObject(array $object, ObjectSaveOptions $options = new ObjectSaveOptions(), bool $_rbac = true, bool $_multitenancy = true): void {
				if (isset($this->throwSave[$object['orderNumber']]) === true) {
					throw new RuntimeException('save refused');
				}

				$this->saved[] = $object;
			}
		};
		// phpcs:enable Generic.Commenting.DocComment,Squiz.Commenting,PEAR.Commenting

	}//end objectService()

	/**
	 * An unavailable ObjectService warns and stops.
	 *
	 * @return void
	 */
	public function testUnavailableObjectServiceWarnsAndStops(): void {
		$this->container->method('get')->willThrowException(new RuntimeException('not registered'));

		$this->step([$this->createMock(IUser::class)])->run($this->output);

		self::assertSame(['W Shillinq: FoldIntoOrder — OpenRegister ObjectService unavailable: not registered'], $this->lines);

	}//end testUnavailableObjectServiceWarnsAndStops()

	/**
	 * An admin group without users skips the step.
	 *
	 * @return void
	 */
	public function testAdminGroupWithoutUsersSkips(): void {
		$service = $this->objectService(['Subsidie' => [['id' => 's-1']]]);
		$this->container->method('get')->willReturn($service);

		$this->step([])->run($this->output);

		self::assertSame(['W Shillinq: FoldIntoOrder — could not resolve an admin user; skipping (re-run after an admin exists).'], $this->lines);
		self::assertSame([], $service->saved);

	}//end testAdminGroupWithoutUsersSkips()

	/**
	 * Unreadable schemas are reported and skipped; malformed markers are
	 * ignored; a failing save is counted failed and logged.
	 *
	 * @return void
	 */
	public function testUnreadableSchemasMarkersAndFailingSave(): void {
		$service = $this->objectService(
			rows: [
				FoldIntoOrder::TARGET => [
					['migratedFrom' => 'not-an-array'],
					['migratedFrom' => ['schema' => 'Subsidie', 'key' => '']],
				],
				'Subsidie' => [['id' => 's-1', 'subsidyNumber' => 'SUB-1']],
			],
			throwFind: ['PurchaseOrder' => true, 'DBAOpdracht' => true],
			throwSave: ['SUB-1' => true]
		);
		$this->container->method('get')->willReturn($service);
		$this->logger->expects(self::once())->method('warning')->with(
			'Shillinq: FoldIntoOrder — fold failed',
			['schema' => 'Subsidie', 'key' => 'SUB-1', 'exception' => 'save refused']
		);

		$this->step([$this->createMock(IUser::class)])->run($this->output);

		self::assertSame(
			[
				'W Shillinq: FoldIntoOrder — Subsidie "SUB-1" fold failed: save refused',
				'I Shillinq: FoldIntoOrder — PurchaseOrder schema not available (no table); skipping.',
				'I Shillinq: FoldIntoOrder — DBAOpdracht schema not available (no table); skipping.',
				'I Shillinq: FoldIntoOrder — Subsidie: 0 migrated, 0 skipped, 1 failed.',
				'I Shillinq: FoldIntoOrder — PurchaseOrder: 0 migrated, 0 skipped, 0 failed.',
				'I Shillinq: FoldIntoOrder — DBAOpdracht: 0 migrated, 0 skipped, 0 failed.',
			],
			$this->lines
		);

	}//end testUnreadableSchemasMarkersAndFailingSave()

	/**
	 * Scalar rows have no id; plain objects fall back to their public
	 * properties; an entity without an id gets its uuid; blank and
	 * unparsable dates are dropped.
	 *
	 * @return void
	 */
	public function testOddRowShapesAndUnparsableDates(): void {
		$plain = new \stdClass();
		$plain->id = 'dba-plain';
		$plain->startDate = 'garbage';
		$plain->expectedEndDate = '  ';
		$plain->intakeDate = 'not a date';

		// phpcs:disable Generic.Commenting.DocComment,Squiz.Commenting,PEAR.Commenting
		$uuidEntity = new class {
			public function getObject(): array {
				return ['assignmentName' => 'Klus', 'startDate' => '2025-03-01'];
			}

			public function getUuid(): string {
				return 'uuid-7';
			}
		};
		$noUuidEntity = new class {
			public function getObject(): array {
				return ['assignmentName' => 'Anoniem'];
			}

			public function getUuid(): string {
				throw new RuntimeException('no uuid');
			}
		};
		// phpcs:enable Generic.Commenting.DocComment,Squiz.Commenting,PEAR.Commenting

		$service = $this->objectService(['DBAOpdracht' => ['scalar-row', $plain, $uuidEntity, $noUuidEntity]]);
		$this->container->method('get')->willReturn($service);

		$this->step([$this->createMock(IUser::class)])->run($this->output);

		self::assertSame(['DBA-dba-plain', 'DBA-uuid-7'], array_column($service->saved, 'orderNumber'));
		$plainOrder = $service->saved[0];
		self::assertArrayNotHasKey('orderDate', $plainOrder);
		self::assertArrayNotHasKey('endDate', $plainOrder);
		self::assertArrayNotHasKey('intakeDate', ($plainOrder['engagement'] ?? []));
		self::assertSame('2025-03-01T00:00:00+00:00', $service->saved[1]['orderDate']);
		self::assertContains('I Shillinq: FoldIntoOrder — DBAOpdracht: 2 migrated, 0 skipped, 2 failed.', $this->lines);
		self::assertSame(
			2,
			count(array_filter($this->lines, static fn (string $l): bool => $l === 'W Shillinq: FoldIntoOrder — DBAOpdracht row without a stable id; skipping.'))
		);

	}//end testOddRowShapesAndUnparsableDates()

	/**
	 * A builder that cannot build an Order for a row (returns null) makes the
	 * row count as failed, with a warning, and nothing is saved or marked seen.
	 *
	 * @return void
	 */
	public function testUnbuildableRowIsCountedFailed(): void {
		$service = $this->objectService(['Subsidie' => [['id' => 's-1']]]);
		$keys = [];
		$builder = static function (array $src, string $migrationKey) use (&$keys): ?array {
			$keys[] = $migrationKey;
			return null;
		};
		$seen = [];

		$method = new \ReflectionMethod(FoldIntoOrder::class, 'foldRows');
		$counts = $method->invokeArgs(
			$this->step([$this->createMock(IUser::class)]),
			[
				['objectService' => $service, 'registerSlug' => 'shillinq', 'admin' => $this->createMock(IUser::class), 'output' => $this->output],
				'Subsidie',
				$builder,
				&$seen,
			]
		);

		self::assertSame(['migrated' => 0, 'skipped' => 0, 'failed' => 1], $counts);
		self::assertCount(1, $keys);
		self::assertSame([], $service->saved);
		self::assertSame([], $seen);
		self::assertSame(['W Shillinq: FoldIntoOrder — Subsidie "' . $keys[0] . '": could not build an Order record; skipping.'], $this->lines);

	}//end testUnbuildableRowIsCountedFailed()
}//end class
