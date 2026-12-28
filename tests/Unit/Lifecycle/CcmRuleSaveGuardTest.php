<?php

/**
 * Unit tests for CcmRuleSaveGuard and the CcmRule enabled default.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Lifecycle
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bookkeeping-ccm-rule-engine/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Lifecycle;

use OCA\Shillinq\Lifecycle\CcmRuleSaveGuard;
use OCA\Shillinq\Service\CcmRuleEngine;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Covers the scenarios "Rule DSL is validated on registration" and "Custom rules
 * can be authored by admin users" of bookkeeping-ccm-rule-engine.
 */
class CcmRuleSaveGuardTest extends TestCase {
	// phpcs:disable CustomSniffs.Functions.NamedParameters

	/**
	 * Build the guard over a real rule engine.
	 *
	 * @return CcmRuleSaveGuard The guard.
	 */
	private function guard(): CcmRuleSaveGuard {
		return new CcmRuleSaveGuard(engine: new CcmRuleEngine(logger: new NullLogger()), logger: new NullLogger());
	}//end guard()

	/**
	 * Load the CcmRule schema from its register fragment.
	 *
	 * @return array<string,mixed> The schema.
	 */
	private function schema(): array {
		return $this->fragment()['components']['schemas']['CcmRule'];
	}//end schema()

	/**
	 * Load the CCM rule engine register fragment.
	 *
	 * @return array<string,mixed> The fragment.
	 */
	private function fragment(): array {
		$path = dirname(__DIR__, 3) . '/lib/Settings/register.d/bookkeeping-ccm-rule-engine.json';

		return json_decode((string)file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
	}//end fragment()

	/**
	 * A rule with an unknown operator is refused.
	 *
	 * @return void
	 */
	public function testAnUnknownOperatorIsRefused(): void {
		$this->assertFalse($this->guard()->ruleLogicIsValid(['ruleCode' => 'X-01', 'ruleLogic' => ['no-such-operator' => ['a']]]));
	}//end testAnUnknownOperatorIsRefused()

	/**
	 * An unknown operator nested in a compound is refused too.
	 *
	 * @return void
	 */
	public function testAnUnknownOperatorInsideACompoundIsRefused(): void {
		$logic = ['all-of' => [['field-equals' => ['a', 1]], ['bogus' => []]]];
		$this->assertFalse($this->guard()->ruleLogicIsValid(['ruleLogic' => $logic]));
	}//end testAnUnknownOperatorInsideACompoundIsRefused()

	/**
	 * A rule with valid logic, and a missing ruleLogic, are handled as the spec says.
	 *
	 * @return void
	 */
	public function testValidLogicPassesAndMissingLogicIsRefused(): void {
		$this->assertTrue($this->guard()->ruleLogicIsValid(['ruleLogic' => ['all-of' => [['field-equals' => ['a', 1]]]]]));
		$this->assertFalse($this->guard()->ruleLogicIsValid(['ruleCode' => 'X-02']));
	}//end testValidLogicPassesAndMissingLogicIsRefused()

	/**
	 * The schema runs the guard on every save and starts a new rule disabled.
	 *
	 * @return void
	 */
	public function testTheSchemaWiresTheGuardAndDefaultsToDisabled(): void {
		$schema = $this->schema();

		$this->assertSame(
			['OCA\\Shillinq\\Lifecycle\\CcmRuleSaveGuard::ruleLogicIsValid'],
			$schema['x-openregister-preconditions']['persist']
		);
		$this->assertFalse($schema['properties']['enabled']['default']);
	}//end testTheSchemaWiresTheGuardAndDefaultsToDisabled()

	/**
	 * Every CcmRule seed object in the fragment, found at any depth.
	 *
	 * @param mixed $node A node of the decoded fragment.
	 *
	 * @return array<int,array<string,mixed>> The seed rules.
	 */
	private function seedRules(mixed $node): array {
		if (is_array($node) === false) {
			return [];
		}

		$found = (($node['@self']['schema'] ?? null) === 'CcmRule') ? [$node] : [];
		foreach ($node as $child) {
			$found = array_merge($found, $this->seedRules(node: $child));
		}

		return $found;
	}//end seedRules()

	/**
	 * Every shipped seed rule states its own enabled value, so the new default changes none of them.
	 *
	 * @return void
	 */
	public function testEverySeedRuleSetsEnabledExplicitly(): void {
		$seeds = $this->seedRules(node: $this->fragment());

		$this->assertGreaterThan(0, count($seeds));
		$this->assertSame([], array_keys(array_filter($seeds, static fn (array $seed): bool => array_key_exists('enabled', $seed) === false)));
	}//end testEverySeedRuleSetsEnabledExplicitly()
}//end class
