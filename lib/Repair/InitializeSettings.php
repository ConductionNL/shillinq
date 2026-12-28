<?php

/**
 * Shillinq Initialize Settings Repair Step
 *
 * Repair step that initializes Shillinq register and schemas on install/upgrade.
 *
 * @category Repair
 * @package  OCA\Shillinq\Repair
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Repair;

use OCA\Shillinq\Util\ObjectRows;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Shillinq\Kernel\Contracts\BbvSeedServiceInterface;
use OCA\Shillinq\Kernel\Contracts\RevenueContractRenameMigratorInterface;
use OCA\Shillinq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Shillinq\Kernel\Contracts\StatementManifestServiceInterface;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Repair step that initializes Shillinq configuration via SettingsService.
 *
 * @spec openspec/changes/archive/2026-06-14-add-shillinq-archiefwet-retention/tasks.md#task-11
 * @spec openspec/changes/archive/2026-06-14-add-shillinq-consultancy-project-accounting/tasks.md#task-15
 *
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity)
 * @SuppressWarnings(PHPMD.ExcessiveClassLength)
 * Pre-existing debt (issue #506): this repair step configures every
 * register/schema the app ships, so its size scales with the app's
 * feature surface; splitting is out of scope for a mechanical phpcs/phpmd
 * cleanup. Deferred to a follow-up.
 *
 * @SuppressWarnings(PHPMD.TooManyMethods) The total is the sum of small private steps; each method stays under the method thresholds.
 */
class InitializeSettings implements IRepairStep {
	use \OCA\Shillinq\Repair\Support\RunsUnderSystemIdentity;

	/**
	 * Constructor for InitializeSettings.
	 *
	 * @param SettingsServiceInterface $settingsService The settings service
	 * @param StatementManifestServiceInterface $manifestService The statement-manifest importer
	 * @param LoggerInterface $logger The logger interface
	 * @param ContainerInterface $container The DI container
	 * @param BbvSeedServiceInterface $bbvSeedService The BBV stam-data seed service
	 * @param RevenueContractRenameMigratorInterface $revenueContractMigrator The Contract → RevenueContract object-migration core
	 *
	 * @return void
	 */
	public function __construct(
		private SettingsServiceInterface $settingsService,
		private StatementManifestServiceInterface $manifestService,
		private LoggerInterface $logger,
		private ContainerInterface $container,
		private BbvSeedServiceInterface $bbvSeedService,
		private RevenueContractRenameMigratorInterface $revenueContractMigrator,
	) {
	}//end __construct()

	/**
	 * Get the name of this repair step.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/archive/2026-06-14-add-shillinq-archiefwet-retention/tasks.md#task-11
	 */
	public function getName(): string {
		return 'Initialize Shillinq register and schemas via ConfigurationService';
	}//end getName()

	/**
	 * Run the repair step to initialize Shillinq configuration.
	 *
	 * Phase 1: imports the register schema from shillinq_register.json (includes
	 * Iv3Export schema, lifecycle, aggregations, and iv3-xml-transformation mapping).
	 * Phase 2: seeds the chart of accounts from the RGS template selected
	 * in app config key 'rgs_template' (default: 'mkb'). Idempotent —
	 * existing accounts are skipped on re-run, preserving operator edits.
	 * Seeding is skipped entirely when administration_id is not configured
	 * (C2: prevents "default" contamination of real tenant data).
	 * Phase 3: seeds the Archiefwet Selectielijst Gemeenten 2020 retention rules.
	 * Phase 5: seeds KOR thresholds from kor-thresholds-2026.json idempotently.
	 * Phase 6: seeds AllocationRule example records from seeds/allocation-rules/ idempotently.
	 * Phase 7: seeds RJ-270 stages and rate-card templates for consultancy project accounting.
	 * Phase 7b: seeds project-flavoured AnalyticalDimension (dimensionType=project) + CostCenter
	 * consultancy templates per REQ-CPA-110/111/112. Formerly seeded CostProject (retired by
	 * retire-cost-project per REQ-RCP-003).
	 * Phase 8: seeds ProductAttribute templates (office, it_hardware, logistics, food_beverage, clothing) per REQ-IPC-007.
	 * Phase 9: seeds ReimbursementPolicy + PassThroughMarkupRule master-data records per REQ-ERP-004 / REQ-ERP-005.
	 * Phase 10: seeds demo Barcode records (EAN/GTIN/SSCC/UPC/internal) per REQ-SKU-011.
	 * Phase 11: seeds demo InventoryStock records (Amsterdam / Rotterdam / Utrecht) per REQ-IST-009.
	 * Phase 12: seeds BBVProgramme + BudgetBBVMapping demo records (waterschappen BBV chain member 01) per REQ-BBVW-001 / REQ-BBVW-002.
	 * Phase 13: seeds the default InventoryGLConfig (RGS 3.5 MKB account
	 * routing for COGS / Inventory Asset / GR-IR / Inventory Adjustment)
	 * per REQ-CG-001 / Task 11.
	 * Phase 1b (after default-administration seeding): migrates any live
	 * IFRS-15-shaped `Contract` objects to `RevenueContract` via
	 * RevenueContractRenameMigrator, un-colliding the pre-fix merged
	 * `Contract` slug per contracts-single-home. Idempotent — a second run
	 * finds zero matching objects and no-ops.
	 *
	 * @param IOutput $output The output interface for progress reporting
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-06-14-add-shillinq-archiefwet-retention/tasks.md#task-11
	 * @spec openspec/changes/archive/2026-06-14-add-shillinq-iv3-reporting/tasks.md#task-10
	 * @spec openspec/changes/archive/2026-06-14-add-shillinq-kor-kleine-ondernemersregeling/tasks.md#task-12
	 * @spec openspec/changes/archive/2026-06-14-add-shillinq-cost-centers-dimensions/tasks.md#task-11
	 * @spec openspec/changes/archive/2026-06-14-add-shillinq-consultancy-project-accounting/tasks.md#task-15
	 * @spec openspec/changes/archive/2026-06-14-inventory-product-catalog/tasks.md#task-13
	 * @spec openspec/changes/archive/2026-06-14-bookkeeping-waterschappen-bbv-variant-01-config-schemas-seed/tasks.md#seed-data
	 * @spec openspec/changes/archive/2026-06-14-inventory-cogs-posting/tasks.md#task-11
	 * @spec openspec/changes/archive/2026-06-14-bookkeeping-intercompany-elimination/tasks.md#task-14
	 * @spec openspec/specs/contracts-single-home/spec.md
	 */
	public function run(IOutput $output): void {
		$output->info('Initializing Shillinq configuration...');

		if ($this->settingsService->isOpenRegisterAvailable() === false) {
			$output->warning(
				'OpenRegister is not installed or enabled. Skipping auto-configuration.'
			);
			$this->logger->warning(
				'Shillinq: OpenRegister not available, skipping register initialization'
			);
			return;
		}

		try {
			if ($this->importConfiguration(output: $output) === false) {
				return;
			}

			// EVERY SEEDER BELOW RUNS UNDER A SYSTEM IDENTITY.
			//
			// A repair step executes during `occ upgrade`, where there is no
			// session — so OpenRegister resolves the actor as 'Anonymous' and
			// refuses `create`. Measured on a live instance before this wrap
			// existed, this one step emitted EIGHT such failures:
			//
			//   BBV stam-data seeding failed:      … schema 'Taakveld'
			//   Demo barcode seeding issue:        … schema 'Barcode'
			//   Inventory valuation example …:     … schema 'Inventory Valuation'
			//   InventoryStock example …:          … schema 'Inventory Stock'
			//   InventoryGLConfig seeding issue:   … schema 'Inventory GL Posting Configuration'
			//   BBVProgramme demo seeding issue:   … schema 'BBV Programme'
			//   Mandaat templates seeding issue:   … schema 'Mandaat'
			//   FixedAssets demo seeding issue:    … schema 'Fixed Asset'
			//
			// Each was reported with `$output->warning()`, which does NOT fail an
			// upgrade — so the upgrade said "Update successful" while eight sets
			// of reference data were never written.
			//
			// The wrap is around the WHOLE block rather than each seeder: they
			// resolve their own ObjectService instances, and one identity scope
			// covering the block is both cheaper and impossible to half-apply.
			// Resolved DEFENSIVELY, and the seeders run either way.
			//
			// An earlier revision of this fix resolved ObjectService directly
			// here. That made a resolution failure abort EVERY seeder through the
			// outer catch below — where previously each seeder handled its own
			// failure and the rest still ran. Adding an identity must not cost
			// the degradation behaviour that was already there.
			$objectService = $this->resolveSeedObjectService();

			$this->withSystemIdentity(
				objectService: $objectService,
				work: function () use ($output): void {
					$this->runSeeders(output: $output);
				}
			);
		} catch (\Throwable $e) {
			$output->warning('Could not auto-configure Shillinq: ' . $e->getMessage());
			$this->logger->error(
				'Shillinq initialization failed',
				['exception' => $e->getMessage()]
			);
		}//end try

	}//end run()

	/**
	 * Import the register configuration and report the outcome.
	 *
	 * @param IOutput $output The output interface for progress reporting.
	 *
	 * @return bool True when the import succeeded (or was a version-unchanged skip); false when the seeders must not run.
	 */
	private function importConfiguration(IOutput $output): bool {
		// NOT forced. The C8 workaround used to force this import because OpenRegister's
		// app-level gate compared only the APP version, so a shillinq_register.json change
		// silently no-op'd whenever the app version was unchanged. Forcing dodged that, but
		// `force: true` also bypasses OR's app-level fast-skip entirely — so this step
		// re-parsed the 1 MB descriptor + 146 register.d fragments and walked every
		// register/schema on EVERY upgrade, to conclude "nothing changed": 711s, ~70% of the
		// instance's whole `occ maintenance:repair`.
		//
		// OpenRegister#426 removed the reason to force: its gate is now content-aware
		// (app version NOT newer AND a sha256 of the definitional payload identical to the
		// last import). A descriptor change therefore re-imports even when the app version
		// is unchanged — exactly what C8 wanted — while a genuinely unchanged config
		// fast-skips in milliseconds. Requires an OpenRegister that ships #426; on an older
		// one this degrades to the app-version-only gate (fast, but a content change with an
		// unchanged app version would no-op again — bump the app version to force it).
		$result = $this->settingsService->loadConfiguration();

		if ($result['success'] === true) {
			$this->reportConfigurationImported(output: $output, result: $result);
		}

		if ($result['success'] !== true) {
			$message = ($result['message'] ?? 'unknown error');
			$output->warning('Shillinq configuration import issue: ' . $message);
			// H2: skip account seed when schema import failed to avoid writing
			// accounts into an uninitialized register.
			$output->warning('Shillinq: schema import failed, skipping account seed');
			return false;
		}

		return true;
	}//end importConfiguration()

	/**
	 * Report a successful configuration import, or its version-unchanged skip.
	 *
	 * @param IOutput             $output The output interface for progress reporting.
	 * @param array<string,mixed> $result The loadConfiguration() result.
	 *
	 * @return void
	 */
	private function reportConfigurationImported(IOutput $output, array $result): void {
		$skipped = (($result['skipped'] ?? false) === true);
		$version = ($result['version'] ?? 'unknown');
		if ($skipped === true) {
			$output->info('Shillinq configuration already up-to-date (version-unchanged skip)');
		}

		if ($skipped !== true) {
			$output->info(
				'Shillinq configuration imported successfully (version: ' . $version . ')'
			);
		}
	}//end reportConfigurationImported()

	/**
	 * Resolve the ObjectService for the system identity, or null (logged) when it is unavailable.
	 *
	 * @return mixed The ObjectService, or null.
	 */
	private function resolveSeedObjectService(): mixed {
		$objectService = null;
		try {
			$objectService = $this->container->get('OCA\OpenRegister\Service\ObjectService');
		} catch (\Throwable $e) {
			$this->logger->warning(
				'Shillinq: ObjectService unavailable; seeding without a system identity',
				['exception' => $e->getMessage()]
			);
		}

		return $objectService;
	}//end resolveSeedObjectService()

	/**
	 * Run every seeder, under whatever identity the caller established.
	 *
	 * Split out of run() so the entire sequence sits inside ONE runAsSystem()
	 * scope. Wrapping each seeder separately would re-enter the scope a few
	 * dozen times and, worse, make it possible to add a seeder that quietly
	 * sits outside it.
	 *
	 * @param IOutput $output Progress reporting.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/app-administration/spec.md
	 */
	private function runSeeders(IOutput $output): void {
			$this->seedDefaultAdministration(output: $output);
			$this->migrateRevenueContractObjects(output: $output);
			$this->seedChartOfAccounts(output: $output);
			$this->seedProjectData(output: $output);
			$this->seedConsultancyProjectAccountingTemplates(output: $output);
			$this->seedSelectielijstRules(output: $output);
			$this->seedKorThresholds(output: $output);
			$this->seedComplianceReferenceData(output: $output);
			// $this->seedProductAttributeTemplates(output: $output);
			// @see MigrateProductVendorMasterToPipelinq (shillinq-product-vendor-to-pipelinq change).
			// Removed: seedProductAttributeTemplates — ProductAttribute data migrated to pipelinq.
			$this->seedReimbursementPolicies(output: $output);
			$this->seedPassThroughMarkupRules(output: $output);
			$this->seedInventoryBarcodeDemo(output: $output);
			// REQ-LOT (inventory-lot-batch-expiry design.md §"Demo seed"):
			// demo inventory lots must only be seeded in development/demo
			// environments, never on production. Gate behind APP_ENV.
			if (\getenv('APP_ENV') === 'development') {
				$this->seedInventoryLotsDemo(output: $output);
			}

			$this->seedInventoryValuationExamples(output: $output);
			$this->seedInventoryStockExamples(output: $output);
			$this->seedInventoryGLConfig(output: $output);
			$this->seedBbvWaterschappenDemo(output: $output);
			$this->importStatementManifests(output: $output);
			$this->seedMandateTemplates(output: $output);
			$this->seedRetentionPolicies(output: $output);
			$this->seedStatementManifests(output: $output);
			$this->seedWmoCommercialActivities(output: $output);
			$this->seedSbrMappings(output: $output);
			$this->seedFixedAssetsDemo(output: $output);
	}//end runSeeders()

	/**
	 * Seed the default Administration on fresh install, idempotently (REQ-MA-001, REQ-MA-007).
	 *
	 * Foundational multi-administratie boundary: a single default Administration
	 * (administrationCode ADM-001) is created so single-administratie installs have a
	 * valid administrationId FK target. Deduplicated on administrationCode inside
	 * SettingsService::seedDefaultAdministration(), so re-runs are safe.
	 *
	 * @param IOutput $output The output interface for progress reporting.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookkeeping-multi-administratie/tasks.md#task-14
	 */
	private function seedDefaultAdministration(IOutput $output): void {
		$output->info('Seeding default administration...');
		$result = $this->settingsService->seedDefaultAdministration();

		if (($result['success'] ?? false) !== true) {
			$output->warning('Default administration seeding issue: ' . ($result['message'] ?? 'unknown error'));
			return;
		}

		$output->info(
			'Default administration: ' . ($result['seeded'] ?? 0) . ' created, ' . ($result['skipped'] ?? 0) . ' skipped (already exists).'
		);

	}//end seedDefaultAdministration()

	/**
	 * Migrate any live IFRS-15-shaped `Contract` objects to `RevenueContract`
	 * (contracts-single-home).
	 *
	 * Un-collides the pre-fix merged `Contract` slug: before this change, the
	 * generic contract-lifecycle-management `Contract` and the IFRS-15
	 * revenue-recognition `Contract` deep-merged into one schema, so both
	 * kinds of object could be persisted under the same `Contract` slug.
	 * RevenueContractRenameMigrator's discriminator tells them apart; only
	 * IFRS-15-shaped objects (customerId / fixedConsideration / lifecycleState
	 * present, no contractType / status) are moved. A CLM-shaped object is
	 * left under `Contract` untouched even if it also carries IFRS-15
	 * leftover fields.
	 *
	 * Guarded by RevenueContractRenameMigrator::assertCountsMatch() (via
	 * migrateBatch): if the migrated batch's count does not match the source
	 * count, the migration aborts and the source `Contract` objects are left
	 * intact — nothing is deleted before every move has been confirmed.
	 * Idempotent: a second run finds zero remaining `Contract`-slugged
	 * IFRS-15-shaped objects (they are already under `RevenueContract`) and
	 * no-ops. Failure is reported but never aborts the repair run.
	 *
	 * @param IOutput $output The output interface for progress reporting.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/contracts-single-home/spec.md
	 */
	private function migrateRevenueContractObjects(IOutput $output): void {
		$context = $this->contractMigrationContext(output: $output);
		if ($context === null) {
			return;
		}

		$sourceRows = $this->contractSourceRows(context: $context);
		if ($sourceRows === null) {
			return;
		}

		$migratedRows = $this->migratedContractRows(context: $context, sourceRows: $sourceRows);
		if ($migratedRows === null) {
			return;
		}

		$moved = $this->moveContractRows(context: $context, batch: ['source' => $sourceRows, 'migrated' => $migratedRows]);
		$output->info(
			'Shillinq: RevenueContract migration complete: ' . $moved['migrated'] . ' migrated, ' . $moved['skipped'] . ' left as Contract (CLM-shaped).'
		);
	}//end migrateRevenueContractObjects()

	/**
	 * The object service, the register slug and the schema rename of the Contract migration; null when the object service is unavailable.
	 *
	 * @param IOutput $output The output interface for progress reporting.
	 *
	 * @return array{output: IOutput, objectService: mixed, registerSlug: string, rename: array<string, string>}|null
	 */
	private function contractMigrationContext(IOutput $output): ?array {
		try {
			$objectService = $this->container->get('OCA\OpenRegister\Service\ObjectService');
			$registerSlug = $this->settingsService->getRegisterSlug();
		} catch (\Throwable $e) {
			$output->info('Shillinq: ObjectService unavailable, skipping RevenueContract migration');
			return null;
		}

		return [
			'output' => $output,
			'objectService' => $objectService,
			'registerSlug' => $registerSlug,
			'rename' => $this->revenueContractMigrator->revenueContractRename(),
		];
	}//end contractMigrationContext()

	/**
	 * The stored Contract objects as rows; null when the schema is absent or holds none.
	 *
	 * @param array<string, mixed> $context The context from contractMigrationContext().
	 *
	 * @return list<array<string, mixed>>|null
	 */
	private function contractSourceRows(array $context): ?array {
		$sourceObjects = $this->readContractObjects(context: $context);
		if ($sourceObjects === null) {
			return null;
		}

		if (empty($sourceObjects) === true) {
			$context['output']->info('Shillinq: no Contract objects found, RevenueContract migration is a no-op');
			return null;
		}

		return array_map(fn (mixed $sourceObject): array => $this->asArray(row: $sourceObject), array_values((array)$sourceObjects));
	}//end contractSourceRows()

	/**
	 * The stored Contract objects; null when the Contract schema is not present yet.
	 *
	 * @param array<string, mixed> $context The context from contractMigrationContext().
	 *
	 * @return iterable<mixed>|null
	 */
	private function readContractObjects(array $context): ?iterable {
		try {
			return $context['objectService']
				->setRegister($context['registerSlug'])
				->setSchema($context['rename']['from'])
				->findAll(['limit' => 1000]);
		} catch (\Throwable $e) {
			$context['output']->info('Shillinq: Contract register not yet present, skipping RevenueContract migration');
			return null;
		}
	}//end readContractObjects()

	/**
	 * The rows as the migrator moves them; null when its count guard aborts the run.
	 *
	 * @param array<string, mixed>       $context    The context from contractMigrationContext().
	 * @param list<array<string, mixed>> $sourceRows The stored Contract rows.
	 *
	 * @return array<int, array<string, mixed>>|null
	 */
	private function migratedContractRows(array $context, array $sourceRows): ?array {
		try {
			return $this->revenueContractMigrator->migrateBatch(
				sourceObjects: $sourceRows,
				from: $context['rename']['from'],
				to: $context['rename']['to']
			);
		} catch (\Throwable $e) {
			// AssertCountsMatch() throws on a count mismatch (no-row-loss guard);
			// the source Contract objects are left untouched — abort quietly.
			$context['output']->warning('Shillinq: RevenueContract migration aborted: ' . $e->getMessage());
			$this->logger->warning('Shillinq: RevenueContract migration aborted', ['exception' => $e->getMessage()]);
			return null;
		}
	}//end migratedContractRows()

	/**
	 * Move every IFRS-15-shaped row under RevenueContract and count the moved and the skipped ones.
	 *
	 * @param array<string, mixed> $context The context from contractMigrationContext().
	 * @param array<string, mixed> $batch   Keys source (the stored rows) and migrated (the rows after the migrator).
	 *
	 * @return array{migrated: int, skipped: int}
	 */
	private function moveContractRows(array $context, array $batch): array {
		$migrated = 0;
		$skipped = 0;
		foreach ($batch['migrated'] as $index => $row) {
			$outcome = $this->moveContractRow(context: $context, item: ['row' => $row, 'source' => $batch['source'][$index]]);
			$migrated += (int)($outcome === 'migrated');
			$skipped += (int)($outcome === 'skipped');
		}

		return ['migrated' => $migrated, 'skipped' => $skipped];
	}//end moveContractRows()

	/**
	 * Move one row: 'skipped' when the discriminator left it as a Contract, 'migrated' when saved and deleted, else 'failed'.
	 *
	 * @param array<string, mixed> $context The context from contractMigrationContext().
	 * @param array<string, mixed> $item    Keys row (the migrated row) and source (the stored row).
	 *
	 * @return string
	 */
	private function moveContractRow(array $context, array $item): string {
		$rename = $context['rename'];
		$row = $item['row'];
		if (($row['@self']['schema'] ?? $rename['from']) !== $rename['to']) {
			// CLM-shaped object; the discriminator left it under Contract.
			return 'skipped';
		}

		$objectId = (string)($item['source']['@self']['id'] ?? $item['source']['id'] ?? '');
		if ($objectId === '') {
			$context['output']->warning('Shillinq: RevenueContract migration skipped a row with no object id');
			return 'failed';
		}

		unset($row['@self']);
		return $this->saveContractMove(context: $context, move: ['row' => $row, 'objectId' => $objectId]);
	}//end moveContractRow()

	/**
	 * Save and delete one Contract row: 'migrated' when both worked, else 'failed' with a warning.
	 *
	 * @param array<string, mixed> $context The context from contractMigrationContext().
	 * @param array<string, mixed> $move    Keys row (without @self) and objectId.
	 *
	 * @return string
	 */
	private function saveContractMove(array $context, array $move): string {
		try {
			$this->saveAndDeleteContract(context: $context, move: $move);
		} catch (\Throwable $e) {
			$context['output']->warning('Shillinq: RevenueContract migration failed for object ' . $move['objectId'] . ': ' . $e->getMessage());
			return 'failed';
		}

		return 'migrated';
	}//end saveContractMove()

	/**
	 * Save the row under RevenueContract and delete the Contract it came from.
	 *
	 * @param array<string, mixed> $context The context from contractMigrationContext().
	 * @param array<string, mixed> $move    Keys row (without @self) and objectId.
	 *
	 * @return void
	 */
	private function saveAndDeleteContract(array $context, array $move): void {
		$objectService = $context['objectService'];
		$objectService->saveObject(
			object: $move['row'],
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(register: $context['registerSlug'], schema: $context['rename']['to']),
				uuid: $move['objectId']
			),
			_rbac: false
		);
		$objectService
			->setRegister($context['registerSlug'])
			->setSchema($context['rename']['from'])
			->deleteObject(new ObjectDeletion(uuid: $move['objectId']));
	}//end saveAndDeleteContract()

	/**
	 * Seed project accounting data (RJ-270 stages and rate-card templates), idempotently.
	 *
	 * RJ-270 stages are seeded unconditionally (not tenant-specific).
	 * Rate-card templates require a configured administrationId (C2).
	 *
	 * @param IOutput $output The output interface for progress reporting.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-06-14-add-shillinq-consultancy-project-accounting/tasks.md#task-15
	 */
	private function seedProjectData(IOutput $output): void {
		$output->info('Seeding RJ-270 stages...');
		$rj270Result = $this->settingsService->seedRj270Stages();
		$this->reportProjectSeedResult(output: $output, seeded: ['label' => 'RJ-270 stages', 'result' => $rj270Result]);

		$settings = $this->settingsService->getSettings();
		$administrationId = ($settings['administration_id'] ?? '');

		if ($administrationId === '') {
			$output->warning(
				'Shillinq: administration_id not configured — skipping rate-card template seed.'
			);
			return;
		}

		$output->info('Seeding rate-card templates...');
		$rcResult = $this->settingsService->seedRateCardTemplates(administrationId: $administrationId);
		if ($rcResult['success'] === true) {
			$output->info(
				'Rate-card templates seeded: ' . ($rcResult['seeded'] ?? 0) . ' created, ' . ($rcResult['skipped'] ?? 0) . ' skipped.'
			);
		}

		if ($rcResult['success'] !== true) {
			$output->warning('Rate-card templates seeding issue: ' . ($rcResult['message'] ?? 'unknown error'));
		}

	}//end seedProjectData()

	/**
	 * Report a project-data seed result whose success flag may be absent: the counts on success, the message otherwise.
	 *
	 * @param IOutput                                          $output The output interface for progress reporting.
	 * @param array{label: string, result: array<string,mixed>} $seeded What was seeded, and the seed result.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-06-14-add-shillinq-consultancy-project-accounting/tasks.md#task-15
	 */
	private function reportProjectSeedResult(IOutput $output, array $seeded): void {
		['label' => $label, 'result' => $result] = $seeded;
		if (($result['success'] ?? false) === true) {
			$output->info(
				$label . ' seeded: ' . ($result['seeded'] ?? 0) . ' created, ' . ($result['skipped'] ?? 0) . ' skipped.'
			);
		}

		if (($result['success'] ?? false) !== true) {
			$output->warning($label . ' seeding issue: ' . ($result['message'] ?? 'unknown error'));
		}
	}//end reportProjectSeedResult()

	/**
	 * Seed the consultancy-project-accounting templates (CostProject + CostCenter)
	 * from lib/Settings/seeds/project-templates.json and
	 * lib/Settings/seeds/cost-center-templates.json, idempotently per administration.
	 *
	 * Deduplication keys: CostProject on projectNumber + administrationId;
	 * CostCenter on code + administrationId. Re-runs preserve operator
	 * edits per REQ-CPA-110 / REQ-CPA-111 / REQ-CPA-112. Skipped when
	 * administration_id is not configured (C2 — prevents "default"
	 * contamination of real tenant data).
	 *
	 * @param IOutput $output The output interface for progress reporting.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookkeeping-consultancy-project-accounting/tasks.md#task-16
	 * @spec openspec/specs/bookkeeping-consultancy-project-accounting/spec.md
	 *       (REQ-CPA-110, REQ-CPA-111, REQ-CPA-112)
	 */
	private function seedConsultancyProjectAccountingTemplates(IOutput $output): void {
		$settings = $this->settingsService->getSettings();
		$administrationId = ($settings['administration_id'] ?? '');

		if ($administrationId === '') {
			$output->warning(
				'Shillinq: administration_id not configured — skipping consultancy project accounting seed (REQ-CPA-112).'
			);
			return;
		}

		try {
			$objectService = $this->container->get('OCA\OpenRegister\Service\ObjectService');
			$registerSlug = $this->settingsService->getRegisterSlug();
		} catch (\Throwable $e) {
			$output->info('Shillinq: ObjectService unavailable, skipping consultancy project accounting seed');
			return;
		}

		$target = [
			'output' => $output,
			'objectService' => $objectService,
			'registerSlug' => $registerSlug,
			'administrationId' => $administrationId,
		];
		$this->seedConsultancyProjectTemplates(target: $target);
		$this->seedConsultancyCostCenterTemplates(target: $target);

	}//end seedConsultancyProjectAccountingTemplates()

	/**
	 * Import project-flavoured AnalyticalDimension seed records from
	 * project-templates.json idempotently.
	 *
	 * Formerly seeded CostProject objects; retargeted to AnalyticalDimension
	 * (dimensionType=project) by retire-cost-project per REQ-RCP-003.
	 * Deduplication key: projectNumber + administrationId on AnalyticalDimension.
	 *
	 * @param array<string,mixed> $target The progress output, the OR ObjectService, the shillinq register slug and the configured administration
	 *                                    id.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bookkeeping-consultancy-project-accounting/spec.md (REQ-CPA-110)
	 * @spec openspec/changes/archive/2026-06-14-retire-cost-project/specs/retire-cost-project/spec.md (REQ-RCP-003)
	 */
	private function seedConsultancyProjectTemplates(array $target): void {
		$output = $target['output'];
		$projects = $this->readSeedRows(
			output: $target['output'],
			seed: ['file' => 'project-templates.json', 'label' => 'project template', 'key' => 'projects']
		);
		if ($projects === null) {
			return;
		}

		if (empty($projects) === true) {
			$output->info('Shillinq: project template seed file contains no projects, skipping');
			return;
		}

		$counts = ['seeded' => 0, 'skipped' => 0, 'ignored' => 0];

		foreach ($projects as $project) {
			$project['administrationId'] = $target['administrationId'];
			$outcome = $this->seedProjectTemplate(target: $target, project: $project);
			$counts[$outcome]++;
		}

		$output->info(
			'Project templates seeded (AnalyticalDimension, dimensionType=project): ' . $counts['seeded'] . ' created, '
			. $counts['skipped'] . ' skipped (already exist).'
		);

	}//end seedConsultancyProjectTemplates()

	/**
	 * Seed one project-flavoured AnalyticalDimension unless its projectNumber already exists.
	 *
	 * @param array{output: IOutput, objectService: object, registerSlug: string} $target The progress output, the OR ObjectService and the shillinq
	 *                                                                                    register slug.
	 * @param array<string,mixed>                                                 $project The seed row, stamped with the configured administrationId.
	 *
	 * @return string One of `seeded`, `skipped` or `ignored` (no projectNumber, or a reported failure).
	 *
	 * @spec openspec/specs/bookkeeping-consultancy-project-accounting/spec.md (REQ-CPA-110)
	 */
	private function seedProjectTemplate(array $target, array $project): string {
		$projectNumber = ($project['projectNumber'] ?? null);
		if ($projectNumber === null) {
			return 'ignored';
		}

		try {
			// Deduplication: check by projectNumber + administrationId on AnalyticalDimension
			// (dimensionType=project) — formerly checked CostProject (retired per REQ-RCP-003).
			$filters = ['projectNumber' => $projectNumber, 'administrationId' => $project['administrationId'], 'dimensionType' => 'project'];
			$existing = $this->findOneRecord(where: $this->analyticalDimensionIn(target: $target), filters: $filters);
		} catch (\Throwable $e) {
			$target['output']->warning('Shillinq: project template lookup failed for ' . $projectNumber . ': ' . $e->getMessage());
			return 'ignored';
		}

		if (empty($existing) === false) {
			return 'skipped';
		}

		// Strip the @self envelope before persistence — @self is a seed-file convention
		// not an AnalyticalDimension schema field.
		unset($project['@self'], $project['_meta']);

		try {
			$target['objectService']->saveObject(
				object: $project,
				options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $target['registerSlug'], schema: 'AnalyticalDimension')),
				_rbac: false
			);
			return 'seeded';
		} catch (\Throwable $e) {
			$target['output']->warning('Shillinq: project template save failed for ' . $projectNumber . ': ' . $e->getMessage());
			return 'ignored';
		}
	}//end seedProjectTemplate()

	/**
	 * Import CostCenter seed records from cost-center-templates.json idempotently.
	 *
	 * @param array<string,mixed> $target The progress output, the OR ObjectService, the shillinq register slug and the configured administration
	 *                                    id.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bookkeeping-consultancy-project-accounting/spec.md (REQ-CPA-111)
	 */
	private function seedConsultancyCostCenterTemplates(array $target): void {
		$output = $target['output'];
		$costCenters = $this->readSeedRows(
			output: $target['output'],
			seed: ['file' => 'cost-center-templates.json', 'label' => 'CostCenter', 'key' => 'costCenters']
		);
		if ($costCenters === null) {
			return;
		}

		if (empty($costCenters) === true) {
			$output->info('Shillinq: CostCenter seed file contains no records, skipping');
			return;
		}

		$counts = ['seeded' => 0, 'skipped' => 0, 'ignored' => 0];

		foreach ($costCenters as $costCenter) {
			$costCenter['administrationId'] = $target['administrationId'];
			$outcome = $this->seedCostCenterTemplate(target: $target, costCenter: $costCenter);
			$counts[$outcome]++;
		}

		$output->info(
			'CostCenter templates seeded: ' . $counts['seeded'] . ' created, ' . $counts['skipped'] . ' skipped (already exist).'
		);

	}//end seedConsultancyCostCenterTemplates()

	/**
	 * Seed one cost-center AnalyticalDimension unless its code already exists.
	 *
	 * @param array{output: IOutput, objectService: object, registerSlug: string} $target The progress output, the OR ObjectService and the shillinq
	 *                                                                                    register slug.
	 * @param array<string,mixed>                                                 $costCenter The seed row, stamped with the configured
	 *                                                                                        administrationId.
	 *
	 * @return string One of `seeded`, `skipped` or `ignored` (no code, or a reported failure).
	 *
	 * @spec openspec/specs/bookkeeping-consultancy-project-accounting/spec.md (REQ-CPA-111)
	 */
	private function seedCostCenterTemplate(array $target, array $costCenter): string {
		$code = ($costCenter['code'] ?? null);
		if ($code === null) {
			return 'ignored';
		}

		try {
			$filters = ['code' => $code, 'administrationId' => $costCenter['administrationId'], 'dimensionType' => 'cost-center'];
			$existing = $this->findOneRecord(where: $this->analyticalDimensionIn(target: $target), filters: $filters);
		} catch (\Throwable $e) {
			$target['output']->warning('Shillinq: CostCenter lookup failed for ' . $code . ': ' . $e->getMessage());
			return 'ignored';
		}

		if (empty($existing) === false) {
			return 'skipped';
		}

		$costCenter['dimensionType'] = 'cost-center';
		unset($costCenter['@self']);

		try {
			$target['objectService']->saveObject(
				object: $costCenter,
				options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $target['registerSlug'], schema: 'AnalyticalDimension')),
				_rbac: false
			);
			return 'seeded';
		} catch (\Throwable $e) {
			$target['output']->warning('Shillinq: CostCenter save failed for ' . $code . ': ' . $e->getMessage());
			return 'ignored';
		}
	}//end seedCostCenterTemplate()

	/**
	 * Read a seed file under Settings/seeds/ and return the rows under one key, or null (reported) when unusable.
	 *
	 * @param IOutput                                    $output The output interface for progress reporting.
	 * @param array{file: string, label: string, key: string} $seed   The seed file name, its name in the warnings and the key that holds the rows.
	 *
	 * @return mixed The rows (`[]` when the key is absent), or null when the file is missing, unreadable or invalid JSON.
	 *
	 * @spec openspec/specs/bookkeeping-consultancy-project-accounting/spec.md (REQ-CPA-111)
	 */
	private function readSeedRows(IOutput $output, array $seed): mixed {
		$seedPath = __DIR__ . '/../Settings/seeds/' . $seed['file'];
		if (file_exists($seedPath) === false) {
			$output->warning('Shillinq: ' . $seed['label'] . ' seed file not found, skipping');
			return null;
		}

		$content = file_get_contents($seedPath);
		if ($content === false) {
			$output->warning('Shillinq: failed to read ' . $seed['label'] . ' seed file, skipping');
			return null;
		}

		$data = json_decode($content, true);
		if (json_last_error() !== JSON_ERROR_NONE) {
			$output->warning('Shillinq: failed to parse ' . $seed['label'] . ' seed file: ' . json_last_error_msg());
			return null;
		}

		return ($data[$seed['key']] ?? []);
	}//end readSeedRows()

	/**
	 * Where the consultancy templates live: the AnalyticalDimension schema of the seed target's register.
	 *
	 * @param array{objectService: object, registerSlug: string} $target The OR ObjectService and the shillinq register slug.
	 *
	 * @return array{objectService: object, registerSlug: string, schema: string} The lookup target.
	 *
	 * @spec openspec/specs/bookkeeping-consultancy-project-accounting/spec.md (REQ-CPA-110)
	 */
	private function analyticalDimensionIn(array $target): array {
		return ['objectService' => $target['objectService'], 'registerSlug' => $target['registerSlug'], 'schema' => 'AnalyticalDimension'];
	}//end analyticalDimensionIn()

	/**
	 * Find the one record of a schema that matches the given filters.
	 *
	 * @param array{objectService: mixed, registerSlug: string, schema: string} $where OpenRegister's ObjectService, the register and the schema to
	 *                                                                                 search.
	 * @param array<string,mixed>                                               $filters The deduplication filters.
	 *
	 * @return mixed The findAll result, at most one row.
	 *
	 * @spec openspec/specs/bookkeeping-consultancy-project-accounting/spec.md (REQ-CPA-111)
	 */
	private function findOneRecord(array $where, array $filters): mixed {
		return $where['objectService']
			->setRegister($where['registerSlug'])
			->setSchema($where['schema'])
			->findAll(['filters' => $filters, 'limit' => 1]);
	}//end findOneRecord()

	/**
	 * Import the Selectielijst Gemeenten 2020 retention rules, idempotently.
	 *
	 * Calls SettingsService::seedSelectielijst() which skips already-existing
	 * seeded rules and preserves operator-authored overrides per REQ-ARC-002.
	 * Safe to call on every install/upgrade — the seed is idempotent.
	 *
	 * @param IOutput $output The output interface for progress reporting
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-06-14-add-shillinq-archiefwet-retention/tasks.md#task-11
	 */
	private function seedSelectielijstRules(IOutput $output): void {
		$output->info('Seeding Archiefwet Selectielijst Gemeenten 2020 retention rules...');

		$result = $this->settingsService->seedSelectielijst();

		if (($result['success'] ?? false) === true) {
			$seeded = ($result['seeded'] ?? 0);
			$skipped = ($result['skipped'] ?? 0);
			$output->info(
				'Selectielijst retention rules seeded: ' . $seeded . ' created, ' . $skipped . ' skipped (already exist).'
			);
		}

		if (($result['success'] ?? false) !== true) {
			$message = ($result['message'] ?? 'unknown error');
			$output->warning('Selectielijst seeding issue: ' . $message);
		}

	}//end seedSelectielijstRules()

	/**
	 * Seed T3 NL-compliance reference data (BTW tariffs + BBV taakvelden), idempotently.
	 *
	 * Both seeds are statutory reference catalogues that are not tenant-specific,
	 * so they are seeded unconditionally. Deduplication is handled inside the
	 * SettingsService seed helpers (by code), keeping re-runs safe.
	 *
	 * @param IOutput $output The output interface for progress reporting.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-06-14-add-shillinq-bookkeeping-operations/tasks.md#task-311
	 */
	private function seedComplianceReferenceData(IOutput $output): void {
		$output->info('Seeding BTW tariffs...');
		$vatResult = $this->settingsService->seedBtwTariffs();
		if (($vatResult['success'] ?? false) === true) {
			$output->info(
				'BTW tariffs seeded: ' . ($vatResult['seeded'] ?? 0) . ' created, ' . ($vatResult['skipped'] ?? 0) . ' skipped.'
			);
		}

		if (($vatResult['success'] ?? false) !== true) {
			$output->warning('BTW tariffs seeding issue: ' . ($vatResult['message'] ?? 'unknown error'));
		}

		$output->info('Seeding BBV taakvelden...');
		$bbvResult = $this->settingsService->seedBbvTaakvelden();
		if (($bbvResult['success'] ?? false) === true) {
			$output->info(
				'BBV taakvelden seeded: ' . ($bbvResult['seeded'] ?? 0) . ' created, ' . ($bbvResult['skipped'] ?? 0) . ' skipped.'
			);
		}

		if (($bbvResult['success'] ?? false) !== true) {
			$output->warning('BBV taakvelden seeding issue: ' . ($bbvResult['message'] ?? 'unknown error'));
		}

		$this->seedBbvMappingsForMunicipalAdministrations(output: $output);

		$this->seedBbvStamData(output: $output);

	}//end seedComplianceReferenceData()

	/**
	 * Seed the statutory BBV stam-data catalogues via BbvSeedService.
	 *
	 * The `bookkeeping-bbv-compliance` spec (§Seed Data) requires the 53
	 * gemeente / 14 waterschap taakvelden, the economische categorieën, the 39
	 * beleidsindicatoren and the RGS-decentraal mapping to be loaded for every
	 * BBV tenant. `BbvSeedService` implements exactly that and is idempotent,
	 * but its injection into this repair step was dropped as an "unused
	 * constructor injection" (commit 8c773b6a) after the call site had already
	 * been removed (f4c8101e) — so nothing replaced it and the catalogues have
	 * not been seeded since. `ProgrammabegrotingService` and `BudgetOverrunGuard`
	 * both query the `Taakveld` schema, so the tables were being read empty.
	 *
	 * Distinct from `SettingsService::seedBbvTaakvelden()` above, which seeds a
	 * DIFFERENT schema (`BbvTaakveld`, from bbv-taakvelden-2024.json) — the two
	 * are not substitutes for one another.
	 *
	 * Failure is reported but never aborts the repair run: a missing catalogue
	 * must not block an upgrade.
	 *
	 * @param IOutput $output The output interface for progress reporting.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bookkeeping-bbv-compliance/spec.md
	 */
	private function seedBbvStamData(IOutput $output): void {
		$output->info('Seeding BBV stam-data catalogues...');

		try {
			$result = $this->bbvSeedService->seedAll();
		} catch (\Throwable $e) {
			$output->warning('BBV stam-data seeding failed: ' . $e->getMessage());
			$this->logger->warning(
				'Shillinq: BBV stam-data seeding failed',
				['exception' => $e->getMessage()]
			);
			return;
		}

		if (($result['success'] ?? false) !== true) {
			$output->warning('BBV stam-data seeding issue: ' . ($result['message'] ?? 'unknown error'));
			return;
		}

		foreach (($result['counts'] ?? []) as $schema => $counts) {
			$output->info(
				'BBV ' . $schema . ' seeded: ' . ($counts['seeded'] ?? 0) . ' created, ' . ($counts['skipped'] ?? 0) . ' skipped.'
			);
		}

	}//end seedBbvStamData()

	/**
	 * Seed the default RGS → BBV account mapping for every existing municipal
	 * administration (REQ-BBV-006). The seed is per-administration scoped: a
	 * fresh `gemeente`-type administration receives the bundled defaults, but
	 * non-municipal administrations are skipped. Records the BBV gate's
	 * installation date inside SettingsService::seedBbvAccountMappings so the
	 * BbvComplianceGuard's forward-only filter has an anchor (REQ-BBV-003).
	 *
	 * Idempotent on re-run via the (administrationId, accountNumber)
	 * uniqueness key — operator overrides are preserved per REQ-BBV-006.
	 *
	 * @param IOutput $output The output interface for progress reporting.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bookkeeping-bbv-compliance/spec.md (REQ-BBV-006)
	 */
	private function seedBbvMappingsForMunicipalAdministrations(IOutput $output): void {
		try {
			$objectService = $this->container->get('OCA\OpenRegister\Service\ObjectService');
		} catch (\Throwable $e) {
			$output->info(
				'Shillinq: ObjectService unavailable, skipping per-administration BBV mapping seed'
			);
			return;
		}

		$found = $this->findBbvAdministrations(output: $output, objectService: $objectService);
		if ($found === null) {
			return;
		}

		$administrations = $found['rows'];
		if (empty($administrations) === true) {
			$output->info('Shillinq: no administrations found, skipping BBV mapping seed');
			return;
		}

		$totalSeeded = 0;
		$totalSkipped = 0;

		foreach ($administrations as $administration) {
			$counts = $this->seedBbvForAdministration(output: $output, administration: $administration);
			$totalSeeded += $counts['seeded'];
			$totalSkipped += $counts['skipped'];
		}

		$output->info(
			'BBV mapping seed complete: ' . $totalSeeded . ' total created, ' . $totalSkipped . ' total skipped across municipal administrations.'
		);

	}//end seedBbvMappingsForMunicipalAdministrations()

	/**
	 * Load the Administration objects, or null (reported) when the register is not present yet.
	 *
	 * @param IOutput $output        The output interface for progress reporting.
	 * @param mixed   $objectService OpenRegister's ObjectService.
	 *
	 * @return array{rows: mixed}|null The findAll result under `rows`.
	 *
	 * @spec openspec/specs/bookkeeping-bbv-compliance/spec.md (REQ-BBV-006)
	 */
	private function findBbvAdministrations(IOutput $output, mixed $objectService): array|null {
		try {
			$registerSlug = $this->settingsService->getRegisterSlug();
			$administrations = $objectService
				->setRegister($registerSlug)
				->setSchema('Administration')
				->findAll(['limit' => 200]);
		} catch (\Throwable $e) {
			$output->info(
				'Shillinq: Administration register not yet present, skipping BBV mapping seed'
			);
			return null;
		}

		return ['rows' => $administrations];
	}//end findBbvAdministrations()

	/**
	 * Seed the BBV account mappings for one administration when it is municipal.
	 *
	 * @param IOutput $output         The output interface for progress reporting.
	 * @param mixed   $administration The Administration row (ObjectEntity or array).
	 *
	 * @return array{seeded: int, skipped: int} The counts to add to the totals (zero when skipped or failed).
	 *
	 * @spec openspec/specs/bookkeeping-bbv-compliance/spec.md (REQ-BBV-006)
	 */
	private function seedBbvForAdministration(IOutput $output, mixed $administration): array {
		$municipalTypes = ['municipality', 'province', 'waterAuthority'];

		// OpenRegister's findAll() returns ObjectEntity instances, not plain
		// arrays; array-indexing one directly throws "Cannot use object of
		// type ...ObjectEntity as array" (issue #508). Normalise first.
		$administrationRow = $this->asArray(row: $administration);
		$administrationType = (string)($administrationRow['administrationType'] ?? '');
		if (in_array($administrationType, $municipalTypes, true) === false) {
			return ['seeded' => 0, 'skipped' => 0];
		}

		$administrationId = (string)($administrationRow['administrationCode'] ?? $administrationRow['id'] ?? $administrationRow['uuid'] ?? '');
		if ($administrationId === '') {
			return ['seeded' => 0, 'skipped' => 0];
		}

		$output->info(
			'Seeding BBV account mappings for administration ' . $administrationId . ' (' . $administrationType . ')...'
		);
		$result = $this->settingsService->seedBbvAccountMappings(
			administrationId: $administrationId,
			administrationType: $administrationType
		);

		return $this->reportBbvSeedResult(output: $output, seeded: ['administrationId' => $administrationId, 'result' => $result]);
	}//end seedBbvForAdministration()

	/**
	 * Report one administration's BBV mapping seed result and return its counts.
	 *
	 * @param IOutput                                                     $output The output interface for progress reporting.
	 * @param array{administrationId: string, result: array<string,mixed>} $seeded The administration that was seeded, and the
	 *                                                                             seedBbvAccountMappings() result.
	 *
	 * @return array{seeded: int, skipped: int} The counts on success, zero on failure.
	 *
	 * @spec openspec/specs/bookkeeping-bbv-compliance/spec.md (REQ-BBV-006)
	 */
	private function reportBbvSeedResult(IOutput $output, array $seeded): array {
		if (($seeded['result']['success'] ?? false) === true) {
			$output->info(
				'BBV mappings seeded for ' . $seeded['administrationId'] . ': '
				. ($seeded['result']['seeded'] ?? 0) . ' created, '
				. ($seeded['result']['skipped'] ?? 0) . ' skipped.'
			);
			return ['seeded' => (int)($seeded['result']['seeded'] ?? 0), 'skipped' => (int)($seeded['result']['skipped'] ?? 0)];
		}

		$output->warning(
			'BBV mapping seed failed for ' . $seeded['administrationId'] . ': '
			. ($seeded['result']['message'] ?? 'unknown error')
		);

		return ['seeded' => 0, 'skipped' => 0];
	}//end reportBbvSeedResult()

	/**
	 * Normalise an OpenRegister ObjectService row (ObjectEntity or array) to a
	 * plain array<string,mixed>.
	 *
	 * OpenRegister's findAll()/find() return ObjectEntity instances, not plain
	 * arrays; array-indexing an ObjectEntity directly (`$row['field']`) throws
	 * "Cannot use object of type OCA\OpenRegister\Db\ObjectEntity as array"
	 * (issue #508). Mirrors the `asArray()` helper used elsewhere in this app
	 * (e.g. LeasePaymentScheduleService, TrialBalanceService).
	 *
	 * @param mixed $row Raw row from ObjectService::findAll()/find().
	 *
	 * @return array<string,mixed> The object as an array (empty array when unusable).
	 */
	private function asArray(mixed $row): array {
		return (ObjectRows::payload($row) ?? []);
	}//end asArray()

	/**
	 * Seed the KOR thresholds from kor-thresholds-2026.json, idempotently.
	 *
	 * Deduplication key is fiscalYear: if a KorThreshold record with the same
	 * fiscalYear already exists in OpenRegister, the seed entry is skipped.
	 * This means re-running the repair step is safe and preserves operator edits.
	 *
	 * @param IOutput $output The output interface for progress reporting.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-06-14-add-shillinq-kor-kleine-ondernemersregeling/tasks.md#task-12
	 */
	private function seedKorThresholds(IOutput $output): void {
		$thresholds = $this->readSeedRows(output: $output, seed: ['file' => 'kor-thresholds-2026.json', 'label' => 'KOR threshold', 'key' => 'thresholds']);
		if ($thresholds === null) {
			return;
		}

		if (empty($thresholds) === true) {
			$output->info('Shillinq: KOR threshold seed file contains no thresholds, skipping');
			return;
		}

		try {
			$this->writeKorThresholds(output: $output, thresholds: $thresholds);
		} catch (\Throwable $e) {
			$output->warning('Shillinq: KOR threshold seeding failed: ' . $e->getMessage());
			$this->logger->warning(
				'Shillinq: KOR threshold seeding failed',
				['exception' => $e->getMessage()]
			);
		}//end try

	}//end seedKorThresholds()

	/**
	 * Save every KorThreshold whose fiscalYear is not seeded yet, then report the counts.
	 *
	 * @param IOutput      $output     The output interface for progress reporting.
	 * @param array<mixed> $thresholds The seed rows.
	 *
	 * @return void
	 *
	 * @throws \Throwable When OpenRegister lookups or saves fail.
	 *
	 * @spec openspec/changes/archive/2026-06-14-add-shillinq-kor-kleine-ondernemersregeling/tasks.md#task-12
	 */
	private function writeKorThresholds(IOutput $output, array $thresholds): void {
		$objectService = $this->container->get('OCA\OpenRegister\Service\ObjectService');
		$registerSlug = $this->settingsService->getRegisterSlug();
		$seeded = 0;
		$skipped = 0;

		foreach ($thresholds as $threshold) {
			$fiscalYear = ($threshold['fiscalYear'] ?? null);
			if ($fiscalYear === null) {
				continue;
			}

			$existing = $this->findOneRecord(
				where: ['objectService' => $objectService, 'registerSlug' => $registerSlug, 'schema' => 'KorThreshold'],
				filters: ['fiscalYear' => $fiscalYear]
			);

			if (empty($existing) === false) {
				$skipped++;
				continue;
			}

			$objectService->saveObject(
				object: $threshold,
				options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $registerSlug, schema: 'KorThreshold')),
				_rbac: false
			);
			$seeded++;
		}//end foreach

		$output->info(
			'Shillinq: KOR thresholds seeded: ' . $seeded . ' created, ' . $skipped . ' skipped (already exist).'
		);
	}//end writeKorThresholds()

	/**
	 * Seed the demo Barcode records, idempotently.
	 *
	 * Calls `SettingsService::seedInventoryBarcodes()`. Idempotent: barcodes
	 * matched by `(barcode, uomCode)` are skipped, preserving operator edits
	 * per REQ-SKU-011. The demo barcodes reference inventory-product-catalog
	 * demo SKUs (DV-KAT-SENIOR-2KG, VIT-C-1000MG-100CT).
	 *
	 * @param IOutput $output The output interface for progress reporting.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-06-14-inventory-barcode-sku/tasks.md#task-15
	 */
	private function seedInventoryBarcodeDemo(IOutput $output): void {
		$output->info('Seeding demo barcodes...');
		$result = $this->settingsService->seedInventoryBarcodes();

		if (($result['success'] ?? false) === true) {
			$output->info(
				'Demo barcodes seeded: ' . ($result['seeded'] ?? 0) . ' created, ' . ($result['skipped'] ?? 0) . ' skipped.'
			);
			return;
		}

		$output->warning('Demo barcode seeding issue: ' . ($result['message'] ?? 'unknown error'));

	}//end seedInventoryBarcodeDemo()

	/**
	 * Seed the demo InventoryLot records, idempotently.
	 *
	 * Calls `SettingsService::seedInventoryLots()`. Idempotent: lots
	 * matched by `(administrationId, lotNumber)` are skipped, preserving
	 * operator edits per REQ-LOT-002. The seed references inventory-product-
	 * catalog demo SKUs (DV-KAT-SENIOR-2KG etc.); the lots still load when
	 * those Products are absent and become discoverable once they land.
	 *
	 * @param IOutput $output The output interface for progress reporting.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-06-14-inventory-lot-batch-expiry/tasks.md#task-14
	 */
	private function seedInventoryLotsDemo(IOutput $output): void {
		$output->info('Seeding demo inventory lots...');
		$result = $this->settingsService->seedInventoryLots();

		if (($result['success'] ?? false) === true) {
			$output->info(
				'Demo inventory lots seeded: ' . ($result['seeded'] ?? 0) . ' created, ' . ($result['skipped'] ?? 0) . ' skipped.'
			);
			return;
		}

		$output->warning('Demo inventory lot seeding issue: ' . ($result['message'] ?? 'unknown error'));

	}//end seedInventoryLotsDemo()

	/**
	 * Seed example InventoryValuation snapshots from
	 * `inventory-valuation-examples.json`, idempotently per administration.
	 *
	 * Calls SettingsService::seedInventoryValuationExamples(). Idempotent:
	 * dedupes on (productId, warehouse, status=active, administrationId)
	 * per REQ-INV-005 so re-runs are safe and operator edits persist.
	 * Skipped when administration_id is not configured (C2).
	 *
	 * @param IOutput $output The output interface for progress reporting.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-06-14-inventory-valuation-fifo-avg/tasks.md#task-12
	 */
	private function seedInventoryValuationExamples(IOutput $output): void {
		$settings = $this->settingsService->getSettings();
		$administrationId = ($settings['administration_id'] ?? '');

		if ($administrationId === '') {
			$output->info('Shillinq: InventoryValuation example seed skipped (no default administration configured)');
			return;
		}

		$output->info('Seeding inventory valuation examples...');
		$result = $this->settingsService->seedInventoryValuationExamples(administrationId: $administrationId);

		if (($result['success'] ?? false) === true) {
			$output->info(
				'Inventory valuation examples seeded: '
				. ($result['seeded'] ?? 0) . ' created, ' . ($result['skipped'] ?? 0) . ' skipped.'
			);
			return;
		}

		$output->warning('Inventory valuation example seeding issue: ' . ($result['message'] ?? 'unknown error'));

	}//end seedInventoryValuationExamples()

	/**
	 * Seed example InventoryStock records from the three location seed files
	 * (stock-amsterdam.json, stock-rotterdam.json, stock-utrecht.json),
	 * idempotently per administration.
	 *
	 * Calls SettingsService::seedInventoryStockExamples() which deduplicates
	 * on (administrationId, productSku, locationCode) per REQ-IST-002 +
	 * REQ-IST-009 so re-runs are safe and operator edits to quantities
	 * persist across upgrades. Skipped when administration_id is not
	 * configured (C2 — prevents "default" contamination of real tenant data).
	 *
	 * @param IOutput $output The output interface for progress reporting.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-06-14-inventory-stock-tracking/tasks.md#task-12
	 */
	private function seedInventoryStockExamples(IOutput $output): void {
		$settings = $this->settingsService->getSettings();
		$administrationId = ($settings['administration_id'] ?? '');

		if ($administrationId === '') {
			$output->info('Shillinq: InventoryStock seed skipped (no default administration configured)');
			return;
		}

		$output->info('Seeding InventoryStock examples...');
		$result = $this->settingsService->seedInventoryStockExamples(administrationId: $administrationId);

		if (($result['success'] ?? false) === true) {
			$output->info(
				'InventoryStock examples seeded: '
				. ($result['seeded'] ?? 0) . ' created, ' . ($result['skipped'] ?? 0) . ' skipped.'
			);
			return;
		}

		$output->warning('InventoryStock example seeding issue: ' . ($result['message'] ?? 'unknown error'));

	}//end seedInventoryStockExamples()

	/**
	 * Seed the default `InventoryGLConfig` record per administration,
	 * idempotently (inventory-cogs-posting REQ-CG-001 + Task 11).
	 *
	 * Calls SettingsService::seedInventoryGLConfig() which dedupes on
	 * administrationId per REQ-CG-001 (one active config per tenant)
	 * so re-runs preserve operator overrides. Skipped when
	 * administration_id is not configured (C2 — prevents "default"
	 * contamination of real tenant data).
	 *
	 * @param IOutput $output The output interface for progress reporting.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-06-14-inventory-cogs-posting/tasks.md#task-11
	 */
	private function seedInventoryGLConfig(IOutput $output): void {
		$settings = $this->settingsService->getSettings();
		$administrationId = ($settings['administration_id'] ?? '');

		if ($administrationId === '') {
			$output->info('Shillinq: InventoryGLConfig seed skipped (no default administration configured)');
			return;
		}

		$output->info('Seeding InventoryGLConfig defaults (RGS 3.5 MKB)...');
		$result = $this->settingsService->seedInventoryGLConfig(administrationId: $administrationId);

		if (($result['success'] ?? false) === true) {
			$output->info(
				'InventoryGLConfig seeded: '
				. ($result['seeded'] ?? 0) . ' created, ' . ($result['skipped'] ?? 0) . ' skipped.'
			);
			return;
		}

		$output->warning('InventoryGLConfig seeding issue: ' . ($result['message'] ?? 'unknown error'));

	}//end seedInventoryGLConfig()

	/**
	 * Seed the bookkeeping-waterschappen-bbv-variant slice-01 demo data
	 * (BBVProgramme + BudgetBBVMapping) idempotently per administration.
	 *
	 * Calls SettingsService::seedBbvProgrammes() and seedBudgetBbvMappings().
	 * Both seeders dedupe on natural keys per REQ-BBVW-001 / REQ-BBVW-002 so
	 * re-runs never create duplicates and operator edits persist across
	 * upgrades. Skipped when administration_id is not configured (C2 —
	 * prevents "default" contamination of real tenant data).
	 *
	 * @param IOutput $output The output interface for progress reporting.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookkeeping-waterschappen-bbv-variant-01-config-schemas-seed/tasks.md#seed-data
	 */
	private function seedBbvWaterschappenDemo(IOutput $output): void {
		$settings = $this->settingsService->getSettings();
		$administrationId = ($settings['administration_id'] ?? '');

		if ($administrationId === '') {
			$output->info('Shillinq: BBV waterschappen demo seed skipped (no default administration configured)');
			return;
		}

		$output->info('Seeding BBVProgramme demo records...');
		$progResult = $this->settingsService->seedBbvProgrammes(administrationId: $administrationId);
		if (($progResult['success'] ?? false) === true) {
			$output->info(
				'BBVProgramme demo records seeded: '
				. ($progResult['seeded'] ?? 0) . ' created, ' . ($progResult['skipped'] ?? 0) . ' skipped.'
			);
		}

		if (($progResult['success'] ?? false) !== true) {
			$output->warning('BBVProgramme demo seeding issue: ' . ($progResult['message'] ?? 'unknown error'));
			return;
		}

		$output->info('Seeding BudgetBBVMapping demo records...');
		$mapResult = $this->settingsService->seedBudgetBbvMappings(administrationId: $administrationId);
		if (($mapResult['success'] ?? false) === true) {
			$output->info(
				'BudgetBBVMapping demo records seeded: '
				. ($mapResult['seeded'] ?? 0) . ' created, ' . ($mapResult['skipped'] ?? 0) . ' skipped.'
			);
			return;
		}

		$output->warning('BudgetBBVMapping demo seeding issue: ' . ($mapResult['message'] ?? 'unknown error'));

	}//end seedBbvWaterschappenDemo()

	/**
	 * Seed the chart of accounts from the configured RGS template, idempotently.
	 *
	 * Seeding is skipped when administration_id is not configured (C2) to prevent
	 * orphan accounts under a "default" id that contaminates real tenant data later.
	 *
	 * @param IOutput $output The output interface for progress reporting
	 *
	 * @return void
	 */
	private function seedChartOfAccounts(IOutput $output): void {
		$settings = $this->settingsService->getSettings();
		$template = $this->rgsTemplate(settings: $settings);

		$administrationId = ($settings['administration_id'] ?? '');

		if ($administrationId === '') {
			// C2: seeding under a hardcoded "default" administrationId contaminates
			// real tenants when the admin later configures a proper id. Skip the seed
			// entirely and surface a clear admin notice instead.
			$output->warning(
				'Shillinq: administration_id not configured — skipping chart of accounts seed. '
				. 'Go to Shillinq admin settings, set administration_id, then click '
				. '"Seed Chart of Accounts" to initialise.'
			);
			$this->logger->warning(
				'Shillinq: administration_id not configured, skipping chart of accounts seed'
			);
			return;
		}

		$output->info('Seeding chart of accounts (template: ' . $template . ')...');

		$seedResult = $this->settingsService->seedRgsTemplate(
			templateVariant: $template,
			administrationId: $administrationId
		);

		$this->reportSeedResult(output: $output, seed: ['result' => $seedResult, 'seeded' => 'Chart of accounts', 'issue' => 'Chart of accounts']);

		$allocationResult = $this->settingsService->seedAllocationRules(administrationId: $administrationId);

		$this->reportSeedResult(output: $output, seed: ['result' => $allocationResult, 'seeded' => 'AllocationRule examples', 'issue' => 'AllocationRule']);

	}//end seedChartOfAccounts()

	/**
	 * The configured RGS template variant, `mkb` when none is configured.
	 *
	 * @param array<string,mixed> $settings The app settings.
	 *
	 * @return string The template variant.
	 */
	private function rgsTemplate(array $settings): string {
		$templateRaw = ($settings['rgs_template'] ?? '');
		$template = 'mkb';
		if ($templateRaw !== '') {
			$template = $templateRaw;
		}

		return $template;
	}//end rgsTemplate()

	/**
	 * Report a seed result: the counts on success, the message otherwise.
	 *
	 * @param IOutput                                                       $output The output interface for progress reporting.
	 * @param array{result: array<string,mixed>, seeded: string, issue: string} $seed The seed result with success flag and counts, and what was
	 *                                                                                seeded in the success line and in the issue line.
	 *
	 * @return void
	 */
	private function reportSeedResult(IOutput $output, array $seed): void {
		['result' => $result, 'seeded' => $seededLabel, 'issue' => $issueLabel] = $seed;
		if ($result['success'] === true) {
			$seeded = ($result['seeded'] ?? 0);
			$skipped = ($result['skipped'] ?? 0);
			$output->info(
				$seededLabel . ' seeded: ' . $seeded . ' created, ' . $skipped . ' skipped (already exist).'
			);
		}

		if ($result['success'] !== true) {
			$message = ($result['message'] ?? 'unknown error');
			$output->warning($issueLabel . ' seeding issue: ' . $message);
		}
	}//end reportSeedResult()

	/**
	 * Seed the ReimbursementPolicy master-data records from
	 * reimbursement-policies-2026.json, idempotently per administration.
	 *
	 * Deduplication key is (policyId, administrationId): if a ReimbursementPolicy
	 * record with the same policyId already exists for the seeded administration
	 * it is skipped. Re-running the repair step is safe and preserves operator
	 * edits per REQ-ERP-004 (one active policy per administration).
	 *
	 * @param IOutput $output The output interface for progress reporting.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-06-14-expense-reimbursement-or-passthrough/tasks.md#task-18
	 */
	private function seedReimbursementPolicies(IOutput $output): void {
		$policies = $this->readSeedRows(
			output: $output,
			seed: ['file' => 'reimbursement-policies-2026.json', 'label' => 'ReimbursementPolicy', 'key' => 'policies']
		);
		if ($policies === null) {
			return;
		}

		if (empty($policies) === true) {
			$output->info('Shillinq: ReimbursementPolicy seed file contains no policies, skipping');
			return;
		}

		$this->seedAdministrationRecords(output: $output, records: ['schema' => 'ReimbursementPolicy', 'keyField' => 'policyId', 'rows' => $policies]);

	}//end seedReimbursementPolicies()

	/**
	 * Seed the PassThroughMarkupRule master-data records from
	 * passthrough-markup-rules-2026.json, idempotently per administration.
	 *
	 * Deduplication key is (ruleId, administrationId): re-running the repair
	 * step preserves operator edits per REQ-ERP-005. Lookup priority — customer
	 * + category > customer-only > global default — is enforced declaratively
	 * by Receipt/MileageEntry/PerDiem x-openregister-calculations.markupLookup;
	 * this seeder only loads the canonical RULE-001..RULE-004 fixtures.
	 *
	 * @param IOutput $output The output interface for progress reporting.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-06-14-expense-reimbursement-or-passthrough/tasks.md#task-19
	 */
	private function seedPassThroughMarkupRules(IOutput $output): void {
		$rules = $this->readSeedRows(
			output: $output,
			seed: ['file' => 'passthrough-markup-rules-2026.json', 'label' => 'PassThroughMarkupRule', 'key' => 'rules']
		);
		if ($rules === null) {
			return;
		}

		if (empty($rules) === true) {
			$output->info('Shillinq: PassThroughMarkupRule seed file contains no rules, skipping');
			return;
		}

		$this->seedAdministrationRecords(output: $output, records: ['schema' => 'PassThroughMarkupRule', 'keyField' => 'ruleId', 'rows' => $rules]);

	}//end seedPassThroughMarkupRules()

	/**
	 * Seed master-data rows of one schema under the configured administration; failures are reported, never thrown.
	 *
	 * @param IOutput                                                $output  The output interface for progress reporting.
	 * @param array{schema: string, keyField: string, rows: array<mixed>} $records The schema to seed (also its name in messages), the row field
	 *                                                                             that with administrationId is the deduplication key, and the seed
	 *                                                                             rows.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-06-14-expense-reimbursement-or-passthrough/tasks.md#task-18
	 */
	private function seedAdministrationRecords(IOutput $output, array $records): void {
		$schema = $records['schema'];
		try {
			$this->writeAdministrationRecords(output: $output, records: $records);
		} catch (\Throwable $e) {
			$output->warning('Shillinq: ' . $schema . ' seeding failed: ' . $e->getMessage());
			$this->logger->warning(
				'Shillinq: ' . $schema . ' seeding failed',
				['exception' => $e->getMessage()]
			);
		}//end try
	}//end seedAdministrationRecords()

	/**
	 * Save every row not yet seeded under the configured administration, then report the counts.
	 *
	 * @param IOutput                                                $output  The output interface for progress reporting.
	 * @param array{schema: string, keyField: string, rows: array<mixed>} $records The schema to seed (also its name in messages), the row field
	 *                                                                             that with administrationId is the deduplication key, and the seed
	 *                                                                             rows.
	 *
	 * @return void
	 *
	 * @throws \Throwable When OpenRegister lookups or saves fail.
	 *
	 * @spec openspec/changes/archive/2026-06-14-expense-reimbursement-or-passthrough/tasks.md#task-18
	 */
	private function writeAdministrationRecords(IOutput $output, array $records): void {
		['schema' => $schema, 'keyField' => $keyField, 'rows' => $rows] = $records;
		$objectService = $this->container->get('OCA\OpenRegister\Service\ObjectService');
		$where = ['objectService' => $objectService, 'registerSlug' => $this->settingsService->getRegisterSlug(), 'schema' => $schema];
		$settings = $this->settingsService->getSettings();
		$administrationId = ($settings['administration_id'] ?? '');
		$seeded = 0;
		$skipped = 0;

		if ($administrationId === '') {
			$output->info('Shillinq: ' . $schema . ' seed skipped (no default administration configured)');
			return;
		}

		foreach ($rows as $row) {
			$keyValue = ($row[$keyField] ?? null);
			if ($keyValue === null) {
				continue;
			}

			$existing = $this->findOneRecord(where: $where, filters: [$keyField => $keyValue, 'administrationId' => $administrationId]);

			if (empty($existing) === false) {
				$skipped++;
				continue;
			}

			$row['administrationId'] = $administrationId;
			$objectService->saveObject(
				object: $row,
				options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $where['registerSlug'], schema: $schema)),
				_rbac: false
			);
			$seeded++;
		}//end foreach

		$output->info(
			'Shillinq: ' . $schema . ' seeded: ' . $seeded . ' created, ' . $skipped . ' skipped (already exist).'
		);
	}//end writeAdministrationRecords()

	/**
	 * Import the RJ 270 statement-presentation manifests idempotently.
	 *
	 * Delegates to StatementManifestService::import(), which preserves
	 * operator edits across re-runs (REQ-FS-002). Non-fatal — a failure here
	 * logs a warning but does not abort the repair step.
	 *
	 * @param IOutput $output The output interface for progress reporting
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bookkeeping-financial-statements/spec.md (REQ-FS-002)
	 */
	private function importStatementManifests(IOutput $output): void {
		$output->info('Importing RJ 270 statement presentation manifests...');

		$result = $this->manifestService->import();

		if (($result['success'] ?? false) !== true) {
			$output->warning('Statement manifest import issue: ' . ($result['message'] ?? 'unknown error'));
			return;
		}

		$output->info(
			'Statement manifests imported: ' . ($result['imported'] ?? 0) . ' created, '
			. ($result['skipped'] ?? 0) . ' skipped (operator edits preserved).'
		);

	}//end importStatementManifests()

	/**
	 * Seed mandaat (signing-authority) templates for verplichtingenadministratie, idempotently.
	 *
	 * Calls SettingsService::seedMandateTemplates() with the configured
	 * administrationId. Requires a non-empty administrationId (C2); skips with a
	 * warning when unset. Idempotent: mandates matched by mandaatcode +
	 * administrationId are skipped, preserving operator edits per REQ-VPL-002.
	 *
	 * @param IOutput $output The output interface for progress reporting.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookkeeping-verplichtingenadministratie/tasks.md#task-2.2
	 */
	private function seedMandateTemplates(IOutput $output): void {
		$settings = $this->settingsService->getSettings();
		$administrationId = ($settings['administration_id'] ?? '');

		if ($administrationId === '') {
			$output->warning(
				'Shillinq: administration_id not configured — skipping mandaat template seed.'
			);
			return;
		}

		$output->info('Seeding mandaat templates...');
		$result = $this->settingsService->seedMandateTemplates(administrationId: $administrationId);

		if (($result['success'] ?? false) === true) {
			$output->info(
				'Mandate templates seeded: ' . ($result['seeded'] ?? 0) . ' created, ' . ($result['skipped'] ?? 0) . ' skipped.'
			);
		}

		if (($result['success'] ?? false) !== true) {
			$output->warning('Mandate templates seeding issue: ' . ($result['message'] ?? 'unknown error'));
		}

	}//end seedMandateTemplates()

	/**
	 * Seed the default Archiefwet retention policies, idempotently.
	 *
	 * The three organization-wide default policies (financial 5yr, tax 7yr,
	 * general 3yr) are imported via SettingsService and matched by slug so
	 * re-runs on upgrade do not duplicate or overwrite operator edits
	 * (REQ-RET-012). No administration_id is required — retention policies are
	 * organization-wide defaults.
	 *
	 * @param IOutput $output The output interface for progress reporting
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bookkeeping-archiefwet-retention/spec.md (Task 13)
	 */
	private function seedRetentionPolicies(IOutput $output): void {
		$output->info('Seeding default retention policies...');

		$result = $this->settingsService->seedRetentionPolicies();

		if (($result['success'] ?? false) === true) {
			$seeded = ($result['seeded'] ?? 0);
			$skipped = ($result['skipped'] ?? 0);
			$output->info(
				'Retention policies seeded: ' . $seeded . ' created, ' . $skipped . ' skipped (already exist).'
			);
		}

		if (($result['success'] ?? false) !== true) {
			$message = ($result['message'] ?? 'unknown error');
			$output->warning('Retention policy seeding issue: ' . $message);
		}

	}//end seedRetentionPolicies()

	/**
	 * Import the RJ 270 statement presentation manifests, idempotently.
	 *
	 * Calls SettingsService::seedStatementManifests() which imports the balance
	 * sheet, P&L, and cash-flow presentation manifests into app config and skips
	 * any manifest the operator has already customised per REQ-FS-002.
	 *
	 * @param IOutput $output The output interface for progress reporting.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bookkeeping-financial-statements/spec.md
	 */
	private function seedStatementManifests(IOutput $output): void {
		$output->info('Importing RJ 270 statement presentation manifests...');

		$result = $this->settingsService->seedStatementManifests();

		if (($result['success'] ?? false) === true) {
			$output->info(
				'Statement manifests imported: ' . ($result['imported'] ?? 0) . ' imported, '
				. ($result['skipped'] ?? 0) . ' skipped (already present).'
			);
		}

		if (($result['success'] ?? false) !== true) {
			$output->warning('Statement manifest import issue: ' . ($result['message'] ?? 'unknown error'));
		}

	}//end seedStatementManifests()

	/**
	 * Seed WMO (Wet Markt en Overheid) example commercial activities,
	 * ABBs and IKP records idempotently per administration (REQ-WMO-001 /
	 * REQ-WMO-002 / REQ-WMO-005).
	 *
	 * Calls SettingsService::seedWmoCommercialActivities() which iterates
	 * the four seed files under `lib/Settings/seeds/commercial-activities/`
	 * and dedupes on natural keys (code / kenmerk / (activity, periode))
	 * stamped with the configured administrationId. Records ship in paused /
	 * concept / voorlopig lifecycle states so the seed never contaminates
	 * live reporting. Skipped when administration_id is not configured (C2).
	 *
	 * @param IOutput $output The output interface for progress reporting.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookkeeping-market-government-separation/tasks.md#p1-17
	 * @spec openspec/changes/archive/2026-06-14-bookkeeping-market-government-separation/tasks.md#p1-18
	 */
	private function seedWmoCommercialActivities(IOutput $output): void {
		$settings = $this->settingsService->getSettings();
		$administrationId = ($settings['administration_id'] ?? '');

		if ($administrationId === '') {
			$output->info('Shillinq: WMO commercial activity seed skipped (no default administration configured)');
			return;
		}

		$output->info('Seeding WMO commercial activities, ABBs and IKP records...');
		$result = $this->settingsService->seedWmoCommercialActivities(administrationId: $administrationId);

		if (($result['success'] ?? false) === true) {
			$output->info(
				'WMO commercial activities seeded: '
				. ($result['seeded'] ?? 0) . ' created, ' . ($result['skipped'] ?? 0) . ' skipped.'
			);
			return;
		}

		$output->warning('WMO seeding issue: ' . ($result['message'] ?? 'unknown error'));

	}//end seedWmoCommercialActivities()

	/**
	 * Seed NL-taxonomie SBR/XBRL mapping templates idempotently
	 * (REQ-SBR-005, REQ-SBR-006).
	 *
	 * Iterates every file under `lib/Settings/seeds/sbr-mappings/` and seeds
	 * the contained mapping template as an OpenRegister `Mapping` record
	 * (consumed by `XbrlInstance.mappingId`). Deduplication key is the
	 * mapping slug `(entryPoint, taxonomyVersion)`; if a Mapping with the
	 * same `reference` (or `slug`) already exists in the OR MappingMapper,
	 * the seed is skipped — operator edits to the line→concept records
	 * persist across repair re-runs.
	 *
	 * The MappingMapper consumption is wrapped in a defensive Throwable
	 * catch: when the OR `MappingMapper` service is not available
	 * (OpenRegister disabled / pre-install), the seed degrades to a
	 * warning instead of fatal — same shape as the surrounding seed
	 * methods.
	 *
	 * @param IOutput $output The output interface for progress reporting.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-06-14-add-shillinq-sbr-xbrl-reporting/tasks.md#task-8
	 */
	private function seedSbrMappings(IOutput $output): void {
		$files = $this->sbrMappingSeedFiles(output: $output);
		if ($files === null) {
			return;
		}

		try {
			// OR MappingMapper is the canonical surface for Mapping CRUD;
			// it carries the findByRef() dedupe path REQ-SBR-006 expects.
			$mappingMapper = $this->container->get('OCA\OpenRegister\Db\MappingMapper');
		} catch (\Throwable $e) {
			$output->warning(
				'Shillinq: OpenRegister MappingMapper not available, skipping SBR/XBRL mapping seed ('
				. $e->getMessage() . ')'
			);
			return;
		}

		$counts = ['seeded' => 0, 'skipped' => 0, 'failed' => 0];

		foreach ($files as $file) {
			$mapping = $this->readSbrMappingSeed(output: $output, file: $file);
			if ($mapping === null) {
				$counts['failed']++;
				continue;
			}

			$outcome = $this->importSbrMapping(output: $output, seed: ['mapper' => $mappingMapper, 'file' => $file, 'mapping' => $mapping]);
			$counts[$outcome]++;
		}

		$output->info(
			'Shillinq: SBR/XBRL mappings seeded: ' . $counts['seeded'] . ' created, ' . $counts['skipped']
			. ' skipped (already exist), ' . $counts['failed'] . ' failed.'
		);

	}//end seedSbrMappings()

	/**
	 * The SBR/XBRL mapping seed files, or null (reported) when the seed dir is absent or empty.
	 *
	 * @param IOutput $output The output interface for progress reporting.
	 *
	 * @return array<int,string>|null The seed file paths.
	 *
	 * @spec openspec/changes/archive/2026-06-14-add-shillinq-sbr-xbrl-reporting/tasks.md#task-8
	 */
	private function sbrMappingSeedFiles(IOutput $output): array|null {
		$seedDir = __DIR__ . '/../Settings/seeds/sbr-mappings';
		if (is_dir($seedDir) === false) {
			$output->info('Shillinq: SBR/XBRL mapping seed dir not present, skipping');
			return null;
		}

		$files = glob($seedDir . '/*.json');
		if ($files === false || empty($files) === true) {
			$output->info('Shillinq: SBR/XBRL mapping seed dir empty, skipping');
			return null;
		}

		return $files;
	}//end sbrMappingSeedFiles()

	/**
	 * Read one SBR mapping seed file and return its `mapping` block, or null (reported) when unusable.
	 *
	 * @param IOutput $output The output interface for progress reporting.
	 * @param string  $file   The seed file path.
	 *
	 * @return array<string,mixed>|null The mapping block.
	 *
	 * @spec openspec/changes/archive/2026-06-14-add-shillinq-sbr-xbrl-reporting/tasks.md#task-8
	 */
	private function readSbrMappingSeed(IOutput $output, string $file): array|null {
		$content = file_get_contents($file);
		if ($content === false) {
			$output->warning('Shillinq: failed to read SBR mapping seed ' . basename($file));
			return null;
		}

		$data = json_decode($content, true);
		if (json_last_error() !== JSON_ERROR_NONE) {
			$output->warning(
				'Shillinq: failed to parse SBR mapping seed ' . basename($file) . ': ' . json_last_error_msg()
			);
			return null;
		}

		$mapping = ($data['mapping'] ?? null);
		if (is_array($mapping) === false) {
			$output->warning('Shillinq: SBR mapping seed ' . basename($file) . ' has no `mapping` block, skipping');
			return null;
		}

		return $mapping;
	}//end readSbrMappingSeed()

	/**
	 * Create one SBR mapping through the MappingMapper unless its slug already exists.
	 *
	 * @param IOutput                                                       $output The output interface for progress reporting.
	 * @param array{mapper: mixed, file: string, mapping: array<string,mixed>} $seed OpenRegister's MappingMapper, the seed file path (for messages)
	 *                                                                               and the seed file's `mapping` block.
	 *
	 * @return string One of `seeded`, `skipped` or `failed`.
	 *
	 * @spec openspec/changes/archive/2026-06-14-add-shillinq-sbr-xbrl-reporting/tasks.md#task-8
	 */
	private function importSbrMapping(IOutput $output, array $seed): string {
		$slug = ($seed['mapping']['slug'] ?? null);
		if ($slug === null || $slug === '') {
			$output->warning('Shillinq: SBR mapping seed ' . basename($seed['file']) . ' has no slug, skipping');
			return 'failed';
		}

		try {
			// Dedupe on the slug/reference — operator-edited mappings persist.
			$existing = $seed['mapper']->findByRef($slug);
			if (empty($existing) === false) {
				return 'skipped';
			}

			$seed['mapper']->createFromArray(
				[
					'reference' => $slug,
					'name' => ($seed['mapping']['name'] ?? $slug),
					'description' => 'SBR/XBRL line→concept mapping seeded by '
						. 'add-shillinq-sbr-xbrl-reporting for entry point '
						. ($seed['mapping']['entryPoint'] ?? 'unknown') . ' taxonomy '
						. ($seed['mapping']['taxonomyVersion'] ?? 'unknown') . '.',
					'mapping' => ($seed['mapping']['records'] ?? []),
				]
			);
			return 'seeded';
		} catch (\Throwable $e) {
			$output->warning(
				'Shillinq: SBR mapping seed ' . basename($seed['file']) . ' import failed: ' . $e->getMessage()
			);
			$this->logger->warning(
				'Shillinq: SBR mapping seed import failed',
				[
					'file' => basename($seed['file']),
					'exception' => $e->getMessage(),
				]
			);
			return 'failed';
		}//end try
	}//end importSbrMapping()

	/**
	 * Seed FixedAsset + DepreciationSchedule demo records idempotently
	 * for `bookkeeping-fixed-assets-depreciation` Task 15 (REQ-FA-001..010).
	 *
	 * Calls SettingsService::seedFixedAssetsDemo() which imports four
	 * realistic Dutch SMB scenarios from
	 * `lib/Settings/seeds/fixed-assets-demo.json` (company vehicle, office
	 * building, computer equipment, retired asset) and their 2026
	 * DepreciationSchedule records. Skipped when administration_id is not
	 * configured (C2 — prevents "default" contamination of real tenant data).
	 *
	 * @param IOutput $output The output interface for progress reporting.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookkeeping-fixed-assets-depreciation/tasks.md#task-15
	 */
	private function seedFixedAssetsDemo(IOutput $output): void {
		$settings = $this->settingsService->getSettings();
		$administrationId = ($settings['administration_id'] ?? '');

		if ($administrationId === '') {
			$output->info('Shillinq: FixedAssets demo seed skipped (no default administration configured)');
			return;
		}

		$output->info('Seeding FixedAsset + DepreciationSchedule demo records...');
		$result = $this->settingsService->seedFixedAssetsDemo(administrationId: $administrationId);

		if (($result['success'] ?? false) === true) {
			$output->info(
				'FixedAsset demo seeded: '
				. ($result['seededAssets'] ?? 0) . ' assets created, ' . ($result['skippedAssets'] ?? 0) . ' skipped; '
				. ($result['seededSchedules'] ?? 0) . ' schedules created, ' . ($result['skippedSchedules'] ?? 0) . ' skipped.'
			);
			return;
		}

		$output->warning('FixedAssets demo seeding issue: ' . ($result['message'] ?? 'unknown error'));

	}//end seedFixedAssetsDemo()
}//end class
