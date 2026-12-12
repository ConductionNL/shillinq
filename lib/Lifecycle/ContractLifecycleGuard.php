<?php

/**
 * Contract Lifecycle Guard
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * ADR-031 exception-path lifecycle guard for the Contract schema. Provides two
 * single-purpose, fail-closed precondition methods referenced from the Contract
 * schema's x-openregister-lifecycle transitions in
 * lib/Settings/register.d/contract-lifecycle-management.json:
 *  - canActivate(): the draft → active precondition (REQ-CLM-002) — requires
 *    startDate, counterpartyReference, and contractOwner all present.
 *  - requireTerminationReason(): the active|expiring → terminated precondition
 *    (REQ-CLM-002) — requires a non-empty terminationReason.
 *
 * ADR-031 exception reason: the declarative lifecycle DSL cannot yet express a
 * multi-field "all required" guard (canActivate) or a conditional-required
 * field guard (requireTerminationReason) inside a `requires:` clause. When the
 * engine gains those capabilities, replace these references with declarative
 * conditions and delete this file.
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
 * @spec openspec/specs/contract-lifecycle-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\Lifecycle;

use OCP\IL10N;
use Psr\Log\LoggerInterface;

/**
 * Fail-closed lifecycle precondition guard for the Contract schema.
 *
 * Referenced from contract-lifecycle-management.json Contract
 * x-openregister-lifecycle transitions.activate.requires
 * (OCA\Shillinq\Lifecycle\ContractLifecycleGuard::canActivate) and
 * transitions.terminate.requires
 * (OCA\Shillinq\Lifecycle\ContractLifecycleGuard::requireTerminationReason).
 *
 * @spec openspec/specs/contract-lifecycle-management/spec.md
 */
class ContractLifecycleGuard {
	/**
	 * The fields activation needs, with the name a refusal gives them.
	 */
	public const ACTIVATION_FIELDS = [
		'startDate' => 'the start date',
		'counterpartyReference' => 'the counterparty',
		'contractOwner' => 'the contract owner',
	];

	/**
	 * Construct the guard with DI dependencies.
	 *
	 * @param LoggerInterface $logger Logger for fail-closed diagnostics.
	 * @param IL10N|null      $l10n   Translates the refusals; English without it.
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
		private readonly ?IL10N $l10n = null,
	) {
	}//end __construct()

	/**
	 * Returns true iff the draft → active precondition is satisfied (REQ-CLM-002).
	 *
	 * The transition is allowed only when startDate, counterpartyReference, and
	 * contractOwner are all present and non-empty. Fail-closed: any missing or
	 * empty mandatory field denies the transition with a logged reason.
	 *
	 * @param array<string,mixed> $contract The contract field map.
	 *
	 * @return bool True when all mandatory activation fields are present.
	 *
	 * @spec openspec/specs/contract-lifecycle-management/spec.md
	 */
	public function canActivate(array $contract): bool {
		try {
			$missing = [];
			foreach (array_keys(self::ACTIVATION_FIELDS) as $field) {
				if ($this->isPresent(value: ($contract[$field] ?? null)) === false) {
					$missing[] = $field;
				}
			}

			if (empty($missing) === false) {
				$this->logger->info(
					'ContractLifecycleGuard: activation denied — mandatory fields missing (fail-closed)',
					['missing' => $missing]
				);
				return false;
			}

			return true;
		} catch (\Throwable $e) {
			$this->logger->error(
				'ContractLifecycleGuard: activation check failed — denying (fail-closed)',
				['exception' => $e->getMessage()]
			);
			return false;
		}//end try

	}//end canActivate()

	/**
	 * Returns true iff a non-empty terminationReason is present (REQ-CLM-002).
	 *
	 * The terminate transition is allowed only when terminationReason is set.
	 * Fail-closed: an empty or missing reason denies the transition so no state
	 * change is persisted (CWE-863).
	 *
	 * @param array<string,mixed> $contract The contract field map.
	 *
	 * @return bool True when terminationReason is present.
	 *
	 * @spec openspec/specs/contract-lifecycle-management/spec.md
	 */
	public function requireTerminationReason(array $contract): bool {
		try {
			if ($this->isPresent(value: ($contract['terminationReason'] ?? null)) === false) {
				$this->logger->info(
					'ContractLifecycleGuard: termination denied — terminationReason missing (fail-closed)'
				);
				return false;
			}

			return true;
		} catch (\Throwable $e) {
			$this->logger->error(
				'ContractLifecycleGuard: termination check failed — denying (fail-closed)',
				['exception' => $e->getMessage()]
			);
			return false;
		}//end try

	}//end requireTerminationReason()

	/**
	 * The activation refusal naming the missing fields (REQ-CLM-002 scenario
	 * "Activation requires the mandatory fields"), or '' when none is missing.
	 *
	 * @param array<string,mixed> $contract The contract field map.
	 *
	 * @return string The refusal.
	 *
	 * @spec openspec/specs/contract-lifecycle-management/spec.md
	 */
	public function canActivateRefusal(array $contract): string {
		$missing = [];
		foreach (self::ACTIVATION_FIELDS as $field => $label) {
			if ($this->isPresent(value: ($contract[$field] ?? null)) === false) {
				$missing[] = $this->fieldLabel(field: $field, english: $label);
			}
		}

		if (empty($missing) === true) {
			return '';
		}

		$fields = implode(', ', $missing);
		if ($this->l10n === null) {
			return sprintf('The contract cannot be activated: fill in %s first.', $fields);
		}

		return $this->l10n->t('The contract cannot be activated: fill in %s first.', [$fields]);
	}//end canActivateRefusal()

	/**
	 * The termination refusal (REQ-CLM-002), or '' when a reason is given.
	 *
	 * @param array<string,mixed> $contract The contract field map.
	 *
	 * @return string The refusal.
	 *
	 * @spec openspec/specs/contract-lifecycle-management/spec.md
	 */
	public function requireTerminationReasonRefusal(array $contract): string {
		if ($this->isPresent(value: ($contract['terminationReason'] ?? null)) === true) {
			return '';
		}

		if ($this->l10n === null) {
			return 'The contract cannot be terminated: fill in the termination reason first.';
		}

		return $this->l10n->t('The contract cannot be terminated: fill in the termination reason first.');
	}//end requireTerminationReasonRefusal()

	/**
	 * The name a refusal gives an activation field, translated when a translator is at hand.
	 *
	 * @param string $field   The field.
	 * @param string $english Its English name.
	 *
	 * @return string The name.
	 */
	private function fieldLabel(string $field, string $english): string {
		if ($this->l10n === null) {
			return $english;
		}

		return match ($field) {
			'startDate' => $this->l10n->t('the start date'),
			'counterpartyReference' => $this->l10n->t('the counterparty'),
			'contractOwner' => $this->l10n->t('the contract owner'),
			default => $english,
		};
	}//end fieldLabel()

	/**
	 * Whether a field value is present and non-empty (after trimming strings).
	 *
	 * @param mixed $value The field value.
	 *
	 * @return bool True when the value is a non-empty, non-whitespace scalar.
	 */
	private function isPresent(mixed $value): bool {
		if ($value === null) {
			return false;
		}

		if (is_string($value) === true) {
			return trim($value) !== '';
		}

		return empty($value) === false;
	}//end isPresent()
}//end class
