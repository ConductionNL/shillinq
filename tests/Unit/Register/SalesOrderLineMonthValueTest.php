<?php

/**
 * Unit tests for the monthValue calculation declared on the SalesOrderLine schema.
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
 * @spec openspec/specs/recurring-revenue-recognition/spec.md#requirement-salesorderline-shall-declare-a-derived-monthly-normalized-maandwaarde-for-run-rate-aggregation
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Register;

use OCA\Shillinq\Tests\Unit\Service\Support\RegisterSchema;
use PHPUnit\Framework\TestCase;

/**
 * The calculation compared `frequency` with the Dutch values (MAANDELIJKS and
 * so on) after the enum moved to MONTHLY, QUARTERLY, ANNUALLY, WEEKLY and
 * FORTNIGHTLY, so every recurring line materialised 0 and pipelinq's run-rate
 * tile read nothing. The expression is evaluated here with the operators it
 * uses (if, eq, prop, lit, multiply, divide), the way OpenRegister's
 * CalculationEvaluator reads them.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
final class SalesOrderLineMonthValueTest extends TestCase {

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

		return match ($operator) {
			'lit'   => $args,
			'prop'  => ($object[$args] ?? null),
			'eq'    => ($this->evaluate($args[0], $object) === $this->evaluate($args[1], $object)),
			'*'     => ($this->evaluate($args[0], $object) * $this->evaluate($args[1], $object)),
			'/'     => ($this->evaluate($args[0], $object) / $this->evaluate($args[1], $object)),
			default => $this->fail('Operator not expected in monthValue: '.$operator),
		};
	}//end evaluate()

	/**
	 * The monthValue of a line.
	 *
	 * @param array<string, mixed> $line The line.
	 *
	 * @return float
	 */
	private function monthValue(array $line): float {
		$calc = RegisterSchema::schema('SalesOrderLine')['x-openregister-calculations']['monthValue'];
		$this->assertTrue($calc['materialise']);
		$this->assertSame('monthValue', $calc['targetField']);

		return (float) $this->evaluate($calc['expression'], $line);
	}//end monthValue()

	/**
	 * Each frequency of the enum, with the amount and the monthly value it gives.
	 *
	 * @return array<string, array{string, float, float}>
	 */
	public static function frequencies(): array {
		return [
			'monthly'     => ['MONTHLY', 250.0, 250.0],
			'quarterly'   => ['QUARTERLY', 300.0, 100.0],
			'annually'    => ['ANNUALLY', 1200.0, 100.0],
			'weekly'      => ['WEEKLY', 120.0, 520.0],
			'fortnightly' => ['FORTNIGHTLY', 120.0, 260.0],
		];
	}//end frequencies()

	/**
	 * A recurring line's monthly value follows its frequency.
	 *
	 * @param string $frequency The frequency.
	 * @param float  $amount    The per-interval amount.
	 * @param float  $expected  The monthly value.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/recurring-revenue-recognition/spec.md#scenario-an-annual-recurring-line-normalizes-to-one-twelfth
	 *
	 * @dataProvider frequencies
	 */
	public function testARecurringLineIsNormalisedToAMonth(string $frequency, float $amount, float $expected): void {
		$line = ['nature' => 'RECURRING', 'frequency' => $frequency, 'amount' => $amount];

		$this->assertEqualsWithDelta($expected, $this->monthValue($line), 0.001);
	}//end testARecurringLineIsNormalisedToAMonth()

	/**
	 * A one-off line contributes nothing to the run-rate.
	 *
	 * @return void
	 */
	public function testAOneOffLineIsZero(): void {
		$this->assertSame(0.0, $this->monthValue(['nature' => 'ONE_OFF', 'frequency' => null, 'amount' => 900.0]));
	}//end testAOneOffLineIsZero()

	/**
	 * Every value of the frequency enum is one the calculation knows, so a
	 * rename of the enum cannot silently zero the run-rate again.
	 *
	 * @return void
	 */
	public function testTheCalculationKnowsEveryFrequency(): void {
		$schema = RegisterSchema::schema('SalesOrderLine');
		$known  = [];
		array_walk_recursive(
			$schema['x-openregister-calculations']['monthValue']['expression'],
			static function (mixed $value, string|int $key) use (&$known): void {
				if ($key === 'lit' && is_string($value) === true) {
					$known[] = $value;
				}
			}
		);

		foreach ($schema['properties']['frequency']['enum'] as $frequency) {
			$this->assertContains($frequency, $known, $frequency.' is not in the monthValue calculation.');
		}
	}//end testTheCalculationKnowsEveryFrequency()
}//end class
