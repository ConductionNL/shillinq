<?php

/**
 * The declared closing balance of a provision movement, evaluated on the scenarios' figures.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Register
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version GIT: <git-id>
 * @link https://conduction.nl
 * @spec openspec/specs/bookkeeping-voorzieningen-claims/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Register;

use OCA\Shillinq\Tests\Unit\Service\Support\RegisterSchema;
use PHPUnit\Framework\TestCase;

/**
 * The roll-forward closing balance adds the opening and the additions and takes off the used and released amounts.
 */
final class ProvisionMovementClosingBalanceTest extends TestCase {

	/**
	 * Evaluate a declared calculation node against an object.
	 *
	 * @param array<string,mixed> $node   The node, one operator and its arguments.
	 * @param array<string,mixed> $object The movement.
	 *
	 * @return mixed The value.
	 */
	private function evaluate(array $node, array $object): mixed {
		$operator = array_key_first($node);
		$args     = $node[$operator];

		if ($operator === 'lit') {
			return $args;
		}

		if ($operator === 'prop') {
			return ($object[$args] ?? null);
		}

		$values = array_map(fn (array $arg): mixed => $this->evaluate($arg, $object), $args);

		return match ($operator) {
			'+'        => array_sum($values),
			'-'        => (count($values) === 1 ? -$values[0] : ($values[0] - array_sum(array_slice($values, 1)))),
			'coalesce' => (array_values(array_filter($values, static fn ($value): bool => $value !== null))[0] ?? null),
			default    => $this->fail('Operator not expected: ' . $operator),
		};
	}//end evaluate()

	/**
	 * The closing balance the register declares for a movement.
	 *
	 * @param array<string,mixed> $movement The movement's buckets.
	 *
	 * @return float The closing balance.
	 */
	private function closing(array $movement): float {
		$calc = RegisterSchema::schema(slug: 'ProvisionMovement')['x-openregister-calculations']['closingBalance'];

		return (float)$this->evaluate($calc['expression'], $movement);
	}//end closing()

	/**
	 * Scenario: Garantievoorziening jaarmutatie 2026 (opening 320K, additions 180K, used 95K, released 25K).
	 *
	 * @return void
	 */
	public function testAWarrantyYearRollsForwardToTheClosingBalance(): void {
		$closing = $this->closing(
			[
				'openingBalance' => 320000,
				'additions' => 180000,
				'usedDuringPeriod' => 95000,
				'releasedUnused' => 25000,
			]
		);

		$this->assertEqualsWithDelta(expected: 380000.0, actual: $closing, delta: 0.001);
	}//end testAWarrantyYearRollsForwardToTheClosingBalance()

	/**
	 * Scenario: Ontmantelings-unwinding in jaar 1 (the discounted value plus the unwinding).
	 *
	 * @return void
	 */
	public function testTheUnwindingOfTheDiscountIsAddedToTheClosingBalance(): void {
		$closing = $this->closing(['openingBalance' => 1488000, 'unwindingOfDiscount' => 44640]);

		$this->assertEqualsWithDelta(expected: 1532640.0, actual: $closing, delta: 0.001);
	}//end testTheUnwindingOfTheDiscountIsAddedToTheClosingBalance()
}//end class
