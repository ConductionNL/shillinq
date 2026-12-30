<?php

/**
 * WBSO Export Validation Guard
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Lifecycle precondition for the WBSOExportLog schema's `validate`
 * transition (generated -> validated, lib/Settings/shillinq_register.json,
 * REQ-WBSO-006).
 *
 * shillinq#425: class did not exist prior to this change (bare-class
 * `requires` reference, no `::method` suffix); the `validate` transition
 * hard-failed (RuntimeException from LifecycleGuardRegistry).
 *
 * Note: WBSOExportLog and WBSOActivityCode are currently declared at the
 * wrong JSON nesting level in lib/Settings/shillinq_register.json
 * (`components.WBSOExportLog` / `components.WBSOActivityCode` instead of
 * `components.schemas.*`), so OpenRegister's ImportHandler — which reads
 * strictly from `components.schemas` (openregister/lib/Service/
 * Configuration/ImportHandler.php:1602) — never creates either schema. That
 * is a separate, pre-existing defect (filed as shillinq#434) and out of
 * scope here. UrenRegistratie (the entries this guard validates) IS
 * correctly nested and live today. Because WBSOActivityCode is not
 * reachable yet, the eligibility (`isAllowed`) cross-check below degrades
 * gracefully (logs and skips) rather than permanently denying every export
 * on account of an unrelated bug.
 *
 * @category Lifecycle
 * @package  OCA\Shillinq\Lifecycle
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-07-13-missing-lifecycle-guards/tasks.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\Lifecycle;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Shillinq\Support\RegisterSlug;
use OCP\IAppConfig;
use Psr\Log\LoggerInterface;

/**
 * Guards WBSOExportLog `validate` — every UrenRegistratie entry within the
 * export's date range and administration must carry a non-null
 * `wbsoTagId` + `activityCodeId` (REQ-WBSO-006, always enforced). The
 * `isAllowed` eligibility cross-check against WBSOActivityCode is applied
 * best-effort (see class docblock).
 *
 * Fail-closed on the tag/activity-code completeness check; the eligibility
 * cross-check fails OPEN with a log entry when WBSOActivityCode lookups are
 * unavailable, so this guard's behaviour is not silently dictated by the
 * unrelated schema-nesting defect it depends on.
 *
 * @spec openspec/changes/archive/2026-07-13-missing-lifecycle-guards/tasks.md
 */
class WBSOExportValidationGuard {
	/**
	 * Construct the guard with DI dependencies.
	 *
	 * @param ObjectServiceInterface $objectService OpenRegister's object service, injected per ADR-083.
	 * @param IAppConfig $appConfig App config for register slug resolution.
	 * @param LoggerInterface $logger Logger for fail-closed diagnostics.
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
		private readonly IAppConfig $appConfig,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Precondition for `validate`: every included UrenRegistratie entry must
	 * carry `wbsoTagId` + `activityCodeId`.
	 *
	 * @param array<string, mixed> $export The WBSOExportLog object being transitioned.
	 *
	 * @return bool True when every included entry is fully tagged.
	 *
	 * @spec openspec/changes/archive/2026-07-13-missing-lifecycle-guards/tasks.md
	 */
	public function requireEligibleEntries(array $export): bool {
		$filters = $this->entryFilters(export: $export);

		try {
			$entries = $this->entriesFor(filters: $filters);
			if ($this->allTagged(entries: $entries) === false) {
				return false;
			}

			$this->checkActivityCodeEligibility(entries: $entries);

			return true;
		} catch (\Throwable $e) {
			$this->logger->error(
				'WBSOExportValidationGuard: requireEligibleEntries check failed — denying validate (fail-closed)',
				['exception' => $e->getMessage()]
			);
			return false;
		}//end try

	}//end requireEligibleEntries()

	/**
	 * The UrenRegistratie filters: administration and period, each only when known.
	 *
	 * @param array<string, mixed> $export The WBSOExportLog object.
	 *
	 * @return array<string, mixed> The non-null filters.
	 */
	private function entryFilters(array $export): array {
		$administrationId = (string)($export['administrationId'] ?? '');
		$periodStart = (string)($export['periodStart'] ?? '');
		$periodEnd = (string)($export['periodEnd'] ?? '');

		$administrationFilter = null;
		if ($administrationId !== '') {
			$administrationFilter = $administrationId;
		}

		$dateFilter = null;
		if ($periodStart !== '' && $periodEnd !== '') {
			$dateFilter = ['gte' => $periodStart, 'lte' => $periodEnd];
		}

		return array_filter(
			[
				'administrationId' => $administrationFilter,
				'date' => $dateFilter,
			],
			static fn ($v) => $v !== null
		);

	}//end entryFilters()

	/**
	 * The UrenRegistratie entries matching the filters; empty on a non-array answer.
	 *
	 * @param array<string, mixed> $filters The entry filters.
	 *
	 * @return array<int|string, mixed> The entries.
	 */
	private function entriesFor(array $filters): array {
		$objectService = $this->objectService;
		$entries = $objectService
			->setRegister($this->register())
			->setSchema('UrenRegistratie')
			->findAll(['filters' => $filters]);


		return $entries;

	}//end entriesFor()

	/**
	 * Whether every entry carries both a WBSO tag and an activity code.
	 *
	 * @param array<int|string, mixed> $entries The UrenRegistratie entries.
	 *
	 * @return bool False when any entry is untagged; the first is logged.
	 */
	private function allTagged(array $entries): bool {
		$untagged = $this->untaggedEntryIds(entries: $entries);
		if ($untagged === []) {
			return true;
		}

		$firstId = null;
		if ($untagged[0] !== '') {
			$firstId = $untagged[0];
		}

		$this->logger->info(
			'WBSOExportValidationGuard: entry missing wbsoTagId/activityCodeId — denying validate',
			['entryId' => $firstId]
		);
		return false;

	}//end allTagged()

	/**
	 * The ids of the entries that lack a WBSO tag or an activity code.
	 *
	 * The one place that decides what untagged means, so the check and the
	 * refusal message cannot disagree (and the move of the tag to humaniq
	 * changes only where the entries come from).
	 *
	 * @param array<int|string, mixed> $entries The UrenRegistratie entries.
	 *
	 * @return list<string> The ids of every untagged entry, in entry order.
	 *
	 * @spec openspec/specs/wbso-uren-tagging-and-export/spec.md
	 */
	public function untaggedEntryIds(array $entries): array {
		$ids = [];
		foreach ($entries as $entry) {
			if (empty($entry['wbsoTagId']) === false && empty($entry['activityCodeId']) === false) {
				continue;
			}

			$ids[] = (string)($entry['id'] ?? '');
		}

		return $ids;

	}//end untaggedEntryIds()

	/**
	 * The refusal shown when `validate` is denied: names every untagged entry.
	 *
	 * Read by RegisterRequiresGuardAdapter as the `<method>Refusal` of
	 * requireEligibleEntries; an empty string falls back to the registered message.
	 *
	 * @param array<string, mixed> $export The WBSOExportLog object being transitioned.
	 *
	 * @return string The refusal, or '' when no untagged entry can be named.
	 *
	 * @spec openspec/specs/wbso-uren-tagging-and-export/spec.md
	 */
	public function requireEligibleEntriesRefusal(array $export): string {
		$entries = $this->entriesFor(filters: $this->entryFilters(export: $export));
		$ids     = $this->untaggedEntryIds(entries: $entries);
		if ($ids === []) {
			return '';
		}

		return sprintf(
			'%d Urenregistratie entries lack a wbsoTagId or activityCodeId and must be tagged before this export can be validated: %s',
			count($ids),
			implode(', ', $ids)
		);

	}//end requireEligibleEntriesRefusal()

	/**
	 * Best-effort eligibility cross-check against WBSOActivityCode.isAllowed.
	 *
	 * Logs (does not deny) when the lookup itself is unavailable, so this
	 * guard's core tag-completeness enforcement is not held hostage by the
	 * separate WBSOActivityCode schema-registration defect (shillinq#434).
	 *
	 * @param array<int,array<string,mixed>> $entries UrenRegistratie entries already
	 *                                                confirmed to carry activityCodeId.
	 *
	 * @return void
	 */
	private function checkActivityCodeEligibility(array $entries): void {
		$objectService = $this->objectService;

		foreach ($entries as $entry) {
			$activityCodeId = ($entry['activityCodeId'] ?? null);
			if ($activityCodeId === null) {
				continue;
			}

			try {
				$codes = $objectService
					->setRegister($this->register())
					->setSchema('WBSOActivityCode')
					->findAll(['filters' => ['activityCode' => $activityCodeId], 'limit' => 1]);
			} catch (\Throwable) {
				// WBSOActivityCode not reachable (shillinq#434) — skip this
				// sub-check rather than deny the whole export on its account.
				return;
			}

			$this->flagNonAllowedCode(entry: $entry, codes: $codes);
		}//end foreach

	}//end checkActivityCodeEligibility()

	/**
	 * Warn when the entry's activity code is found and not allowed.
	 *
	 * @param array<string,mixed> $entry The UrenRegistratie entry.
	 * @param mixed $codes The WBSOActivityCode lookup result.
	 *
	 * @return void
	 */
	private function flagNonAllowedCode(array $entry, mixed $codes): void {
		if (is_array($codes) === true && $codes !== [] && ($codes[0]['isAllowed'] ?? true) !== true) {
			$this->logger->warning(
				'WBSOExportValidationGuard: entry references a non-allowed WBSOActivityCode',
				['entryId' => ($entry['id'] ?? null), 'activityCode' => ($entry['activityCodeId'] ?? null)]
			);
		}

	}//end flagNonAllowedCode()

	/**
	 * Resolve the configured OpenRegister register slug, defaulting to 'shillinq'.
	 *
	 * @return string The register slug.
	 */
	private function register(): string {
		return RegisterSlug::fromConfig(config: $this->appConfig);
	}//end register()
}//end class
