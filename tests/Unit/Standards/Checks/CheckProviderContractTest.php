<?php

/**
 * CheckProviderContractTest — every discovered check provider honours the CheckProvider and SeedsObjects contracts.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Standards\Checks
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bookkeeping-rule-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Standards\Checks;

use OCA\Shillinq\Standards\Checks\CheckProvider;
use OCA\Shillinq\Standards\Checks\SeedsObjects;
use OCA\Shillinq\Standards\RuleCatalogue;
use PHPUnit\Framework\TestCase;

/**
 * Covers the interfaces OCA\Shillinq\Standards\Checks\CheckProvider and OCA\Shillinq\Standards\Checks\SeedsObjects.
 *
 * RuleEngine discovers providers by globbing lib/Standards/Checks, so a provider that returns the wrong shape
 * breaks the audit for every domain at once; this test pins the shape for each of them.
 */
final class CheckProviderContractTest extends TestCase {

	/**
	 * The provider classes RuleEngine would discover, as class names.
	 *
	 * @return array<int, class-string<CheckProvider>>
	 */
	private function providers(): array {
		$found = [];
		foreach ((glob(__DIR__ . '/../../../../lib/Standards/Checks/*.php') ?: []) as $file) {
			$class = '\\OCA\\Shillinq\\Standards\\Checks\\' . basename($file, '.php');
			if (class_exists($class) === true && in_array(CheckProvider::class, class_implements($class), true) === true) {
				$found[] = $class;
			}
		}

		return $found;
	}//end providers()

	/**
	 * Providers are found, so the per-provider assertions below are not vacuous.
	 *
	 * @return void
	 */
	public function testProvidersAreDiscovered(): void {
		$this->assertGreaterThan(5, count($this->providers()));
	}//end testProvidersAreDiscovered()

	/**
	 * Every check is a callable keyed by object type then by a rule id the catalogue knows.
	 *
	 * @return void
	 */
	public function testChecksAreCallablesKeyedByKnownRuleIds(): void {
		$known = array_flip(array_map(static fn (array $rule): string => (string)$rule['id'], RuleCatalogue::all()));

		foreach ($this->providers() as $provider) {
			foreach ($provider::checks() as $objectType => $byRule) {
				$this->assertIsString($objectType, $provider . ' keys its checks by object type');
				$this->assertNotSame('', $objectType, $provider);
				$this->assertIsArray($byRule, $provider . ' ' . $objectType);
				foreach ($byRule as $ruleId => $predicate) {
					$this->assertArrayHasKey((string)$ruleId, $known, $provider . ' references unknown rule ' . $ruleId);
					$this->assertIsCallable($predicate, $provider . ' ' . $ruleId);
				}
			}
		}
	}//end testChecksAreCallablesKeyedByKnownRuleIds()

	/**
	 * The seed spec maps an object type to a field-to-default map.
	 *
	 * @return void
	 */
	public function testSeedSpecMapsObjectTypesToFieldDefaults(): void {
		foreach ($this->providers() as $provider) {
			foreach ($provider::seedSpec() as $objectType => $fields) {
				$this->assertIsString($objectType, $provider);
				$this->assertIsArray($fields, $provider . ' ' . $objectType);
				foreach (array_keys($fields) as $field) {
					$this->assertIsString($field, $provider . ' ' . $objectType . ' seeds named fields');
				}
			}
		}
	}//end testSeedSpecMapsObjectTypesToFieldDefaults()

	/**
	 * A provider that seeds objects returns lists of associative samples per object type.
	 *
	 * @return void
	 */
	public function testSeedObjectsAreListsOfSamplesPerObjectType(): void {
		$seeding = 0;
		foreach ($this->providers() as $provider) {
			if (in_array(SeedsObjects::class, class_implements($provider), true) === false) {
				continue;
			}

			$seeding++;
			foreach ($provider::seedObjects() as $objectType => $samples) {
				$this->assertIsString($objectType, $provider);
				$this->assertTrue(array_is_list($samples), $provider . ' ' . $objectType . ' is a list');
				foreach ($samples as $sample) {
					$this->assertIsArray($sample, $provider . ' ' . $objectType);
					$this->assertNotSame([], $sample, $provider . ' ' . $objectType . ' sample is not empty');
				}
			}
		}

		$this->assertGreaterThan(0, $seeding, 'at least one provider supplies sample objects');
	}//end testSeedObjectsAreListsOfSamplesPerObjectType()
}//end class
