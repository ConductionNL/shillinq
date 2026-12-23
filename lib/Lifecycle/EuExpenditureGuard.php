<?php

/**
 * EU Expenditure Guard
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * ADR-031 exception-path lifecycle guards for the EuExpenditure register
 * (bookkeeping-single-audit-eu-fondsen, T3 regulatory + compliance). Two
 * preconditions are referenced from the EuExpenditure schema's
 * x-openregister-lifecycle transitions because they require cross-schema
 * lookups (EligibilityRule, SupportingDocument) that OpenRegister's
 * declarative `requires:` clause cannot yet express:
 *
 *  - canDeclare(): the expenditure's cost_category must be eligible for the
 *                  project's fonds per an active EligibilityRule, and the
 *                  expenditure must be marked eligibilityConfirmed before it
 *                  may be declared (REQ-EUF-011).
 *  - canSubmit():  every verplicht bewijsstuk for the cost_category must be
 *                  present, and — when the expenditure is aanbestedingsplichtig
 *                  (procurementRequired) — an aanbestedingsdossier
 *                  SupportingDocument must be linked, before the declaration
 *                  may be submitted to the managementautoriteit (REQ-EUF-004,
 *                  REQ-EUF-005).
 *
 * ADR-031 exception reason: cross-schema membership checks and verplichte-
 * stukken completeness are not yet expressible in the declarative lifecycle
 * DSL. When the engine gains those capabilities, replace these references with
 * declarative conditions and delete this file.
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
 * @spec openspec/changes/bookkeeping-single-audit-eu-fondsen/specs/bookkeeping-single-audit-eu-fondsen/spec.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\Lifecycle;

use OCA\Shillinq\Support\RegisterSlug;
use OCA\Shillinq\Util\ObjectRows;
use OCP\IAppConfig;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;

/**
 * Lifecycle precondition guards for EuExpenditure declare and submit transitions.
 *
 * Referenced from the EuExpenditure schema (register.d fragment)
 * x-openregister-lifecycle transitions.declare.requires as
 * OCA\Shillinq\Lifecycle\EuExpenditureGuard::canDeclare and
 * transitions.submit.requires as
 * OCA\Shillinq\Lifecycle\EuExpenditureGuard::canSubmit.
 *
 * @spec openspec/changes/bookkeeping-single-audit-eu-fondsen/specs/bookkeeping-single-audit-eu-fondsen/spec.md
 */
class EuExpenditureGuard {

	/**
	 * Verplichte bewijsstukken per cost-category when no EligibilityRule
	 * evidenceRequired override is found. Mirrors design.md D6.
	 *
	 * @var array<string,array<string>>
	 */
	private const DEFAULT_REQUIRED_EVIDENCE = [
		'personeel' => ['contract', 'salaris_specificatie', 'urenstaat'],
		'kapitaal' => ['factuur', 'betaalbewijs'],
		'externe_dienstverlening' => ['contract', 'factuur', 'betaalbewijs'],
		'reis_verblijf' => ['factuur', 'presentielijst'],
		'indirecte_kosten' => [],
	];

	/**
	 * EligibilityRule threshold field per EuProject.beneficiaryType (REQ-EUF-005).
	 * Private parties are absent: their procurement duty follows the flag.
	 *
	 * @var array<string,string>
	 */
	private const THRESHOLD_FIELD_BY_BENEFICIARY = [
		'centrale_overheid' => 'procurementThresholdCentral',
		'decentrale_overheid' => 'procurementThresholdDecentral',
		'onderwijsinstelling' => 'procurementThresholdDecentral',
	];

	/**
	 * Construct the guard with DI dependencies.
	 *
	 * @param IAppConfig $appConfig App config for the register slug.
	 * @param LoggerInterface $logger Logger for fail-closed diagnostics.
	 * @param ObjectServiceInterface $objectService OpenRegister's object service, injected per ADR-083.
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly LoggerInterface $logger,
		private readonly ObjectServiceInterface $objectService,
	) {
	}//end __construct()

	/**
	 * Returns true iff the expenditure may be declared.
	 *
	 * REQ-EUF-011: the cost_category must be eligible for the project's fonds
	 * per an active EligibilityRule, and eligibilityConfirmed must be set.
	 * Non-eligible cost-categories (or unconfirmed eligibility) are blocked.
	 *
	 * Fail-closed: returns false on any exception or malformed input
	 * (REQ-EUF-011 / CWE-863).
	 *
	 * @param string $euExpenditureId The EuExpenditure.id (call-signature parity).
	 * @param array<string,mixed>|null $object The EuExpenditure object being transitioned.
	 *
	 * @return bool True when the expenditure may be declared.
	 *
	 * @spec openspec/changes/bookkeeping-single-audit-eu-fondsen/specs/bookkeeping-single-audit-eu-fondsen/spec.md
	 */
	public function canDeclare(string $euExpenditureId, ?array $object = null): bool {
		try {
			$expenditure = $this->resolveExpenditure(euExpenditureId: $euExpenditureId, object: $object);
			if ($expenditure === null) {
				return false;
			}

			return $this->isDeclarable(expenditure: $expenditure);
		} catch (\Throwable $e) {
			$this->logger->error(
				'EuExpenditureGuard: declare eligibility check failed — denying declare transition (fail-closed)',
				['euExpenditureId' => $euExpenditureId, 'exception' => $e->getMessage()]
			);
			return false;
		}//end try
	}//end canDeclare()

	/**
	 * Whether the expenditure names a cost category and project, passed eligibility, and its fund allows the category.
	 *
	 * @param array<string,mixed> $expenditure The EuExpenditure.
	 *
	 * @return bool True when the expenditure may be declared.
	 *
	 * @throws \Throwable When the project's fund cannot be read.
	 *
	 * @spec openspec/changes/bookkeeping-single-audit-eu-fondsen/specs/bookkeeping-single-audit-eu-fondsen/spec.md
	 */
	private function isDeclarable(array $expenditure): bool {
		$costCategory = (string)($expenditure['costCategory'] ?? '');
		$euProjectId = (string)($expenditure['euProjectId'] ?? '');
		if ($costCategory === '' || $euProjectId === '') {
			return false;
		}

		// The eligibilityConfirmed flag is set when the cost-category passed
		// the booking-time validation against the fund's eligibility-rules.
		if (($expenditure['eligibilityConfirmed'] ?? false) !== true) {
			return false;
		}

		$fonds = $this->resolveProjectFonds(euProjectId: $euProjectId);
		if ($fonds === null) {
			return false;
		}

		return $this->isCostCategoryEligible(fonds: $fonds, costCategory: $costCategory);
	}//end isDeclarable()

	/**
	 * Returns true iff the declaration may be submitted to the MA.
	 *
	 * REQ-EUF-004: every verplicht bewijsstuk document-type for the
	 * cost_category must be present as a linked SupportingDocument.
	 * REQ-EUF-005: when procurementRequired is set, or the gross amount reaches
	 * the fund's procurement threshold for the beneficiary type, an aanbestedingsdossier
	 * SupportingDocument must additionally be present.
	 *
	 * Fail-closed: returns false on any exception (REQ-EUF-004 / CWE-863).
	 *
	 * @param string $euExpenditureId The EuExpenditure.id.
	 * @param array<string,mixed>|null $object The EuExpenditure object being transitioned.
	 *
	 * @return bool True when the declaration may be submitted.
	 *
	 * @spec openspec/changes/bookkeeping-single-audit-eu-fondsen/specs/bookkeeping-single-audit-eu-fondsen/spec.md
	 */
	public function canSubmit(string $euExpenditureId, ?array $object = null): bool {
		try {
			$expenditure = $this->resolveExpenditure(euExpenditureId: $euExpenditureId, object: $object);
			if ($expenditure === null) {
				return false;
			}

			$costCategory = (string)($expenditure['costCategory'] ?? '');
			$expenditureId = (string)($expenditure['id'] ?? $euExpenditureId);
			if ($costCategory === '' || $expenditureId === '') {
				return false;
			}

			return $this->evidenceComplete(expenditure: $expenditure, expenditureId: $expenditureId);
		} catch (\Throwable $e) {
			$this->logger->error(
				'EuExpenditureGuard: submit completeness check failed — denying submit transition (fail-closed)',
				['euExpenditureId' => $euExpenditureId, 'exception' => $e->getMessage()]
			);
			return false;
		}//end try
	}//end canSubmit()

	/**
	 * Whether every required bewijsstuk, and any required aanbestedingsdossier, is linked.
	 *
	 * @param array<string,mixed> $expenditure The EuExpenditure.
	 * @param string $expenditureId The expenditure id the documents link to.
	 *
	 * @return bool True when the evidence is complete.
	 */
	private function evidenceComplete(array $expenditure, string $expenditureId): bool {
		$presentTypes = $this->resolvePresentDocumentTypes(euExpenditureId: $expenditureId);

		$project = $this->resolveProject(euProjectId: (string)($expenditure['euProjectId'] ?? ''));
		$fonds   = null;
		if ($project !== null && isset($project['fonds']) === true) {
			$fonds = (string)$project['fonds'];
		}

		$required = $this->resolveRequiredEvidence(
			fonds: $fonds,
			costCategory: (string)($expenditure['costCategory'] ?? '')
		);
		if ($this->allPresent(required: $required, presentTypes: $presentTypes) === false) {
			return false;
		}

		// REQ-EUF-005: aanbestedingsplichtige uitgave vereist een aanbestedingsdossier.
		if ($this->isProcurementBound(expenditure: $expenditure, project: $project, fonds: $fonds) === false) {
			return true;
		}

		return in_array('aanbestedingsdossier', $presentTypes, true) === true;

	}//end evidenceComplete()

	/**
	 * Whether the expenditure is aanbestedingsplichtig (REQ-EUF-005).
	 *
	 * True when procurementRequired is set, and also when the gross amount
	 * reaches the procurement threshold that an active EligibilityRule of the
	 * project's fund carries for the beneficiary type (central government:
	 * procurementThresholdCentral; decentral government and educational
	 * institutions: procurementThresholdDecentral). A flag left unset cannot
	 * waive the dossier for an amount at or above the threshold. When several
	 * active rules carry a threshold, the lowest one applies. Private parties,
	 * an unknown beneficiary type or a fund without thresholds leave the
	 * decision to the flag.
	 *
	 * @param array<string,mixed> $expenditure The EuExpenditure.
	 * @param array<string,mixed>|null $project The expenditure's EuProject, if resolved.
	 * @param string|null $fonds The project's fonds, if known.
	 *
	 * @return bool True when an aanbestedingsdossier is required.
	 *
	 * @spec openspec/specs/bookkeeping-single-audit-eu-fondsen/spec.md#requirement-a-procurement-bound-expenditure-needs-its-procurement-dossier-req-euf-005
	 */
	private function isProcurementBound(array $expenditure, ?array $project, ?string $fonds): bool {
		if (($expenditure['procurementRequired'] ?? false) === true) {
			return true;
		}

		return $this->grossReachesThreshold(
			grossAmount: ($expenditure['grossAmount'] ?? null),
			beneficiaryType: (string)($project['beneficiaryType'] ?? ''),
			fonds: $fonds
		);

	}//end isProcurementBound()

	/**
	 * Whether a positive gross amount reaches the lowest procurement threshold of the fund for the beneficiary type.
	 *
	 * @param mixed       $grossAmount     The expenditure's gross amount.
	 * @param string      $beneficiaryType The project's beneficiary type.
	 * @param string|null $fonds           The project's fonds, if known.
	 *
	 * @return bool
	 */
	private function grossReachesThreshold(mixed $grossAmount, string $beneficiaryType, ?string $fonds): bool {
		if ($fonds === null || is_numeric($grossAmount) === false || (float)$grossAmount <= 0.0) {
			return false;
		}

		$thresholdField = (self::THRESHOLD_FIELD_BY_BENEFICIARY[$beneficiaryType] ?? null);
		if ($thresholdField === null) {
			return false;
		}

		$threshold = $this->lowestThreshold(fonds: $fonds, thresholdField: $thresholdField);

		return $threshold !== null && (float)$grossAmount >= $threshold;

	}//end grossReachesThreshold()

	/**
	 * The lowest positive procurement threshold among the fund's active rules.
	 *
	 * @param string $fonds The fonds enum value.
	 * @param string $thresholdField procurementThresholdCentral or procurementThresholdDecentral.
	 *
	 * @return float|null The threshold in EUR, or null when no active rule carries one.
	 */
	private function lowestThreshold(string $fonds, string $thresholdField): ?float {
		$rules = ObjectRows::all(rows: $this->objectService
			->setRegister($this->resolveRegister())
			->setSchema('EligibilityRule')
			->findAll(['filters' => ['fonds' => $fonds, 'state' => 'active']]));

		$lowest = null;
		foreach ($rules as $rule) {
			if (is_array($rule) === false || is_numeric($rule[$thresholdField] ?? null) === false) {
				continue;
			}

			$value = (float)$rule[$thresholdField];
			if ($value > 0.0 && ($lowest === null || $value < $lowest)) {
				$lowest = $value;
			}
		}

		return $lowest;

	}//end lowestThreshold()

	/**
	 * Whether every required document type is among the present ones.
	 *
	 * @param array<string> $required The required document-type enums.
	 * @param array<string> $presentTypes The linked document-type enums.
	 *
	 * @return bool True when none is missing.
	 */
	private function allPresent(array $required, array $presentTypes): bool {
		foreach ($required as $type) {
			if (in_array($type, $presentTypes, true) === false) {
				return false;
			}
		}

		return true;

	}//end allPresent()

	/**
	 * Resolve the EuExpenditure object, preferring the supplied object and
	 * falling back to an ObjectService lookup by id.
	 *
	 * @param string $euExpenditureId The EuExpenditure.id to look up.
	 * @param array<string,mixed>|null $object The in-flight object, if provided.
	 *
	 * @return array<string,mixed>|null The expenditure, or null when unresolved.
	 */
	private function resolveExpenditure(string $euExpenditureId, ?array $object): ?array {
		if ($object !== null) {
			return $object;
		}

		if ($euExpenditureId === '') {
			return null;
		}

		$entries = ObjectRows::all(rows: $this->objectService
			->setRegister($this->resolveRegister())
			->setSchema('EuExpenditure')
			->findAll(['filters' => ['id' => $euExpenditureId], 'limit' => 1]));

		foreach ($entries as $entry) {
			if (is_array($entry) === true) {
				return $entry;
			}
		}

		return null;
	}//end resolveExpenditure()

	/**
	 * Resolve the fonds of an EuProject by id.
	 *
	 * @param string $euProjectId The EuProject.id.
	 *
	 * @return string|null The fonds enum value, or null when unresolved.
	 */
	private function resolveProjectFonds(string $euProjectId): ?string {
		if ($euProjectId === '') {
			return null;
		}

		$projects = ObjectRows::all(rows: $this->objectService
			->setRegister($this->resolveRegister())
			->setSchema('EuProject')
			->findAll(['filters' => ['id' => $euProjectId], 'limit' => 1]));

		foreach ($projects as $project) {
			if (is_array($project) === true && isset($project['fonds']) === true) {
				return (string)$project['fonds'];
			}
		}

		return null;
	}//end resolveProjectFonds()

	/**
	 * Resolve the first EuProject row with a fonds for an id.
	 *
	 * Same lookup as resolveProjectFonds(), returning the whole row so the
	 * submit path can read the beneficiary type too.
	 *
	 * @param string $euProjectId The EuProject.id.
	 *
	 * @return array<string,mixed>|null The project, or null when unresolved.
	 */
	private function resolveProject(string $euProjectId): ?array {
		if ($euProjectId === '') {
			return null;
		}

		$projects = ObjectRows::all(rows: $this->objectService
			->setRegister($this->resolveRegister())
			->setSchema('EuProject')
			->findAll(['filters' => ['id' => $euProjectId], 'limit' => 1]));

		foreach ($projects as $project) {
			if (is_array($project) === true && isset($project['fonds']) === true) {
				return $project;
			}
		}

		return null;
	}//end resolveProject()

	/**
	 * Whether the cost-category is eligible for the fonds per an active rule.
	 *
	 * @param string $fonds The fonds enum value.
	 * @param string $costCategory The cost-category enum value.
	 *
	 * @return bool True when an active EligibilityRule lists the category.
	 */
	private function isCostCategoryEligible(string $fonds, string $costCategory): bool {
		$rules = ObjectRows::all(rows: $this->objectService
			->setRegister($this->resolveRegister())
			->setSchema('EligibilityRule')
			->findAll(['filters' => ['fonds' => $fonds, 'state' => 'active']]));

		foreach ($rules as $rule) {
			if (is_array($rule) === false) {
				continue;
			}

			$categories = ($rule['applicableCostCategories'] ?? []);
			if (is_array($categories) === true && in_array($costCategory, $categories, true) === true) {
				return true;
			}
		}

		return false;
	}//end isCostCategoryEligible()

	/**
	 * Resolve the verplichte bewijsstuk document-types for a cost-category,
	 * preferring the fonds' EligibilityRule.evidenceRequired override and
	 * falling back to the DEFAULT_REQUIRED_EVIDENCE table.
	 *
	 * @param string|null $fonds The fonds enum value, if known.
	 * @param string $costCategory The cost-category enum value.
	 *
	 * @return array<string> The required document-type enums.
	 */
	private function resolveRequiredEvidence(?string $fonds, string $costCategory): array {
		if ($fonds !== null) {
			$rules = ObjectRows::all(rows: $this->objectService
				->setRegister($this->resolveRegister())
				->setSchema('EligibilityRule')
				->findAll(['filters' => ['fonds' => $fonds, 'state' => 'active']]));

			foreach ($rules as $rule) {
				if (is_array($rule) === false) {
					continue;
				}

				$evidence = ($rule['evidenceRequired'] ?? null);
				if (is_array($evidence) === true
					&& isset($evidence[$costCategory]) === true
					&& is_array($evidence[$costCategory]) === true
				) {
					return array_values($evidence[$costCategory]);
				}
			}
		}//end if

		return (self::DEFAULT_REQUIRED_EVIDENCE[$costCategory] ?? []);
	}//end resolveRequiredEvidence()

	/**
	 * Resolve the document-types of every SupportingDocument linked to an expenditure.
	 *
	 * @param string $euExpenditureId The EuExpenditure.id.
	 *
	 * @return array<string> The present document-type enums.
	 */
	private function resolvePresentDocumentTypes(string $euExpenditureId): array {
		$documents = ObjectRows::all(rows: $this->objectService
			->setRegister($this->resolveRegister())
			->setSchema('SupportingDocument')
			->findAll(['filters' => ['euExpenditureId' => $euExpenditureId]]));

		$types = [];
		foreach ($documents as $document) {
			if (is_array($document) === true && isset($document['documentType']) === true) {
				$types[] = (string)$document['documentType'];
			}
		}

		return $types;
	}//end resolvePresentDocumentTypes()

	/**
	 * Resolve the configured OpenRegister register slug, defaulting to `shillinq`.
	 *
	 * @return string The register slug.
	 */
	private function resolveRegister(): string {
		return RegisterSlug::fromConfig(config: $this->appConfig);
	}//end resolveRegister()
}//end class
