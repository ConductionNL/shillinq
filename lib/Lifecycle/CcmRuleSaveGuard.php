<?php

/**
 * CCM Rule Save Guard
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Persist precondition for the CcmRule schema: a rule whose ruleLogic is not a
 * valid expression of the constrained DSL is refused when it is saved, so a
 * broken rule is never stored and never runs against real postings.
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
 * @spec openspec/specs/bookkeeping-ccm-rule-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\Lifecycle;

use OCA\Shillinq\Service\CcmRuleEngine;
use Psr\Log\LoggerInterface;

/**
 * Refuses a CcmRule save whose ruleLogic the rule engine cannot validate.
 *
 * Fail-closed: any unexpected error denies the save.
 *
 * @spec openspec/specs/bookkeeping-ccm-rule-engine/spec.md
 */
class CcmRuleSaveGuard {

	/**
	 * Construct the guard.
	 *
	 * @param CcmRuleEngine   $engine The rule engine that owns the DSL validation.
	 * @param LoggerInterface $logger Logger for the refusal reason.
	 */
	public function __construct(
		private readonly CcmRuleEngine $engine,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Whether the rule's ruleLogic is a valid DSL expression.
	 *
	 * @param array<string,mixed> $rule The CcmRule being persisted.
	 *
	 * @return bool True when the rule may be saved.
	 *
	 * @spec openspec/specs/bookkeeping-ccm-rule-engine/spec.md
	 */
	public function ruleLogicIsValid(array $rule): bool {
		$logic = $rule['ruleLogic'] ?? null;
		if (is_array($logic) === false) {
			return $this->refuse(reason: 'ruleLogic is missing or not an object');
		}

		try {
			return $this->engine->validateDsl(dsl: $logic);
		} catch (\Throwable $e) {
			return $this->refuse(reason: $e->getMessage());
		}
	}//end ruleLogicIsValid()

	/**
	 * Log why a save is refused and answer false (fail-closed).
	 *
	 * @param string $reason Why the rule was refused.
	 *
	 * @return bool Always false.
	 */
	private function refuse(string $reason): bool {
		$this->logger->info('CcmRuleSaveGuard: refusing save', ['reason' => $reason]);

		return false;
	}//end refuse()
}//end class
