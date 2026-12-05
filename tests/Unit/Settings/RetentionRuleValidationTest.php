<?php

/**
 * A custom retention period never goes below the statutory one.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Settings;

use OCA\Shillinq\Service\SettingsService;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * RetentionRule.customRetentionYears declared its floor under a property-level
 * `x-openregister-validation`, a key OpenRegister never reads (hydra gate-121),
 * so a custom period below the statutory one saved. The floor is now a
 * schema-level `x-openregister-validations` rule in the shape OpenRegister's
 * AdministeredValidations evaluates: a JsonLogic condition that holds when the
 * object is in violation, severity `refuse`, a message per language and the
 * properties it concerns.
 *
 * @spec openspec/specs/bookkeeping-archiefwet-retention/spec.md#req-arc-004
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
final class RetentionRuleValidationTest extends TestCase {

	/**
	 * The register as the import sees it: the monolith with every fragment merged in.
	 *
	 * @return array<string, array<string, mixed>> The merged schemas by key.
	 */
	private function mergedSchemas(): array {
		$merge = new ReflectionMethod(SettingsService::class, 'deepMergeConfig');
		$merge->setAccessible(true);

		$config = json_decode((string) file_get_contents(__DIR__ . '/../../../lib/Settings/shillinq_register.json'), true);
		self::assertIsArray($config);

		$files = glob(__DIR__ . '/../../../lib/Settings/register.d/*.json');
		self::assertIsArray($files);
		sort($files);
		foreach ($files as $file) {
			$fragment = json_decode((string) file_get_contents($file), true);
			if (is_array($fragment) === true) {
				$config = $merge->invoke(null, $config, $fragment);
			}
		}

		return $config['components']['schemas'];
	}//end mergedSchemas()

	/**
	 * The RetentionRule floor declaration.
	 *
	 * @return array<string, mixed> The declaration.
	 */
	private function floor(): array {
		$schema = $this->mergedSchemas()['RetentionRule'];
		self::assertArrayHasKey('x-openregister-validations', $schema);
		self::assertArrayHasKey('customRetentionNotBelowStatutory', $schema['x-openregister-validations']);

		return $schema['x-openregister-validations']['customRetentionNotBelowStatutory'];
	}//end floor()

	/**
	 * The declaration passes the checks OpenRegister runs when the schema saves.
	 *
	 * @return void
	 */
	public function testTheFloorIsDeclaredAsOpenRegisterReadsIt(): void {
		$floor    = $this->floor();
		$declared = array_keys($this->mergedSchemas()['RetentionRule']['properties']);

		self::assertSame('refuse', $floor['severity']);
		self::assertNotSame('', trim((string) ($floor['message']['en'] ?? '')));
		self::assertNotSame('', trim((string) ($floor['message']['nl'] ?? '')));
		self::assertSame([], array_values(array_diff($floor['properties'], $declared)), 'the rule names properties RetentionRule lacks');
		self::assertArrayHasKey('and', $floor['condition']);

	}//end testTheFloorIsDeclaredAsOpenRegisterReadsIt()

	/**
	 * The condition holds (the save is refused) only for a custom period below the statutory one.
	 *
	 * @return void
	 */
	public function testTheConditionRefusesOnlyAShorterCustomPeriod(): void {
		$condition = $this->floor()['condition'];

		self::assertTrue(self::holds($condition, ['retentionYears' => 7, 'customRetentionYears' => 5]));
		self::assertFalse(self::holds($condition, ['retentionYears' => 7, 'customRetentionYears' => 7]));
		self::assertFalse(self::holds($condition, ['retentionYears' => 7, 'customRetentionYears' => 10]));
		self::assertFalse(self::holds($condition, ['retentionYears' => 7]));
		self::assertFalse(self::holds($condition, ['retentionYears' => 7, 'customRetentionYears' => null]));
		self::assertFalse(self::holds($condition, ['retentionTrigger' => 'closing', 'customRetentionYears' => 3]));

	}//end testTheConditionRefusesOnlyAShorterCustomPeriod()

	/**
	 * No schema property still carries the singular key OpenRegister ignores.
	 *
	 * @return void
	 */
	public function testNoPropertyCarriesTheDeadSingularKey(): void {
		$dead = [];
		foreach ($this->mergedSchemas() as $key => $schema) {
			foreach (($schema['properties'] ?? []) as $name => $property) {
				if (is_array($property) === true && array_key_exists('x-openregister-validation', $property) === true) {
					$dead[] = $key . '.' . $name;
				}
			}
		}

		self::assertSame([], $dead);

	}//end testNoPropertyCarriesTheDeadSingularKey()

	/**
	 * Evaluate the JsonLogic subset the rule uses (and, !=, <, var) with JsonLogic's loose semantics.
	 *
	 * @param mixed                $node     The node.
	 * @param array<string, mixed> $document The object.
	 *
	 * @return mixed The value.
	 */
	private static function evaluate(mixed $node, array $document): mixed {
		if (is_array($node) === false || array_is_list($node) === true) {
			return $node;
		}

		$op   = (string) array_key_first($node);
		$args = array_map(static fn (mixed $arg): mixed => self::evaluate($arg, $document), (array) $node[$op]);

		return match ($op) {
			'var' => ($document[$args[0]] ?? null),
			'and' => array_reduce($args, static fn (bool $all, mixed $arg): bool => $all && (bool) $arg, true),
			'!='  => $args[0] != $args[1],
			'<'   => $args[0] < $args[1],
		};
	}//end evaluate()

	/**
	 * Whether the condition holds for the object.
	 *
	 * @param array<string, mixed> $condition The condition.
	 * @param array<string, mixed> $document  The object.
	 *
	 * @return bool True when the rule is violated.
	 */
	private static function holds(array $condition, array $document): bool {
		return (bool) self::evaluate($condition, $document);
	}//end holds()
}//end class
