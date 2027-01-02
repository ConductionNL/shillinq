<?php

/**
 * Unit tests for the reorder point declared on the InventoryReorderRule schema.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Register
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

namespace OCA\Shillinq\Tests\Unit\Register;

use OCA\Shillinq\Tests\Unit\Service\Support\RegisterSchema;
use PHPUnit\Framework\TestCase;

/**
 * The expression is evaluated here with the operators it uses (if, ne, prop, lit,
 * +, *, coalesce), the way OpenRegister's CalculationEvaluator reads them.
 */
final class ReorderPointCalculationTest extends TestCase {

	/**
	 * Evaluate a JSON-AST node against an object.
	 *
	 * @param mixed                $node   The node.
	 * @param array<string, mixed> $object The object.
	 *
	 * @return mixed
	 */
	private function evaluate(mixed $node, array $object): mixed {
		$operator = array_key_first($node);
		$args     = $node[$operator];

		if ($operator === 'if') {
			if ($this->evaluate($args[0], $object) === true) {
				return $this->evaluate($args[1], $object);
			}

			return $this->evaluate($args[2], $object);
		}

		$values = (is_array($args) === true && $operator !== 'lit' && $operator !== 'prop') ? array_map(fn ($arg) => $this->evaluate($arg, $object), $args) : [];

		return match ($operator) {
			'lit'      => $args,
			'prop'     => ($object[$args] ?? null),
			'ne'       => ($values[0] !== $values[1]),
			'+'        => array_sum($values),
			'*'        => array_product($values),
			'coalesce' => (array_values(array_filter($values, static fn ($value): bool => $value !== null))[0] ?? null),
			default    => $this->fail('Operator not expected: ' . $operator),
		};
	}//end evaluate()

	/**
	 * Evaluate the declared reorder point for one rule.
	 *
	 * @param array<string, mixed> $rule The rule fields.
	 *
	 * @return mixed
	 */
	private function reorderPoint(array $rule): mixed {
		$calc = RegisterSchema::schema('InventoryReorderRule')['x-openregister-calculations']['reorderPointCalculated'];
		$this->assertTrue($calc['materialise']);

		return $this->evaluate($calc['expression'], $rule);
	}//end reorderPoint()

	/**
	 * Without a daily usage the reorder point is the minimum plus 5 units a day of lead time plus 10 of safety.
	 *
	 * @spec openspec/specs/inventory-reorder-automation/spec.md#scenario-missing-daily-usage-defaults-to-conservative-estimate
	 *
	 * @return void
	 */
	public function testMissingDailyUsageDefaultsToTheConservativeEstimate(): void {
		$this->assertEqualsWithDelta(
			(20 + (7 * 5) + 10),
			$this->reorderPoint(['minimumLevel' => 20, 'leadTimeDays' => 7]),
			0.001
		);
		$this->assertEqualsWithDelta(
			(20 + (7 * 5) + 10),
			$this->reorderPoint(['minimumLevel' => 20]),
			0.001,
			'a missing lead time counts as 7 days'
		);
	}//end testMissingDailyUsageDefaultsToTheConservativeEstimate()

	/**
	 * With a daily usage the minimum level, the lead time and the safety days all count.
	 *
	 * The scenario asks for at least minimumLevel + leadTimeDays x usage: 70 for 20, 5 and 10.
	 *
	 * @spec openspec/specs/inventory-reorder-automation/spec.md#scenario-lead-time-is-factored-into-reorder-point
	 *
	 * @return void
	 */
	public function testTheReorderPointForADailyUsageIncludesTheMinimumLevel(): void {
		$rule = ['minimumLevel' => 20, 'leadTimeDays' => 5, 'expectedDailyUsage' => 10];

		$this->assertGreaterThanOrEqual(70.0, $this->reorderPoint($rule));
		$this->assertEqualsWithDelta(80.0, $this->reorderPoint($rule), 0.001, '20 minimum + 50 lead time + 10 of one safety day');
		$this->assertEqualsWithDelta(
			100.0,
			$this->reorderPoint($rule + ['safetyStockDays' => 3]),
			0.001,
			'three safety days at 10 a day add 30 on top of the 20 minimum and the 50 of lead time'
		);
	}//end testTheReorderPointForADailyUsageIncludesTheMinimumLevel()
}//end class
