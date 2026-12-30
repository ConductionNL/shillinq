<?php

/**
 * Unit tests for the individual seeders of the InitializeSettings repair step.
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

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Shillinq\Kernel\Contracts\RevenueContractRenameMigratorInterface;
use OCA\Shillinq\Repair\InitializeSettings;
use OCA\Shillinq\Service\BbvSeedService;
use OCA\Shillinq\Service\Migration\RevenueContractRenameMigrator;
use OCA\Shillinq\Service\SettingsService;
use OCA\Shillinq\Service\StatementManifestService;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use OCA\Shillinq\Util\ObjectRows;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Seeder-level tests for InitializeSettings: success, failure and skip
 * branches of every seeder, driven through reflection on the private steps.
 */
#[CoversClass(\OCA\Shillinq\Repair\InitializeSettings::class)]
#[UsesClass(\OCA\Shillinq\Service\Migration\RevenueContractRenameMigrator::class)]
#[UsesClass(ObjectRows::class)]
class InitializeSettingsSeedersTest extends TestCase {

	/**
	 * Mock SettingsService.
	 *
	 * @var SettingsService&MockObject
	 */
	private SettingsService&MockObject $settingsService;

	/**
	 * Mock BbvSeedService.
	 *
	 * @var BbvSeedService&MockObject
	 */
	private BbvSeedService&MockObject $bbvSeedService;

	/**
	 * Mock StatementManifestService.
	 *
	 * @var StatementManifestService&MockObject
	 */
	private StatementManifestService&MockObject $manifestService;

	/**
	 * Mock ContainerInterface.
	 *
	 * @var ContainerInterface&MockObject
	 */
	private ContainerInterface&MockObject $container;

	/**
	 * Mock LoggerInterface.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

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

		$this->settingsService = $this->createMock(SettingsService::class);
		$this->bbvSeedService = $this->createMock(BbvSeedService::class);
		$this->manifestService = $this->createMock(StatementManifestService::class);
		$this->container = $this->createMock(ContainerInterface::class);
		$this->logger = $this->createMock(LoggerInterface::class);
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

		$this->repairStep = $this->makeStep(migrator: new RevenueContractRenameMigrator());

	}//end setUp()

	/**
	 * Clean up the APP_ENV variable some tests set.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		putenv('APP_ENV');
		parent::tearDown();

	}//end tearDown()

	/**
	 * Build the repair step with the shared mocks and the given migrator.
	 *
	 * @param RevenueContractRenameMigratorInterface $migrator The migrator to inject.
	 *
	 * @return InitializeSettings
	 */
	private function makeStep(RevenueContractRenameMigratorInterface $migrator): InitializeSettings {
		return new InitializeSettings(
			settingsService: $this->settingsService,
			manifestService: $this->manifestService,
			logger: $this->logger,
			container: $this->container,
			bbvSeedService: $this->bbvSeedService,
			revenueContractMigrator: $migrator,
		);

	}//end makeStep()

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
		$reflection->setAccessible(true);
		return $reflection->invoke($this->repairStep, ...$args);

	}//end invoke()

	/**
	 * Configure getSettings() to return the given administration id.
	 *
	 * @param string $administrationId The administration id ('' for unset).
	 *
	 * @return void
	 */
	private function withAdministration(string $administrationId): void {
		$this->settingsService->method('getSettings')
			->willReturn(['administration_id' => $administrationId, 'rgs_template' => '']);
		$this->settingsService->method('getRegisterSlug')->willReturn('shillinq');

	}//end withAdministration()

	/**
	 * Build a fake OpenRegister ObjectService whose lookup and save behaviour
	 * is driven by callbacks, recording every saved object.
	 *
	 * @param callable      $findAll Receives (schema, params) and returns rows or throws.
	 * @param callable|null $save    Receives (schema, object) and may throw.
	 *
	 * @return object
	 */
	private function fakeObjectService(callable $findAll, ?callable $save = null): object {
		return new class($findAll, $save) {
			/**
			 * Saved objects as [schema, object] pairs.
			 *
			 * @var array<int,array{0:string,1:array<string,mixed>}>
			 */
			public array $saved = [];

			/**
			 * The schema selected last.
			 *
			 * @var string
			 */
			private string $schema = '';

			/**
			 * @param callable      $findAll Lookup behaviour.
			 * @param callable|null $save    Save behaviour.
			 */
			public function __construct(private $findAll, private $save) {
			}

			public function setRegister(string $register): static {
				return $this;
			}

			public function setSchema(string $schema): static {
				$this->schema = $schema;
				return $this;
			}

			/**
			 * @param array<string,mixed> $params
			 * @return array<int,mixed>
			 */
			public function findAll(array $params = []): array {
				return ($this->findAll)($this->schema, $params);
			}

			/**
			 * @param array<string,mixed> $object
			 * @return array<string,mixed>
			 */
			public function saveObject(array $object, ObjectSaveOptions $options = new ObjectSaveOptions(), bool $_rbac = true): array {
				$schema = (string)$options->target->schema;
				if ($this->save !== null) {
					($this->save)($schema, $object);
				}

				$this->saved[] = [$schema, $object];
				return $object;
			}
		};

	}//end fakeObjectService()

	/**
	 * Assert that one recorded message contains the fragment.
	 *
	 * @param string            $fragment The expected fragment.
	 * @param array<int,string> $messages The recorded messages.
	 *
	 * @return void
	 */
	private static function assertMessage(string $fragment, array $messages): void {
		foreach ($messages as $message) {
			if (str_contains($message, $fragment) === true) {
				self::assertTrue(true);
				return;
			}
		}

		self::fail('No message contains "' . $fragment . '"; got: ' . implode(' | ', $messages));

	}//end assertMessage()

	/**
	 * A version-unchanged import is reported as an up-to-date skip.
	 *
	 * @return void
	 */
	public function testRunReportsVersionUnchangedSkip(): void {
		$this->settingsService->method('isOpenRegisterAvailable')->willReturn(true);
		$this->settingsService->method('loadConfiguration')
			->willReturn(['success' => true, 'skipped' => true]);
		$this->container->method('get')->willThrowException(new \RuntimeException('none'));

		$this->repairStep->run(output: $this->output);

		self::assertMessage('already up-to-date (version-unchanged skip)', $this->infos);
		self::assertNotContains('Shillinq configuration imported successfully (version: unknown)', $this->infos);

	}//end testRunReportsVersionUnchangedSkip()

	/**
	 * Under APP_ENV=development the demo inventory lots are seeded.
	 *
	 * @return void
	 */
	public function testRunSeedsDemoLotsInDevelopment(): void {
		putenv('APP_ENV=development');
		$this->settingsService->method('isOpenRegisterAvailable')->willReturn(true);
		$this->settingsService->method('loadConfiguration')->willReturn(['success' => true]);
		$this->container->method('get')->willThrowException(new \RuntimeException('none'));

		$this->settingsService->expects($this->once())
			->method('seedInventoryLots')
			->willReturn(['success' => true, 'seeded' => 4, 'skipped' => 1]);

		$this->repairStep->run(output: $this->output);

		self::assertMessage('Demo inventory lots seeded: 4 created, 1 skipped.', $this->infos);

	}//end testRunSeedsDemoLotsInDevelopment()

	/**
	 * A count-mismatch abort from the migrator is warned and logged and nothing is saved.
	 *
	 * @return void
	 */
	public function testMigrateRevenueContractObjectsAbortsOnMigratorFailure(): void {
		$migrator = $this->createMock(RevenueContractRenameMigratorInterface::class);
		$migrator->method('revenueContractRename')
			->willReturn(['from' => 'Contract', 'to' => 'RevenueContract']);
		$migrator->expects($this->once())
			->method('migrateBatch')
			->with([['id' => 'c-1', 'customerId' => 'x']], 'Contract', 'RevenueContract')
			->willThrowException(new \RuntimeException('count mismatch'));
		$this->repairStep = $this->makeStep(migrator: $migrator);

		$objectService = $this->fakeObjectService(
			findAll: static fn (string $schema): array => [['id' => 'c-1', 'customerId' => 'x']]
		);
		$this->container->method('get')->willReturn($objectService);
		$this->settingsService->method('getRegisterSlug')->willReturn('shillinq');

		$this->logger->expects($this->once())
			->method('warning')
			->with('Shillinq: RevenueContract migration aborted', ['exception' => 'count mismatch']);

		$this->invoke('migrateRevenueContractObjects', $this->output);

		self::assertSame(['Shillinq: RevenueContract migration aborted: count mismatch'], $this->warnings);
		self::assertSame([], $objectService->saved);

	}//end testMigrateRevenueContractObjectsAbortsOnMigratorFailure()

	/**
	 * A failed rate-card seed is warned with its message.
	 *
	 * @return void
	 */
	public function testSeedProjectDataWarnsOnRateCardFailure(): void {
		$this->withAdministration('adm-1');
		$this->settingsService->method('seedRj270Stages')->willReturn(['success' => true, 'seeded' => 1]);
		$this->settingsService->expects($this->once())
			->method('seedRateCardTemplates')
			->with('adm-1')
			->willReturn(['success' => false, 'message' => 'no schema']);

		$this->invoke('seedProjectData', $this->output);

		self::assertSame(['Rate-card templates seeding issue: no schema'], $this->warnings);
		self::assertMessage('RJ-270 stages seeded: 1 created, 0 skipped.', $this->infos);

	}//end testSeedProjectDataWarnsOnRateCardFailure()

	/**
	 * Consultancy templates are skipped quietly when ObjectService is unavailable.
	 *
	 * @return void
	 */
	public function testConsultancyTemplatesSkipWhenObjectServiceUnavailable(): void {
		$this->withAdministration('adm-1');
		$this->container->method('get')->willThrowException(new \RuntimeException('none'));

		$this->invoke('seedConsultancyProjectAccountingTemplates', $this->output);

		self::assertSame(['Shillinq: ObjectService unavailable, skipping consultancy project accounting seed'], $this->infos);
		self::assertSame([], $this->warnings);

	}//end testConsultancyTemplatesSkipWhenObjectServiceUnavailable()

	/**
	 * The consultancy seed dedupes, stamps the administration, and reports lookup/save failures per row.
	 *
	 * @return void
	 */
	public function testConsultancyTemplatesSeedDedupeAndReportFailures(): void {
		$this->withAdministration('adm-1');

		$objectService = $this->fakeObjectService(
			findAll: static function (string $schema, array $params): array {
				$filters = $params['filters'];
				if (($filters['projectNumber'] ?? null) === 'CP-TEMPLATE-SVC-001' || ($filters['code'] ?? null) === 'CC-001') {
					return [['id' => 'existing']];
				}

				if (($filters['code'] ?? null) === 'CC-002') {
					throw new \RuntimeException('lookup down');
				}

				return [];
			},
			save: static function (string $schema, array $object): void {
				if (($object['projectNumber'] ?? null) === 'CP-TEMPLATE-PROD-001' || ($object['code'] ?? null) === 'CC-003') {
					throw new \RuntimeException('save down');
				}
			}
		);
		$this->container->method('get')->willReturn($objectService);

		$this->invoke('seedConsultancyProjectAccountingTemplates', $this->output);

		self::assertMessage('Project templates seeded (AnalyticalDimension, dimensionType=project): 1 created, 1 skipped', $this->infos);
		self::assertMessage('CostCenter templates seeded: 11 created, 1 skipped', $this->infos);
		self::assertSame(
			[
				'Shillinq: project template save failed for CP-TEMPLATE-PROD-001: save down',
				'Shillinq: CostCenter lookup failed for CC-002: lookup down',
				'Shillinq: CostCenter save failed for CC-003: save down',
			],
			$this->warnings
		);

		[$schema, $project] = $objectService->saved[0];
		self::assertSame('AnalyticalDimension', $schema);
		self::assertSame('CP-TEMPLATE-INT-001', $project['projectNumber']);
		self::assertSame('adm-1', $project['administrationId']);
		self::assertArrayNotHasKey('@self', $project);
		self::assertArrayNotHasKey('_meta', $project);

		[, $costCenter] = $objectService->saved[1];
		self::assertSame('cost-center', $costCenter['dimensionType']);
		self::assertSame('adm-1', $costCenter['administrationId']);

	}//end testConsultancyTemplatesSeedDedupeAndReportFailures()

	/**
	 * Rows without a natural key and failed project lookups are ignored.
	 *
	 * @return void
	 */
	public function testTemplateRowsWithoutKeyOrFailedLookupAreIgnored(): void {
		$throwing = $this->fakeObjectService(
			findAll: static function (): array {
				throw new \RuntimeException('down');
			}
		);

		$target = ['output' => $this->output, 'objectService' => $throwing, 'registerSlug' => 'shillinq'];
		self::assertSame('ignored', $this->invoke('seedProjectTemplate', $target, ['name' => 'x']));
		self::assertSame('ignored', $this->invoke('seedCostCenterTemplate', $target, ['name' => 'x']));
		self::assertSame(
			'ignored',
			$this->invoke('seedProjectTemplate', $target, ['projectNumber' => 'P-1', 'administrationId' => 'a'])
		);
		self::assertSame(['Shillinq: project template lookup failed for P-1: down'], $this->warnings);
		self::assertSame([], $throwing->saved);

	}//end testTemplateRowsWithoutKeyOrFailedLookupAreIgnored()

	/**
	 * BTW-tariff, taakvelden and BBV stam-data failures are all warned and never abort.
	 *
	 * @return void
	 */
	public function testComplianceReferenceDataReportsEveryFailure(): void {
		$this->settingsService->method('seedBtwTariffs')->willReturn(['success' => false, 'message' => 'btw down']);
		$this->settingsService->method('seedBbvTaakvelden')->willReturn(['success' => false]);
		$this->container->method('get')->willThrowException(new \RuntimeException('none'));
		$this->bbvSeedService->method('seedAll')->willThrowException(new \RuntimeException('bbv down'));

		$this->logger->expects($this->once())
			->method('warning')
			->with('Shillinq: BBV stam-data seeding failed', ['exception' => 'bbv down']);

		$this->invoke('seedComplianceReferenceData', $this->output);

		self::assertSame(
			[
				'BTW tariffs seeding issue: btw down',
				'BBV taakvelden seeding issue: unknown error',
				'BBV stam-data seeding failed: bbv down',
			],
			$this->warnings
		);
		self::assertMessage('skipping per-administration BBV mapping seed', $this->infos);

	}//end testComplianceReferenceDataReportsEveryFailure()

	/**
	 * Successful BTW-tariff and taakvelden seeds report their counts.
	 *
	 * @return void
	 */
	public function testComplianceReferenceDataReportsSuccessCounts(): void {
		$this->settingsService->method('seedBtwTariffs')->willReturn(['success' => true, 'seeded' => 6, 'skipped' => 1]);
		$this->settingsService->method('seedBbvTaakvelden')->willReturn(['success' => true, 'seeded' => 53]);
		$this->container->method('get')->willThrowException(new \RuntimeException('none'));
		$this->bbvSeedService->method('seedAll')->willReturn(['success' => true, 'counts' => []]);

		$this->invoke('seedComplianceReferenceData', $this->output);

		self::assertSame([], $this->warnings);
		self::assertMessage('BTW tariffs seeded: 6 created, 1 skipped.', $this->infos);
		self::assertMessage('BBV taakvelden seeded: 53 created, 0 skipped.', $this->infos);

	}//end testComplianceReferenceDataReportsSuccessCounts()

	/**
	 * An unsuccessful BBV stam-data result is warned with its message.
	 *
	 * @return void
	 */
	public function testBbvStamDataWarnsOnUnsuccessfulResult(): void {
		$this->bbvSeedService->method('seedAll')->willReturn(['success' => false, 'message' => 'partial']);

		$this->invoke('seedBbvStamData', $this->output);

		self::assertSame(['BBV stam-data seeding issue: partial'], $this->warnings);

	}//end testBbvStamDataWarnsOnUnsuccessfulResult()

	/**
	 * No administrations at all skips the BBV mapping seed.
	 *
	 * @return void
	 */
	public function testBbvMappingsSkipWhenNoAdministrations(): void {
		$this->settingsService->method('getRegisterSlug')->willReturn('shillinq');
		$this->container->method('get')->willReturn($this->fakeObjectService(findAll: static fn (): array => []));
		$this->settingsService->expects($this->never())->method('seedBbvAccountMappings');

		$this->invoke('seedBbvMappingsForMunicipalAdministrations', $this->output);

		self::assertSame(['Shillinq: no administrations found, skipping BBV mapping seed'], $this->infos);

	}//end testBbvMappingsSkipWhenNoAdministrations()

	/**
	 * Non-municipal and id-less administrations are skipped; a failed seed is warned and counts zero.
	 *
	 * @return void
	 */
	public function testBbvMappingsSkipNonMunicipalAndIdlessAndReportFailure(): void {
		$this->settingsService->method('getRegisterSlug')->willReturn('shillinq');
		$rows = [
			['administrationType' => 'company', 'id' => 'C1'],
			['administrationType' => 'municipality'],
			['administrationType' => 'province', 'uuid' => 'P1'],
		];
		$this->container->method('get')->willReturn($this->fakeObjectService(findAll: static fn (): array => $rows));

		$this->settingsService->expects($this->once())
			->method('seedBbvAccountMappings')
			->with('P1', 'province')
			->willReturn(['success' => false, 'message' => 'mapping down']);

		$this->invoke('seedBbvMappingsForMunicipalAdministrations', $this->output);

		self::assertSame(['BBV mapping seed failed for P1: mapping down'], $this->warnings);
		self::assertMessage('BBV mapping seed complete: 0 total created, 0 total skipped', $this->infos);

	}//end testBbvMappingsSkipNonMunicipalAndIdlessAndReportFailure()

	/**
	 * Objects whose jsonSerialize()/getObject() return a non-array normalise to [].
	 *
	 * @return void
	 */
	public function testAsArrayRejectsNonArrayPayloads(): void {
		$json = new class implements \JsonSerializable {
			public function jsonSerialize(): mixed {
				return 'scalar';
			}
		};
		$entity = new class {
			public function getObject(): mixed {
				return null;
			}
		};

		self::assertSame([], $this->invoke('asArray', $json));
		self::assertSame([], $this->invoke('asArray', $entity));

	}//end testAsArrayRejectsNonArrayPayloads()

	/**
	 * A new KOR threshold is saved under KorThreshold.
	 *
	 * @return void
	 */
	public function testKorThresholdsSavedWhenAbsent(): void {
		$this->settingsService->method('getRegisterSlug')->willReturn('shillinq');
		$objectService = $this->fakeObjectService(findAll: static fn (): array => []);
		$this->container->method('get')->willReturn($objectService);

		$this->invoke('seedKorThresholds', $this->output);

		self::assertSame(['Shillinq: KOR thresholds seeded: 1 created, 0 skipped (already exist).'], $this->infos);
		self::assertCount(1, $objectService->saved);
		self::assertSame('KorThreshold', $objectService->saved[0][0]);
		self::assertSame(2026, $objectService->saved[0][1]['fiscalYear']);

	}//end testKorThresholdsSavedWhenAbsent()

	/**
	 * Existing thresholds are skipped; rows without fiscalYear are ignored.
	 *
	 * @return void
	 */
	public function testKorThresholdsSkipExistingAndKeyless(): void {
		$this->settingsService->method('getRegisterSlug')->willReturn('shillinq');
		$objectService = $this->fakeObjectService(findAll: static fn (): array => [['id' => 'k']]);
		$this->container->method('get')->willReturn($objectService);

		$this->invoke('writeKorThresholds', $this->output, [['thresholdAmount' => 1], ['fiscalYear' => 2026]]);

		self::assertSame(['Shillinq: KOR thresholds seeded: 0 created, 1 skipped (already exist).'], $this->infos);
		self::assertSame([], $objectService->saved);

	}//end testKorThresholdsSkipExistingAndKeyless()

	/**
	 * A KOR seeding failure is warned and logged, never thrown.
	 *
	 * @return void
	 */
	public function testKorThresholdsFailureIsReported(): void {
		$this->container->method('get')->willThrowException(new \RuntimeException('or down'));
		$this->logger->expects($this->once())
			->method('warning')
			->with('Shillinq: KOR threshold seeding failed', ['exception' => 'or down']);

		$this->invoke('seedKorThresholds', $this->output);

		self::assertSame(['Shillinq: KOR threshold seeding failed: or down'], $this->warnings);

	}//end testKorThresholdsFailureIsReported()

	/**
	 * Seeders that delegate to one SettingsService method: name, delegate, whether they need an administration, success line.
	 *
	 * @return array<string,array{0:string,1:string,2:bool,3:string,4:string}>
	 */
	public static function delegatingSeeders(): array {
		return [
			'barcodes' => ['seedInventoryBarcodeDemo', 'seedInventoryBarcodes', false, 'Demo barcodes seeded: 3 created, 2 skipped.', 'Demo barcode seeding issue: boom'],
			'lots' => ['seedInventoryLotsDemo', 'seedInventoryLots', false, 'Demo inventory lots seeded: 3 created, 2 skipped.', 'Demo inventory lot seeding issue: boom'],
			'valuation' => ['seedInventoryValuationExamples', 'seedInventoryValuationExamples', true, 'Inventory valuation examples seeded: 3 created, 2 skipped.', 'Inventory valuation example seeding issue: boom'],
			'stock' => ['seedInventoryStockExamples', 'seedInventoryStockExamples', true, 'InventoryStock examples seeded: 3 created, 2 skipped.', 'InventoryStock example seeding issue: boom'],
			'glconfig' => ['seedInventoryGLConfig', 'seedInventoryGLConfig', true, 'InventoryGLConfig seeded: 3 created, 2 skipped.', 'InventoryGLConfig seeding issue: boom'],
			'mandates' => ['seedMandateTemplates', 'seedMandateTemplates', true, 'Mandate templates seeded: 3 created, 2 skipped.', 'Mandate templates seeding issue: boom'],
			'retention' => ['seedRetentionPolicies', 'seedRetentionPolicies', false, 'Retention policies seeded: 3 created, 2 skipped (already exist).', 'Retention policy seeding issue: boom'],
			'manifests' => ['seedStatementManifests', 'seedStatementManifests', false, 'Statement manifests imported: 4 imported, 2 skipped (already present).', 'Statement manifest import issue: boom'],
			'wmo' => ['seedWmoCommercialActivities', 'seedWmoCommercialActivities', true, 'WMO commercial activities seeded: 3 created, 2 skipped.', 'WMO seeding issue: boom'],
			'selectielijst' => ['seedSelectielijstRules', 'seedSelectielijst', false, 'Selectielijst retention rules seeded: 3 created, 2 skipped (already exist).', 'Selectielijst seeding issue: boom'],
		];

	}//end delegatingSeeders()

	/**
	 * A delegating seeder reports the counts of a successful delegate.
	 *
	 * @param string $seeder      The private seeder.
	 * @param string $delegate    The SettingsService method.
	 * @param bool   $needsAdmin  Whether the delegate takes the administration id.
	 * @param string $successLine The expected info line.
	 * @param string $issueLine   The expected warning line on failure.
	 *
	 * @return void
	 */
	#[DataProvider('delegatingSeeders')]
	public function testDelegatingSeederReportsSuccess(string $seeder, string $delegate, bool $needsAdmin, string $successLine, string $issueLine): void {
		$this->withAdministration('adm-1');
		$mocker = $this->settingsService->expects($this->once())->method($delegate);
		if ($needsAdmin === true) {
			$mocker->with('adm-1');
		}

		$mocker->willReturn(['success' => true, 'seeded' => 3, 'imported' => 4, 'skipped' => 2]);

		$this->invoke($seeder, $this->output);

		self::assertSame([], $this->warnings);
		self::assertSame($successLine, end($this->infos));

	}//end testDelegatingSeederReportsSuccess()

	/**
	 * A delegating seeder warns with the delegate's message on failure.
	 *
	 * @param string $seeder      The private seeder.
	 * @param string $delegate    The SettingsService method.
	 * @param bool   $needsAdmin  Whether the delegate takes the administration id.
	 * @param string $successLine The expected info line.
	 * @param string $issueLine   The expected warning line on failure.
	 *
	 * @return void
	 */
	#[DataProvider('delegatingSeeders')]
	public function testDelegatingSeederReportsFailure(string $seeder, string $delegate, bool $needsAdmin, string $successLine, string $issueLine): void {
		$this->withAdministration('adm-1');
		$this->settingsService->expects($this->once())
			->method($delegate)
			->willReturn(['success' => false, 'message' => 'boom']);

		$this->invoke($seeder, $this->output);

		self::assertSame([$issueLine], $this->warnings);

	}//end testDelegatingSeederReportsFailure()

	/**
	 * The fixed-assets demo reports asset and schedule counts, or the failure message.
	 *
	 * @return void
	 */
	public function testFixedAssetsDemoReportsCountsAndFailure(): void {
		$this->withAdministration('adm-1');
		$this->settingsService->expects($this->exactly(2))
			->method('seedFixedAssetsDemo')
			->with('adm-1')
			->willReturnOnConsecutiveCalls(
				['success' => true, 'seededAssets' => 4, 'skippedAssets' => 0, 'seededSchedules' => 3, 'skippedSchedules' => 1],
				['success' => false]
			);

		$this->invoke('seedFixedAssetsDemo', $this->output);
		$this->invoke('seedFixedAssetsDemo', $this->output);

		self::assertMessage('FixedAsset demo seeded: 4 assets created, 0 skipped; 3 schedules created, 1 skipped.', $this->infos);
		self::assertSame(['FixedAssets demo seeding issue: unknown error'], $this->warnings);

	}//end testFixedAssetsDemoReportsCountsAndFailure()

	/**
	 * The statement-manifest importer reports imported counts, or the failure message.
	 *
	 * @return void
	 */
	public function testImportStatementManifestsReportsCountsAndFailure(): void {
		$this->manifestService->expects($this->exactly(2))
			->method('import')
			->willReturnOnConsecutiveCalls(
				['success' => true, 'imported' => 3, 'skipped' => 1],
				['success' => false, 'message' => 'bad manifest']
			);

		$this->invoke('importStatementManifests', $this->output);
		$this->invoke('importStatementManifests', $this->output);

		self::assertMessage('Statement manifests imported: 3 created, 1 skipped (operator edits preserved).', $this->infos);
		self::assertSame(['Statement manifest import issue: bad manifest'], $this->warnings);

	}//end testImportStatementManifestsReportsCountsAndFailure()

	/**
	 * BBV waterschappen: a failed programme seed stops before the mappings.
	 *
	 * @return void
	 */
	public function testBbvWaterschappenStopsAfterProgrammeFailure(): void {
		$this->withAdministration('adm-1');
		$this->settingsService->method('seedBbvProgrammes')->willReturn(['success' => false, 'message' => 'p down']);
		$this->settingsService->expects($this->never())->method('seedBudgetBbvMappings');

		$this->invoke('seedBbvWaterschappenDemo', $this->output);

		self::assertSame(['BBVProgramme demo seeding issue: p down'], $this->warnings);

	}//end testBbvWaterschappenStopsAfterProgrammeFailure()

	/**
	 * BBV waterschappen: programmes and mappings both report their counts, and a mapping failure is warned.
	 *
	 * @return void
	 */
	public function testBbvWaterschappenSeedsProgrammesAndMappings(): void {
		$this->withAdministration('adm-1');
		$this->settingsService->method('seedBbvProgrammes')->with('adm-1')
			->willReturn(['success' => true, 'seeded' => 2, 'skipped' => 0]);
		$this->settingsService->expects($this->exactly(2))
			->method('seedBudgetBbvMappings')
			->with('adm-1')
			->willReturnOnConsecutiveCalls(
				['success' => true, 'seeded' => 5, 'skipped' => 1],
				['success' => false]
			);

		$this->invoke('seedBbvWaterschappenDemo', $this->output);
		$this->invoke('seedBbvWaterschappenDemo', $this->output);

		self::assertMessage('BBVProgramme demo records seeded: 2 created, 0 skipped.', $this->infos);
		self::assertMessage('BudgetBBVMapping demo records seeded: 5 created, 1 skipped.', $this->infos);
		self::assertSame(['BudgetBBVMapping demo seeding issue: unknown error'], $this->warnings);

	}//end testBbvWaterschappenSeedsProgrammesAndMappings()

	/**
	 * A failed chart-of-accounts seed is warned with its message; the allocation rules still run.
	 *
	 * @return void
	 */
	public function testChartOfAccountsWarnsOnSeedFailure(): void {
		$this->withAdministration('adm-1');
		$this->settingsService->expects($this->once())
			->method('seedRgsTemplate')
			->with('mkb', 'adm-1')
			->willReturn(['success' => false, 'message' => 'rgs down']);
		$this->settingsService->expects($this->once())
			->method('seedAllocationRules')
			->willReturn(['success' => false]);

		$this->invoke('seedChartOfAccounts', $this->output);

		self::assertSame(
			['Chart of accounts seeding issue: rgs down', 'AllocationRule seeding issue: unknown error'],
			$this->warnings
		);

	}//end testChartOfAccountsWarnsOnSeedFailure()

	/**
	 * Reimbursement policies are stamped with the administration, deduped, and saved.
	 *
	 * @return void
	 */
	public function testReimbursementPoliciesSeededPerAdministration(): void {
		$this->withAdministration('adm-1');
		$objectService = $this->fakeObjectService(
			findAll: static fn (string $schema, array $params): array => ($params['filters']['policyId'] === 'POL-NL-01') ? [['id' => 'x']] : []
		);
		$this->container->method('get')->willReturn($objectService);

		$this->invoke('seedReimbursementPolicies', $this->output);

		self::assertSame(['Shillinq: ReimbursementPolicy seeded: 1 created, 1 skipped (already exist).'], $this->infos);
		self::assertCount(1, $objectService->saved);
		self::assertSame('ReimbursementPolicy', $objectService->saved[0][0]);
		self::assertSame('POL-NL-02', $objectService->saved[0][1]['policyId']);
		self::assertSame('adm-1', $objectService->saved[0][1]['administrationId']);

	}//end testReimbursementPoliciesSeededPerAdministration()

	/**
	 * Pass-through markup rules: keyless rows are ignored and a write failure is warned and logged.
	 *
	 * @return void
	 */
	public function testPassThroughMarkupRulesReportWriteFailure(): void {
		$this->withAdministration('adm-1');
		$objectService = $this->fakeObjectService(
			findAll: static fn (): array => [],
			save: static function (): void {
				throw new \RuntimeException('save down');
			}
		);
		$this->container->method('get')->willReturn($objectService);
		$this->logger->expects($this->once())
			->method('warning')
			->with('Shillinq: PassThroughMarkupRule seeding failed', ['exception' => 'save down']);

		$this->invoke('seedPassThroughMarkupRules', $this->output);

		self::assertSame(['Shillinq: PassThroughMarkupRule seeding failed: save down'], $this->warnings);

	}//end testPassThroughMarkupRulesReportWriteFailure()

	/**
	 * Administration-scoped records are skipped without an administration; keyless rows are ignored.
	 *
	 * @return void
	 */
	public function testAdministrationRecordsSkipWithoutAdministrationAndIgnoreKeyless(): void {
		$this->withAdministration('');
		$objectService = $this->fakeObjectService(findAll: static fn (): array => []);
		$this->container->method('get')->willReturn($objectService);

		$this->invoke('writeAdministrationRecords', $this->output, ['schema' => 'PassThroughMarkupRule', 'keyField' => 'ruleId', 'rows' => [['ruleId' => 'R']]]);

		self::assertSame(['Shillinq: PassThroughMarkupRule seed skipped (no default administration configured)'], $this->infos);
		self::assertSame([], $objectService->saved);

	}//end testAdministrationRecordsSkipWithoutAdministrationAndIgnoreKeyless()

	/**
	 * Rows lacking the key field are not saved.
	 *
	 * @return void
	 */
	public function testAdministrationRecordsIgnoreRowsWithoutKey(): void {
		$this->withAdministration('adm-1');
		$objectService = $this->fakeObjectService(findAll: static fn (): array => []);
		$this->container->method('get')->willReturn($objectService);

		$this->invoke(
			'writeAdministrationRecords',
			$this->output,
			['schema' => 'PassThroughMarkupRule', 'keyField' => 'ruleId', 'rows' => [['name' => 'n'], ['ruleId' => 'R']]]
		);

		self::assertSame(['Shillinq: PassThroughMarkupRule seeded: 1 created, 0 skipped (already exist).'], $this->infos);
		self::assertSame('R', $objectService->saved[0][1]['ruleId']);

	}//end testAdministrationRecordsIgnoreRowsWithoutKey()

	/**
	 * The SBR seed warns and stops when MappingMapper is unavailable.
	 *
	 * @return void
	 */
	public function testSbrMappingsSkipWhenMapperUnavailable(): void {
		$this->container->method('get')->with('OCA\OpenRegister\Db\MappingMapper')
			->willThrowException(new \RuntimeException('no mapper'));

		$this->invoke('seedSbrMappings', $this->output);

		self::assertSame(
			['Shillinq: OpenRegister MappingMapper not available, skipping SBR/XBRL mapping seed (no mapper)'],
			$this->warnings
		);

	}//end testSbrMappingsSkipWhenMapperUnavailable()

	/**
	 * The SBR seed creates new mappings, skips existing ones and reports import failures.
	 *
	 * @return void
	 */
	public function testSbrMappingsCreateSkipAndFail(): void {
		$mapper = new class {
			/**
			 * Created mapping payloads.
			 *
			 * @var array<int,array<string,mixed>>
			 */
			public array $created = [];

			/**
			 * @return array<int,mixed>
			 */
			public function findByRef(string $ref): array {
				if ($ref === 'map-belastingdienst-ib-nt17') {
					return [['id' => 1]];
				}

				if ($ref === 'map-sbr-wonen-nt17') {
					throw new \RuntimeException('db down');
				}

				return [];
			}

			/**
			 * @param array<string,mixed> $data
			 */
			public function createFromArray(array $data): void {
				$this->created[] = $data;
			}
		};
		$this->container->method('get')->willReturn($mapper);
		$this->logger->expects($this->once())
			->method('warning')
			->with('Shillinq: SBR mapping seed import failed', ['file' => 'sbr-wonen-nt17.json', 'exception' => 'db down']);

		$this->invoke('seedSbrMappings', $this->output);

		self::assertSame(['Shillinq: SBR/XBRL mappings seeded: 5 created, 1 skipped (already exist), 1 failed.'], $this->infos);
		self::assertSame(['Shillinq: SBR mapping seed sbr-wonen-nt17.json import failed: db down'], $this->warnings);
		self::assertCount(5, $mapper->created);
		$first = $mapper->created[0];
		self::assertSame('map-belastingdienst-vpb-nt17', $first['reference']);
		self::assertStringContainsString('entry point', $first['description']);
		self::assertIsArray($first['mapping']);

	}//end testSbrMappingsCreateSkipAndFail()

	/**
	 * A mapping block without slug is reported as failed and nothing is looked up.
	 *
	 * @return void
	 */
	public function testImportSbrMappingRejectsMissingSlug(): void {
		$mapper = new class {
			/**
			 * @return array<int,mixed>
			 */
			public function findByRef(string $ref): array {
				throw new \LogicException('must not be called');
			}
		};

		self::assertSame('failed', $this->invoke('importSbrMapping', $this->output, ['mapper' => $mapper, 'file' => '/x/seed.json', 'mapping' => ['slug' => '']]));
		self::assertSame(['Shillinq: SBR mapping seed seed.json has no slug, skipping'], $this->warnings);

	}//end testImportSbrMappingRejectsMissingSlug()
}//end class
