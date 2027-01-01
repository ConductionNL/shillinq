<?php

/**
 * Scenario test for the rule-compliance guard fragment of the rule engine spec.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Scenario
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bookkeeping-rule-engine/spec.md
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Scenario;

use OCA\Shillinq\Tests\Unit\Service\Support\RegisterSchema;
use PHPUnit\Framework\TestCase;

/**
 * Proves that the guard fragment replaces only the post's guard and keeps its actions.
 */
final class RuleComplianceGuardFragmentScenariosTest extends TestCase {

	/**
	 * Scenario: balance and allocation actions preserved.
	 *
	 * The merged GLTransaction.post transition is guarded by RuleComplianceGuard, which checks the
	 * balance through BalanceGuard (asserted in PostingGuardsThroughAdapterTest), and still runs the
	 * posting stamp and the per-posting allocation rules, kept balanced.
	 *
	 * @spec openspec/specs/bookkeeping-rule-engine/spec.md#scenario-balance-and-allocation-actions-preserved
	 *
	 * @return void
	 */
	public function testTheGuardFragmentKeepsThePostActions(): void {
		$post = RegisterSchema::schema(slug: 'GLTransaction')['x-openregister-lifecycle']['transitions']['post'];

		$this->assertSame(expected: 'OCA\Shillinq\Lifecycle\RuleComplianceGuard::validateTransaction', actual: $post['requires']);

		$actions = array_column($post['actions'], null, 'action');
		$this->assertArrayHasKey(key: 'OCA\Shillinq\Lifecycle\Action\StampPostingAction', array: $actions);
		$allocation = $actions['OCA\Shillinq\Lifecycle\Action\EvaluateAllocationRulesAction'] ?? null;
		$this->assertNotNull(actual: $allocation, message: 'the allocation rules still run on post');
		$this->assertTrue(condition: $allocation['actionParameters']['keepBalanced']);
		$this->assertSame(expected: 'per-posting', actual: $allocation['actionParameters']['filter']['cadence']);
	}//end testTheGuardFragmentKeepsThePostActions()
}//end class
