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

use InvalidArgumentException;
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
			$this->logger->info('CcmRuleSaveGuard: ruleLogic is missing or not an object — refusing save');
			return false;
		}

		try {
			return $this->engine->validateDsl(dsl: $logic);
		} catch (InvalidArgumentException $e) {
			$this->logger->info(
				'CcmRuleSaveGuard: invalid ruleLogic — refusing save',
				['ruleCode' => (string)($rule['ruleCode'] ?? ''), 'reason' => $e->getMessage()]
			);
			return false;
		} catch (\Throwable $e) {
			$this->logger->error(
				'CcmRuleSaveGuard: validation failed unexpectedly — denying save (fail-closed)',
				['exception' => $e->getMessage()]
			);
			return false;
		}
	}//end ruleLogicIsValid()
}//end class
