<?php

/**
 * Unit tests for how the InitializeSettings seeders handle seed files that are
 * missing, unreadable, invalid or empty.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Repair
 *
 * @author    Conduction Development Team <dev@conductio.nl>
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

require_once __DIR__ . '/Support/FunctionShadow.php';

use OCA\Shillinq\Tests\Support\DataSets;
use OCA\Shillinq\Repair\InitializeSettings;
use OCA\Shillinq\Service\BbvSeedService;
use OCA\Shillinq\Service\Migration\RevenueContractRenameMigrator;
use OCA\Shillinq\Service\SettingsService;
use OCA\Shillinq\Service\StatementManifestService;
use OCA\Shillinq\Tests\Unit\Repair\Support\FunctionShadow;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use ReflectionMethod;

/**
 * Seed-file edge cases of InitializeSettings, driven through reflection on the
 * private seeders with the filesystem answered per path by FunctionShadow.
 */
#[CoversClass(\OCA\Shillinq\Repair\InitializeSettings::class)]
#[UsesClass(\OCA\Shillinq\Service\Migration\RevenueContractRenameMigrator::class)]
class InitializeSettingsSeedFilesTest extends TestCase {

	/**
	 * Mock ContainerInterface.
	 *
	 * @var ContainerInterface&MockObject
	 */
	private ContainerInterface&MockObject $container;

	/**
	 * Mock IOutput recording every message.
	 *
	 * @var IOutput&MockObject
	 */
	private IOutput&MockObject $output;

	/**
	 * Info messages written to the output.
	 *
	 * @var array<int,string>
	 */
	private array $infos = [];

	/**
	 * Warning messages written to the output.
	 *
	 * @var array<int,string>
	 */
	private array $warnings = [];

	/**
	 * The repair step under test.
	 *
	 * @var InitializeSettings
	 */
	private InitializeSettings $repairStep;

	/**
	 * Set up test fixtures.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->container = $this->createMock(ContainerInterface::class);
		$this->output = $this->createMock(IOutput::class);
		$this->output->method('info')->willReturnCallback(
			function (string $message): void {
				$this->infos[] = $message;
			}
		);
		$this->output->method('warning')->willReturnCallback(
			function (string $message): void {
				$this->warnings[] = $message;
			}
		);

		$this->repairStep = new InitializeSettings(
			settingsService: $this->createMock(SettingsService::class),
			manifestService: $this->createMock(StatementManifestService::class),
			logger: $this->createMock(LoggerInterface::class),
			container: $this->container,
			bbvSeedService: $this->createMock(BbvSeedService::class),
			revenueContractMigrator: new RevenueContractRenameMigrator(),
		);

	}//end setUp()

	/**
	 * Drop every filesystem override.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		FunctionShadow::reset();
		parent::tearDown();

	}//end tearDown()

	/**
	 * Invoke a private method of the repair step.
	 *
	 * @param string $method  The method name.
	 * @param mixed  ...$args The arguments.
	 *
	 * @return mixed
	 */
	private function invoke(string $method, mixed ...$args): mixed {
		$reflection = new ReflectionMethod(InitializeSettings::class, $method);
		return $reflection->invoke($this->repairStep, ...$args);

	}//end invoke()

	/**
	 * Report the seed file with this basename as absent.
	 *
	 * @param string $basename The seed file name.
	 *
	 * @return void
	 */
	private function missing(string $basename): void {
		FunctionShadow::set(
			'file_exists',
			static fn (string $path): bool => basename($path) !== $basename && \file_exists($path)
		);

	}//end missing()

	/**
	 * Answer reads of the seed file with this basename with the given content.
	 *
	 * @param array<string,string|false> $contents Content (or false for unreadable) per basename.
	 *
	 * @return void
	 */
	private function contents(array $contents): void {
		FunctionShadow::set(
			'file_get_contents',
			static function (string $path, mixed ...$rest) use ($contents): string|false {
				if (array_key_exists(basename($path), $contents) === true) {
					return $contents[basename($path)];
				}

				return \file_get_contents($path, ...$rest);
			}
		);

	}//end contents()

	/**
	 * An object service that must never be touched.
	 *
	 * @return object
	 */
	private function untouchedObjectService(): object {
		// phpcs:disable Generic.Commenting.DocComment,Squiz.Commenting,PEAR.Commenting
		return new class {
			public function __call(string $name, array $args): mixed {
				throw new \LogicException('object service must not be used, got ' . $name);
			}
		};
		// phpcs:enable Generic.Commenting.DocComment,Squiz.Commenting,PEAR.Commenting

	}//end untouchedObjectService()

	/**
	 * Seed readers: [seeder, seed file, label, args-needed (consultancy), empty-file info line].
	 *
	 * @return array<string,array{0:string,1:string,2:string,3:bool,4:string}>
	 */
	public static function seeders(): array {
		return [
			'project templates' => [
				'seedConsultancyProjectTemplates',
				'project-templates.json',
				'project template',
				true,
				'Shillinq: project template seed file contains no projects, skipping',
			],
			'cost center templates' => [
				'seedConsultancyCostCenterTemplates',
				'cost-center-templates.json',
				'CostCenter',
				true,
				'Shillinq: CostCenter seed file contains no records, skipping',
			],
			'KOR thresholds' => [
				'seedKorThresholds',
				'kor-thresholds-2026.json',
				'KOR threshold',
				false,
				'Shillinq: KOR threshold seed file contains no thresholds, skipping',
			],
			'reimbursement policies' => [
				'seedReimbursementPolicies',
				'reimbursement-policies-2026.json',
				'ReimbursementPolicy',
				false,
				'Shillinq: ReimbursementPolicy seed file contains no policies, skipping',
			],
			'pass-through markup rules' => [
				'seedPassThroughMarkupRules',
				'passthrough-markup-rules-2026.json',
				'PassThroughMarkupRule',
				false,
				'Shillinq: PassThroughMarkupRule seed file contains no rules, skipping',
			],
		];

	}//end seeders()

	/**
	 * The first 4 columns of seeders().
	 *
	 * @return array<int|string, array<int, mixed>>
	 */
	public static function seedersLeading4(): array {
		return DataSets::leading(sets: self::seeders(), count: 4);
	}//end seedersLeading4()

	/**
	 * Run one seeder with or without the consultancy arguments.
	 *
	 * @param string $seeder      The seeder method.
	 * @param bool   $consultancy Whether it takes the object service, register and administration.
	 *
	 * @return void
	 */
	private function runSeeder(string $seeder, bool $consultancy): void {
		if ($consultancy === true) {
			$this->invoke(
				$seeder,
				[
					'output' => $this->output,
					'objectService' => $this->untouchedObjectService(),
					'registerSlug' => 'shillinq',
					'administrationId' => 'adm-1',
				]
			);
			return;
		}

		$this->invoke($seeder, $this->output);

	}//end runSeeder()

	/**
	 * A missing seed file is a warning and nothing is seeded.
	 *
	 * @param string $seeder      The seeder method.
	 * @param string $file        The seed file.
	 * @param string $label       The label in the messages.
	 * @param bool   $consultancy Whether it takes the consultancy arguments.
	 *
	 * @return void
	 */
	#[DataProvider('seedersLeading4')]
	public function testMissingSeedFileIsSkipped(string $seeder, string $file, string $label, bool $consultancy): void {
		$this->missing($file);

		$this->runSeeder($seeder, $consultancy);

		self::assertSame(['Shillinq: ' . $label . ' seed file not found, skipping'], $this->warnings);
		self::assertSame([], $this->infos);

	}//end testMissingSeedFileIsSkipped()

	/**
	 * An unreadable seed file is a warning and nothing is seeded.
	 *
	 * @param string $seeder      The seeder method.
	 * @param string $file        The seed file.
	 * @param string $label       The label in the messages.
	 * @param bool   $consultancy Whether it takes the consultancy arguments.
	 *
	 * @return void
	 */
	#[DataProvider('seedersLeading4')]
	public function testUnreadableSeedFileIsSkipped(string $seeder, string $file, string $label, bool $consultancy): void {
		$this->contents([$file => false]);

		$this->runSeeder($seeder, $consultancy);

		self::assertSame(['Shillinq: failed to read ' . $label . ' seed file, skipping'], $this->warnings);
		self::assertSame([], $this->infos);

	}//end testUnreadableSeedFileIsSkipped()

	/**
	 * A seed file that is not JSON is a warning naming the parse error.
	 *
	 * @param string $seeder      The seeder method.
	 * @param string $file        The seed file.
	 * @param string $label       The label in the messages.
	 * @param bool   $consultancy Whether it takes the consultancy arguments.
	 *
	 * @return void
	 */
	#[DataProvider('seedersLeading4')]
	public function testInvalidSeedFileIsSkipped(string $seeder, string $file, string $label, bool $consultancy): void {
		$this->contents([$file => '{"broken":']);

		$this->runSeeder($seeder, $consultancy);

		self::assertSame(['Shillinq: failed to parse ' . $label . ' seed file: Syntax error'], $this->warnings);
		self::assertSame([], $this->infos);

	}//end testInvalidSeedFileIsSkipped()

	/**
	 * A seed file without rows under its key is reported and nothing is seeded.
	 *
	 * @param string $seeder      The seeder method.
	 * @param string $file        The seed file.
	 * @param string $label       The label in the messages.
	 * @param bool   $consultancy Whether it takes the consultancy arguments.
	 * @param string $emptyLine   The info line for an empty file.
	 *
	 * @return void
	 */
	#[DataProvider('seeders')]
	public function testEmptySeedFileIsSkipped(string $seeder, string $file, string $label, bool $consultancy, string $emptyLine): void {
		$this->contents([$file => '{"unrelated": [1]}']);

		$this->runSeeder($seeder, $consultancy);

		self::assertSame([$emptyLine], $this->infos);
		self::assertSame([], $this->warnings);

	}//end testEmptySeedFileIsSkipped()

	/**
	 * Without the SBR mapping seed dir nothing is looked up.
	 *
	 * @return void
	 */
	public function testSbrMappingsSkipWithoutSeedDir(): void {
		FunctionShadow::set(
			'is_dir',
			static fn (string $path): bool => basename($path) !== 'sbr-mappings' && \is_dir($path)
		);
		$this->container->expects(self::never())->method('get');

		$this->invoke('seedSbrMappings', $this->output);

		self::assertSame(['Shillinq: SBR/XBRL mapping seed dir not present, skipping'], $this->infos);
		self::assertSame([], $this->warnings);

	}//end testSbrMappingsSkipWithoutSeedDir()

	/**
	 * An SBR mapping seed dir without JSON files (or a failing glob) seeds nothing.
	 *
	 * @return void
	 */
	public function testSbrMappingsSkipWhenSeedDirIsEmpty(): void {
		$patterns = [];
		FunctionShadow::set(
			'glob',
			static function (string $pattern) use (&$patterns): array|false {
				$patterns[] = $pattern;
				return (count($patterns) === 1) ? [] : false;
			}
		);
		$this->container->expects(self::never())->method('get');

		$this->invoke('seedSbrMappings', $this->output);
		$this->invoke('seedSbrMappings', $this->output);

		self::assertSame(
			[
				'Shillinq: SBR/XBRL mapping seed dir empty, skipping',
				'Shillinq: SBR/XBRL mapping seed dir empty, skipping',
			],
			$this->infos
		);
		self::assertStringEndsWith('/Settings/seeds/sbr-mappings/*.json', $patterns[0]);

	}//end testSbrMappingsSkipWhenSeedDirIsEmpty()

	/**
	 * Unreadable, unparsable and mapping-less SBR seed files are counted failed
	 * and never reach the mapper; a good one is still created.
	 *
	 * @return void
	 */
	public function testSbrMappingsCountUnusableSeedFilesAsFailed(): void {
		$dir = '/seeds/sbr-mappings';
		FunctionShadow::set(
			'glob',
			static fn (): array => [$dir . '/unreadable.json', $dir . '/broken.json', $dir . '/no-block.json', $dir . '/good.json']
		);
		$this->contents(
			[
				'unreadable.json' => false,
				'broken.json' => 'not json',
				'no-block.json' => '{"mapping": "flat"}',
				'good.json' => '{"mapping": {"slug": "map-good", "name": "Good", "records": [{"a": 1}]}}',
			]
		);
		// phpcs:disable Generic.Commenting.DocComment,Squiz.Commenting,PEAR.Commenting
		$mapper = new class {
			public array $refs = [];

			public array $created = [];

			public function findByRef(string $ref): array {
				$this->refs[] = $ref;
				return [];
			}

			public function createFromArray(array $data): void {
				$this->created[] = $data;
			}
		};
		// phpcs:enable Generic.Commenting.DocComment,Squiz.Commenting,PEAR.Commenting
		$this->container->method('get')->with('OCA\OpenRegister\Db\MappingMapper')->willReturn($mapper);

		$this->invoke('seedSbrMappings', $this->output);

		self::assertSame(
			[
				'Shillinq: failed to read SBR mapping seed unreadable.json',
				'Shillinq: failed to parse SBR mapping seed broken.json: Syntax error',
				'Shillinq: SBR mapping seed no-block.json has no `mapping` block, skipping',
			],
			$this->warnings
		);
		self::assertSame(['Shillinq: SBR/XBRL mappings seeded: 1 created, 0 skipped (already exist), 3 failed.'], $this->infos);
		self::assertSame(['map-good'], $mapper->refs);
		self::assertSame('Good', $mapper->created[0]['name']);
		self::assertSame([['a' => 1]], $mapper->created[0]['mapping']);

	}//end testSbrMappingsCountUnusableSeedFilesAsFailed()
}//end class
