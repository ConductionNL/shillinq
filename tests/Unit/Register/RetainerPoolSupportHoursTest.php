<?php

/**
 * The hours a periodic support bundle holds, has used and has left
 * (client-support-hours), evaluated from the merged register.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Register
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Register;

use OCA\Shillinq\Tests\Unit\Service\Support\RegisterSchema;
use PHPUnit\Framework\TestCase;

/**
 * The usedHours and hoursLeft calculations of RetainerPool.
 *
 * @spec openspec/changes/client-support-hours/specs/portal-contribution/spec.md
 */
final class RetainerPoolSupportHoursTest extends TestCase {

	/**
	 * Evaluate a JSON-AST node against a pool and its drawn hours.
	 *
	 * @param mixed                $node  The node.
	 * @param array<string, mixed> $pool  The pool.
	 * @param float|null           $drawn The aggregate drawnHours.
	 *
	 * @return mixed
	 */
	private function evaluate(mixed $node, array $pool, ?float $drawn): mixed {
		$operator = array_key_first($node);
		$args     = $node[$operator];
		if ($operator === 'if') {
			$branch = ($this->evaluate($args[0], $pool, $drawn) === true) ? $args[1] : $args[2];
			return $this->evaluate($branch, $pool, $drawn);
		}

		return match ($operator) {
			'lit'      => $args,
			'prop'     => ($args === '@aggregate.drawnHours') ? $drawn : ($pool[$args] ?? null),
			'eq'       => ($this->evaluate($args[0], $pool, $drawn) === $this->evaluate($args[1], $pool, $drawn)),
			'-'        => ($this->evaluate($args[0], $pool, $drawn) - $this->evaluate($args[1], $pool, $drawn)),
			'coalesce' => ($this->evaluate($args[0], $pool, $drawn) ?? $this->evaluate($args[1], $pool, $drawn)),
			default    => $this->fail('Operator not expected: '.$operator),
		};
	}//end evaluate()

	/**
	 * A calculation of RetainerPool evaluated for a pool.
	 *
	 * @param string               $name  The calculation.
	 * @param array<string, mixed> $pool  The pool.
	 * @param float|null           $drawn The materialized drawdown hours.
	 *
	 * @return mixed
	 */
	private function calculate(string $name, array $pool, ?float $drawn): mixed {
		$calc = RegisterSchema::schema('RetainerPool')['x-openregister-calculations'][$name];
		$this->assertTrue($calc['materialise']);
		$this->assertSame($name, $calc['targetField']);

		return $this->evaluate($calc['expression'], $pool, $drawn);
	}//end calculate()

	/**
	 * Eight hours in December with three drawn: three used, five left.
	 *
	 * @return void
	 */
	public function testAMonthlyBundleReadsItsUsedAndLeftHours(): void {
		$bundle = ['poolKind' => 'periodic', 'retainerRateUnit' => 'hour', 'includedHours' => 8, 'periodEnd' => '2026-12-31'];

		$this->assertEquals(3, $this->calculate('usedHours', $bundle, 3.0));
		$this->assertEquals(5, $this->calculate('hoursLeft', $bundle, 3.0));
	}//end testAMonthlyBundleReadsItsUsedAndLeftHours()

	/**
	 * Nothing drawn yet counts as nothing used; more drawn than included goes below zero.
	 *
	 * @return void
	 */
	public function testNothingDrawnIsZeroAndOverdrawingIsNotClipped(): void {
		$bundle = ['poolKind' => 'periodic', 'includedHours' => 8];

		$this->assertEquals(0, $this->calculate('usedHours', $bundle, null));
		$this->assertEquals(8, $this->calculate('hoursLeft', $bundle, null));
		$this->assertEquals(-2, $this->calculate('hoursLeft', $bundle, 10.0));
	}//end testNothingDrawnIsZeroAndOverdrawingIsNotClipped()

	/**
	 * A pool without included hours has no hours left, and the strip card's
	 * remainingHours calculation is not touched by the fragment.
	 *
	 * @return void
	 */
	public function testAPoolWithoutIncludedHoursHasNoHoursLeft(): void {
		$this->assertNull($this->calculate('hoursLeft', ['poolKind' => 'prepaid', 'purchasedHours' => 40], 4.0));

		$calculations = RegisterSchema::schema('RetainerPool')['x-openregister-calculations'];
		$this->assertArrayHasKey('remainingHours', $calculations);
		$this->assertArrayHasKey('lowBalance', $calculations);
	}//end testAPoolWithoutIncludedHoursHasNoHoursLeft()

	/**
	 * The new fields validate on a pool, so a bundle can be saved with them.
	 *
	 * @return void
	 */
	public function testTheSchemaDeclaresTheNewFields(): void {
		$properties = RegisterSchema::schema('RetainerPool')['properties'];

		$this->assertSame('number', $properties['includedHours']['type']);
		$this->assertTrue($properties['usedHours']['readOnly']);
		$this->assertTrue($properties['hoursLeft']['readOnly']);
	}//end testTheSchemaDeclaresTheNewFields()
}//end class
