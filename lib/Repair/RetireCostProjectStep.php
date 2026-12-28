<?php

/**
 * Shillinq RetireCostProjectStep Repair Step
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Idempotent, fail-safe migration that converts every existing `CostProject`
 * object into a project-flavoured `AnalyticalDimension` (dimensionType=project)
 * per REQ-RCP-005 from change `retire-cost-project`.
 *
 * ## Field mapping (CostProject → AnalyticalDimension)
 *
 *   projectNumber          → projectNumber  + minted code = "CP-<projectNumber>"
 *   name                   → name
 *   description            → description
 *   startDate              → startDate
 *   endDate                → endDate
 *   totalBudget            → totalBudget
 *   totalEstimatedCosts    → totalEstimatedCosts
 *   costsIncurredToDate    → *dropped* (re-derived from GL as spentToDate)
 *   administrationId       → administrationId
 *   organizationId         → organizationId
 *   costCenterCode         → parentCode   (migrated project nests under its dept)
 *   lifecycleState:
 *       draft|active|on-hold → active
 *       closed|archived      → archived
 *   —                      → dimensionType = "project"
 *   —                      → externalProjectRef = null (operator links later)
 *   —                      → migratedFrom = <CostProject id>  (idempotency marker)
 *
 * ## Guarantees
 *
 *   1. Idempotent: skips any CostProject whose id already appears as a
 *      `migratedFrom` marker on an existing AnalyticalDimension row.
 *      Re-runs are no-ops.
 *
 *   2. Fail-safe: a CostProject that cannot be mapped (missing required field,
 *      irrecoverable code collision) is logged and LEFT IN PLACE — never
 *      deleted. The step deletes NO objects; source removal is a later
 *      operator-confirmed step.
 *
 *   3. Collision-safe: `code` is namespaced "CP-<projectNumber>". On collision
 *      the step appends "-N" (N=2,3,…) suffixes until a free slot is found
 *      (max 99 attempts). Collision is reported; never silently overwritten.
 *
 *   4. Fail-soft outer guard: a top-level \Throwable catch prevents this step
 *      from blocking the Nextcloud upgrade path.
 *
 * Runs on `occ maintenance:repair` and on `occ app:enable shillinq`
 * (registered in `appinfo/info.xml` repair-steps, after UnifyAnalyticalDimensions).
 *
 * @category Repair
 * @package  OCA\Shillinq\Repair
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-06-14-retire-cost-project/tasks.md#phase-4
 * @spec openspec/changes/archive/2026-06-14-retire-cost-project/specs/retire-cost-project/spec.md (REQ-RCP-005)
 */

declare(strict_types=1);

namespace OCA\Shillinq\Repair;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Shillinq\Kernel\Contracts\RegisterLocationInterface;
use OCA\Shillinq\Kernel\Support\ReadsSourceRowsInBatches;
use OCA\Shillinq\Repair\Support\RunsUnderSystemIdentity;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Repair step that migrates CostProject objects into project-flavoured
 * AnalyticalDimension rows (dimensionType=project). Idempotent,
 * fail-safe, collision-safe, never deletes source records.
 *
 * @spec openspec/changes/archive/2026-06-14-retire-cost-project/tasks.md#phase-4
 */
class RetireCostProjectStep implements IRepairStep {
	use ReadsSourceRowsInBatches;
	use RunsUnderSystemIdentity;

	/**
	 * Maximum suffix attempts when a minted code collides.
	 *
	 * @var int
	 */
	private const MAX_COLLISION_ATTEMPTS = 99;

	/**
	 * Constructor.
	 *
	 * @param RegisterLocationInterface $registerLocation Where the register lives (slug + OpenRegister availability).
	 * @param LoggerInterface $logger Logger.
	 * @param ContainerInterface $container DI container (lazy OR ObjectService resolution).
	 */
	public function __construct(
		private RegisterLocationInterface $registerLocation,
		private LoggerInterface $logger,
		private ContainerInterface $container,
	) {
	}//end __construct()

	/**
	 * The repair-step display name shown in occ maintenance:repair output.
	 *
	 * @return string The display name.
	 *
	 * @spec openspec/changes/archive/2026-06-14-retire-cost-project/tasks.md#phase-4
	 */
	public function getName(): string {
		return 'Shillinq: retire CostProject — convert to project-flavoured AnalyticalDimension (dimensionType=project)';
	}//end getName()

	/**
	 * Run the migration. Idempotent and fail-safe.
	 *
	 * @param IOutput $output The repair-step output (progress + warnings).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-06-14-retire-cost-project/specs/retire-cost-project/spec.md (REQ-RCP-005)
	 *
	 * @SuppressWarnings(PHPMD.CyclomaticComplexity)
	 */
	public function run(IOutput $output): void {
		// Under a system identity: an upgrade has no session, and OpenRegister
		// refuses every write for 'Anonymous'. Without it this retirement moves
		// nothing and says so only in a warning, which does not fail an upgrade.
		$this->withSystemIdentity(
			objectService: $this->resolveObjectServiceForIdentity(),
			work: function () use ($output): void {
				$this->runInner(output: $output);
			}
		);
	}//end run()

	/**
	 * OpenRegister's ObjectService, or null when it cannot be resolved.
	 *
	 * Null is not fatal: the work then runs without a system identity, exactly
	 * as it did before this wrapper existed.
	 *
	 * @return object|null The service.
	 *
	 * @spec openspec/specs/app-administration/spec.md
	 */
	private function resolveObjectServiceForIdentity(): ?object {
		try {
			return $this->container->get('OCA\OpenRegister\Service\ObjectService');
		} catch (\Throwable $e) {
			return null;
		}
	}//end resolveObjectServiceForIdentity()

	/**
	 * The retirement itself.
	 *
	 * @param IOutput $output The repair-step output.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/app-administration/spec.md
	 */
	private function runInner(IOutput $output): void {
		try {
			$objectService = $this->container->get('OCA\OpenRegister\Service\ObjectService');
			$registerSlug = $this->registerLocation->getRegisterSlug();

			$output->info('Shillinq: RetireCostProjectStep — scanning CostProject objects …');

			$result = $this->migrateCostProjects(
				run: ['objectService' => $objectService, 'registerSlug' => $registerSlug, 'output' => $output]
			);

			$output->info(
				'Shillinq: RetireCostProjectStep complete — '
				. $result['migrated'] . ' migrated, '
				. $result['skipped'] . ' skipped (already migrated), '
				. $result['failed'] . ' failed (left in place, see log).'
			);
		} catch (\Throwable $e) {
			// Fail-soft: migration failure MUST NOT block the NC upgrade.
			$output->warning('Shillinq: RetireCostProjectStep failed: ' . $e->getMessage());
			$this->logger->warning(
				'Shillinq: RetireCostProjectStep outer failure',
				['exception' => $e->getMessage(), 'trace' => $e->getTraceAsString()]
			);
		}//end try

	}//end runInner()

	/**
	 * Iterate over all CostProject objects and convert each to a
	 * project-flavoured AnalyticalDimension. Returns migration counts.
	 *
	 * @param array{objectService: object, registerSlug: string, output: IOutput} $run The OR ObjectService, the shillinq register slug and the
	 *                                                                                 repair output.
	 *
	 * @return array{migrated: int, skipped: int, failed: int}
	 *
	 * @SuppressWarnings(PHPMD.CyclomaticComplexity)
	 */
	private function migrateCostProjects(array $run): array {
		$counts = ['migrated' => 0, 'skipped' => 0, 'failed' => 0];

		try {
			$costProjects = $this->readAllRows(objectService: $run['objectService'], registerSlug: $run['registerSlug'], schema: 'CostProject');
		} catch (\Throwable $e) {
			$run['output']->info('Shillinq: RetireCostProjectStep — no CostProject schema or no records found (' . $e->getMessage() . '); skipping.');
			return ['migrated' => 0, 'skipped' => 0, 'failed' => 0];
		}

		if ($costProjects === []) {
			$run['output']->info('Shillinq: RetireCostProjectStep — no CostProject records found; nothing to migrate.');
			return ['migrated' => 0, 'skipped' => 0, 'failed' => 0];
		}

		foreach ($costProjects as $costProject) {
			$arr = $this->rowPayload(row: $costProject);
			$outcome = $this->migrateCostProjectRow(run: $run, arr: $arr);
			$counts[$outcome]++;
		}

		return $counts;
	}//end migrateCostProjects()

	/**
	 * Migrate one CostProject row, failing soft on any per-record error.
	 *
	 * @param array{objectService: object, registerSlug: string, output: IOutput} $run The OR ObjectService, the shillinq register slug and the
	 *                                                                                 repair output.
	 * @param array<string,mixed> $arr The CostProject row.
	 *
	 * @return string One of 'migrated', 'skipped', 'failed'.
	 */
	private function migrateCostProjectRow(array $run, array $arr): string {
		$id = (string)($arr['id'] ?? ($arr['uuid'] ?? ''));

		if ($id === '') {
			$run['output']->warning('Shillinq: RetireCostProjectStep — CostProject record has no id; skipping.');
			return 'failed';
		}

		try {
			return $this->migrateCostProjectRecord(run: $run, arr: $arr);
		} catch (\Throwable $e) {
			// Per-record failure is soft — log and continue.
			$run['output']->warning(
				'Shillinq: RetireCostProjectStep — failed to migrate CostProject id=' . $id . ': ' . $e->getMessage()
			);
			$this->logger->warning(
				'Shillinq: RetireCostProjectStep — migration failed for CostProject id=' . $id,
				['exception' => $e->getMessage()]
			);
			return 'failed';
		}//end try
	}//end migrateCostProjectRow()

	/**
	 * Convert one CostProject row (with an id) into an AnalyticalDimension.
	 *
	 * @param array{objectService: object, registerSlug: string, output: IOutput} $run The OR ObjectService, the shillinq register slug and the
	 *                                                                                 repair output.
	 * @param array<string,mixed> $arr The CostProject row.
	 *
	 * @return string One of 'migrated', 'skipped', 'failed'.
	 */
	private function migrateCostProjectRecord(array $run, array $arr): string {
		$output = $run['output'];
		$id = (string)($arr['id'] ?? ($arr['uuid'] ?? ''));

		// Idempotency check: skip if already migrated.
		if ($this->isAlreadyMigrated(run: $run, costProjectId: $id) === true) {
			return 'skipped';
		}

		$projectNumber = (string)($arr['projectNumber'] ?? '');
		if ($projectNumber === '') {
			$output->warning(
				'Shillinq: RetireCostProjectStep — CostProject id=' . $id . ' has no projectNumber; cannot mint code; skipping (left in place).'
			);
			return 'failed';
		}

		// Mint a namespaced code; disambiguate on collision.
		$code = $this->mintCode(run: $run, projectNumber: $projectNumber);

		if ($code === null) {
			$output->warning(
				'Shillinq: RetireCostProjectStep — CostProject id=' . $id . ' projectNumber=' . $projectNumber
				. ': irrecoverable code collision after ' . self::MAX_COLLISION_ATTEMPTS . ' attempts; skipping (left in place).'
			);
			return 'failed';
		}

		$dimension = $this->buildDimensionRecord(source: $arr, code: $code);

		$run['objectService']->saveObject(
			object: $dimension,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $run['registerSlug'], schema: 'AnalyticalDimension')),
			_rbac: false,
			_multitenancy: false
		);

		return 'migrated';
	}//end migrateCostProjectRecord()

	/**
	 * Check whether a CostProject has already been migrated by looking for
	 * an AnalyticalDimension carrying `migratedFrom = <costProjectId>`.
	 *
	 * @param array{objectService: object, registerSlug: string, output: IOutput} $run The OR ObjectService, the shillinq register slug and the
	 *                                                                                 repair output.
	 * @param string $costProjectId The source CostProject id.
	 *
	 * @return bool True if already migrated (skip); false if not yet migrated.
	 */
	private function isAlreadyMigrated(array $run, string $costProjectId): bool {
		try {
			$existing = $run['objectService']
				->setRegister($run['registerSlug'])
				->setSchema('AnalyticalDimension')
				->findAll(
					[
						'filters' => ['migratedFrom' => $costProjectId],
						'limit' => 1,
					]
				);

			return is_array($existing) === true && count($existing) > 0;
		} catch (\Throwable) {
			// On lookup error, conservatively assume not-yet-migrated so the
			// record is attempted (the subsequent saveObject will also fail
			// safely if there is a real OR issue).
			return false;
		}

	}//end isAlreadyMigrated()

	/**
	 * Mint a namespaced AnalyticalDimension code "CP-<projectNumber>",
	 * appending "-N" on collision until a free slot is found.
	 *
	 * Returns null if no free slot is found within MAX_COLLISION_ATTEMPTS.
	 *
	 * @param array{objectService: object, registerSlug: string, output: IOutput} $run The OR ObjectService, the shillinq register slug and the
	 *                                                                                 repair output.
	 * @param string $projectNumber The source CostProject.projectNumber.
	 *
	 * @return string|null Free code, or null if all attempts exhausted.
	 */
	private function mintCode(array $run, string $projectNumber): ?string {
		// AnalyticalDimension.code must match ^[a-z][a-z0-9-]*$, so the minted code
		// must be lower-case and hyphen-normalised — a raw "CP-<projectNumber>"
		// (upper-case prefix / mixed-case number) never validates. The 'cp-' prefix
		// guarantees a leading letter. Exposed by #382 live e2e once the step
		// actually read real rows.
		$slug = strtolower($projectNumber);
		$slug = preg_replace('/[^a-z0-9-]+/', '-', $slug) ?? '';
		$slug = trim($slug, '-');
		$baseCode = 'cp-' . $slug;
		$candidate = $baseCode;

		for ($attempt = 2; $attempt <= self::MAX_COLLISION_ATTEMPTS + 1; $attempt++) {
			if ($this->codeExists(run: $run, code: $candidate) === false) {
				if ($candidate !== $baseCode) {
					$run['output']->info(
						'Shillinq: RetireCostProjectStep — code collision on "' . $baseCode . '" resolved to "' . $candidate . '".'
					);
				}

				return $candidate;
			}

			$candidate = $baseCode . '-' . $attempt;
		}

		return null;
	}//end mintCode()

	/**
	 * Check whether an AnalyticalDimension with the given code already exists.
	 *
	 * @param array{objectService: object, registerSlug: string, output: IOutput} $run The OR ObjectService, the shillinq register slug and the
	 *                                                                                 repair output.
	 * @param string $code The candidate code to test.
	 *
	 * @return bool True if the code is taken; false if free.
	 */
	private function codeExists(array $run, string $code): bool {
		try {
			$existing = $run['objectService']
				->setRegister($run['registerSlug'])
				->setSchema('AnalyticalDimension')
				->findAll(
					[
						'filters' => ['code' => $code],
						'limit' => 1,
					]
				);

			return is_array($existing) === true && count($existing) > 0;
		} catch (\Throwable) {
			// On lookup error, assume the code might exist (conservative) to
			// avoid accidental overwrites.
			return true;
		}

	}//end codeExists()

	/**
	 * Build an AnalyticalDimension record from a CostProject source array,
	 * applying the field mapping table from REQ-RCP-005.
	 *
	 * @param array<string,mixed> $source The CostProject object as an array; its id is the idempotency marker.
	 * @param string $code The minted AnalyticalDimension code.
	 *
	 * @return array<string,mixed> The AnalyticalDimension record to save.
	 *
	 * @spec openspec/changes/archive/2026-06-14-retire-cost-project/specs/retire-cost-project/spec.md (REQ-RCP-005)
	 */
	private function buildDimensionRecord(array $source, string $code): array {
		$record = [
			'dimensionType' => 'project',
			'code' => $code,
			'name' => (string)($source['name'] ?? $code),
			// AnalyticalDimension requires dataType; a migrated project dimension is
			// a categorical code, so it is a 'string' dimension. Omitting this made
			// every migration fail validation once the step actually read rows
			// (the limit=>0 dead-read had hidden it — #382 live e2e).
			'dataType' => 'string',
			'administrationId' => (string)($source['administrationId'] ?? ''),
			'lifecycleState' => $this->mapLifecycleState(costProjectState: (string)($source['lifecycleState'] ?? 'active')),
			'migratedFrom' => (string)($source['id'] ?? ($source['uuid'] ?? '')),
			'externalProjectRef' => null,
		];

		$record = $this->copyOptionalScalarFields(record: $record, source: $source);
		$record = $this->copyBudgetFields(record: $record, source: $source);
		$record = $this->copyDateFields(record: $record, source: $source);

		// CostCenterCode → parentCode (migrated project nests under its department).
		$costCenterCode = ($source['costCenterCode'] ?? null);
		if ($costCenterCode !== null && $costCenterCode !== '') {
			$record['parentCode'] = (string)$costCenterCode;
		}

		// CostsIncurredToDate is intentionally NOT copied — it is a GL-derived
		// read-time aggregation (spentToDate) on AnalyticalDimension and must
		// not be stored as a stale integer.
		return $record;
	}//end buildDimensionRecord()

	/**
	 * Copy scalar optional fields when present.
	 *
	 * @param array<string,mixed> $record The AnalyticalDimension record.
	 * @param array<string,mixed> $source The CostProject object as an array.
	 *
	 * @return array<string,mixed> The record with the fields copied.
	 */
	private function copyOptionalScalarFields(array $record, array $source): array {
		$optionalFields = [
			'description',
			'projectNumber',
			'organizationId',
		];
		foreach ($optionalFields as $field) {
			if (isset($source[$field]) === true && $source[$field] !== '') {
				$record[$field] = $source[$field];
			}
		}

		return $record;
	}//end copyOptionalScalarFields()

	/**
	 * Copy integer budget fields when positive.
	 *
	 * @param array<string,mixed> $record The AnalyticalDimension record.
	 * @param array<string,mixed> $source The CostProject object as an array.
	 *
	 * @return array<string,mixed> The record with the fields copied.
	 */
	private function copyBudgetFields(array $record, array $source): array {
		foreach (['totalBudget', 'totalEstimatedCosts'] as $field) {
			if (isset($source[$field]) === true) {
				$record[$field] = (int)$source[$field];
			}
		}

		return $record;
	}//end copyBudgetFields()

	/**
	 * Copy date fields when non-empty.
	 *
	 * @param array<string,mixed> $record The AnalyticalDimension record.
	 * @param array<string,mixed> $source The CostProject object as an array.
	 *
	 * @return array<string,mixed> The record with the fields copied.
	 */
	private function copyDateFields(array $record, array $source): array {
		foreach (['startDate', 'endDate'] as $field) {
			if (isset($source[$field]) === true && $source[$field] !== '') {
				$record[$field] = (string)$source[$field];
			}
		}

		return $record;
	}//end copyDateFields()

	/**
	 * Map a CostProject lifecycleState to the AnalyticalDimension lifecycle.
	 *
	 *   Draft | active | on-hold → active
	 *   closed | archived        → archived
	 *
	 * @param string $costProjectState The source CostProject.lifecycleState.
	 *
	 * @return string The target AnalyticalDimension.lifecycleState.
	 *
	 * @spec openspec/changes/archive/2026-06-14-retire-cost-project/specs/retire-cost-project/spec.md (REQ-RCP-005)
	 */
	private function mapLifecycleState(string $costProjectState): string {
		return match ($costProjectState) {
			'closed', 'archived' => 'archived',
			default => 'active',
		};

	}//end mapLifecycleState()
}//end class
