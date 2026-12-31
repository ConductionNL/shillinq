<?php

/**
 * A reorder rule whose reorder point is below its minimum level is refused.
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
 * @spec openspec/specs/inventory-reorder-automation/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Settings;

use OCA\Shillinq\Service\SettingsService;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * The `reorderPointNotBelowMinimum` validation on InventoryReorderRule, read
 * from the register as the import sees it and evaluated against the spec's
 * figures.
 */
final class InventoryReorderRuleValidationTest extends TestCase {

	/**
	 * The merged InventoryReorderRule schema: the monolith with every fragment merged in.
	 *
	 * @return array<string, mixed> The schema.
	 */
	private function schema(): array {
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

		return $config['components']['schemas']['InventoryReorderRule'];
	}//end schema()

	/**
	 * The declaration refuses the save and names both properties in English and Dutch.
	 *
	 * @return void
	 */
	public function testTheValidationIsDeclaredAsOpenRegisterReadsIt(): void {
		$schema = $this->schema();
		self::assertArrayHasKey('x-openregister-validations', $schema);
		self::assertArrayHasKey('reorderPointNotBelowMinimum', $schema['x-openregister-validations']);

		$rule     = $schema['x-openregister-validations']['reorderPointNotBelowMinimum'];
		$declared = array_keys($schema['properties']);

		self::assertSame('refuse', $rule['severity']);
		self::assertStringContainsString('reorderPoint', (string) $rule['message']['en']);
		self::assertNotSame('', trim((string) ($rule['message']['nl'] ?? '')));
		self::assertSame([], array_values(array_diff($rule['properties'], $declared)), 'the rule names properties the schema lacks');

	}//end testTheValidationIsDeclaredAsOpenRegisterReadsIt()

	/**
	 * A rule with a minimum level of 10 is refused at a reorder point of 5 and accepted at 10 and above.
	 *
	 * @return void
	 */
	public function testAReorderPointBelowTheMinimumLevelIsRefused(): void {
		$condition = $this->schema()['x-openregister-validations']['reorderPointNotBelowMinimum']['condition'];

		self::assertTrue(self::holds($condition, ['minimumLevel' => 10, 'reorderPoint' => 5]));
		self::assertFalse(self::holds($condition, ['minimumLevel' => 10, 'reorderPoint' => 10]));
		self::assertFalse(self::holds($condition, ['minimumLevel' => 10, 'reorderPoint' => 25]));
		self::assertFalse(self::holds($condition, ['minimumLevel' => 10]), 'a rule without a reorder point is not judged here');

	}//end testAReorderPointBelowTheMinimumLevelIsRefused()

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
	 * @return bool True when the save is refused.
	 */
	private static function holds(array $condition, array $document): bool {
		return (bool) self::evaluate($condition, $document);
	}//end holds()
}//end class
