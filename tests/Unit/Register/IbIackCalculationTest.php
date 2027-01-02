<?php

/**
 * Unit tests for the IACK calculation declared on IBHeffingskortingenAlgemeen.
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
 * @spec openspec/specs/bookkeeping-ib-aangifte-zzp/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Register;

use OCA\Shillinq\Tests\Unit\Service\Support\RegisterSchema;
use PHPUnit\Framework\TestCase;

/**
 * The expressions are evaluated here with the operators they use, the way
 * OpenRegister's CalculationEvaluator reads them. The tax parameters of the
 * referenced IBTaxParameterYear are passed in the object under `@ref.taxParameters.*`.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
final class IbIackCalculationTest extends TestCase {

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

		if ($operator === 'or') {
			foreach ($args as $arg) {
				if ($this->evaluate($arg, $object) === true) {
					return true;
				}
			}

			return false;
		}

		if ($operator === 'round') {
			return round($this->evaluate($args[0], $object), $args[1]);
		}

		return match ($operator) {
			'lit'  => $args,
			'prop' => ($object[$args] ?? null),
			'eq'   => ($this->evaluate($args[0], $object) === $this->evaluate($args[1], $object)),
			'ne'   => ($this->evaluate($args[0], $object) !== $this->evaluate($args[1], $object)),
			'gte'  => ($this->evaluate($args[0], $object) >= $this->evaluate($args[1], $object)),
			'lte'  => ($this->evaluate($args[0], $object) <= $this->evaluate($args[1], $object)),
			'*'    => ($this->evaluate($args[0], $object) * $this->evaluate($args[1], $object)),
			'-'    => ($this->evaluate($args[0], $object) - $this->evaluate($args[1], $object)),
			default => $this->fail('Operator not expected: ' . $operator),
		};
	}//end evaluate()

	/**
	 * Evaluate one declared calculation of the credits schema.
	 *
	 * @param string               $name   The calculation.
	 * @param array<string, mixed> $object The object.
	 *
	 * @return mixed
	 */
	private function calculate(string $name, array $object): mixed {
		$calc = RegisterSchema::schema('IBHeffingskortingenAlgemeen')['x-openregister-calculations'][$name];
		$this->assertTrue($calc['materialise']);

		return $this->evaluate($calc['expression'], $object);
	}//end calculate()

	/**
	 * A credits object with the IACK parameters of a tax year.
	 *
	 * @param array<string, mixed> $fields Fields over the defaults.
	 *
	 * @return array<string, mixed>
	 */
	private static function credits(array $fields=[]): array {
		return $fields + [
			'hasChildUnder12'                        => true,
			'hasWorkingPartner'                      => true,
			'labourIncome'                           => 35000.0,
			'@ref.taxParameters.iackMax'             => 3000.0,
			'@ref.taxParameters.iackPhaseInRate'     => 0.1,
			'@ref.taxParameters.iackPhaseInThreshold' => 6000.0,
		];
	}//end credits()

	/**
	 * A single parent without a working partner gets EUR 0 and the log line names the partner.
	 *
	 * @spec openspec/specs/bookkeeping-ib-aangifte-zzp/spec.md#scenario-iack-for-single-parent
	 *
	 * @return void
	 */
	public function testNoWorkingPartnerGivesNothingAndNamesTheGround(): void {
		$object = self::credits(['hasWorkingPartner' => false]);

		$this->assertSame(0, $this->calculate('iack', $object));
		$this->assertStringContainsString('no inkomstenbelaste working partner', $this->calculate('iackGround', $object));
	}//end testNoWorkingPartnerGivesNothingAndNamesTheGround()

	/**
	 * A parent with a child under 12 and a working partner builds up the credit from the parameters.
	 *
	 * @spec openspec/specs/bookkeeping-ib-aangifte-zzp/spec.md#scenario-iack-for-an-eligible-parent
	 *
	 * @return void
	 */
	public function testAnEligibleParentBuildsUpTheCreditFromTheYearsParameters(): void {
		// 0.1 x (20.000 - 6.000) = 1.400, under the maximum of 3.000.
		$object = self::credits(['labourIncome' => 20000.0]);

		$this->assertEqualsWithDelta(1400.0, $this->calculate('iack', $object), 0.001);
		$this->assertStringContainsString('calculated', $this->calculate('iackGround', $object));
	}//end testAnEligibleParentBuildsUpTheCreditFromTheYearsParameters()

	/**
	 * The credit stops at the maximum and is EUR 0 at or below the threshold.
	 *
	 * @return void
	 */
	public function testTheCreditIsCappedAtTheMaximumAndZeroBelowTheThreshold(): void {
		$this->assertSame(3000.0, $this->calculate('iack', self::credits(['labourIncome' => 90000.0])));
		$this->assertSame(0, $this->calculate('iack', self::credits(['labourIncome' => 5000.0])));
	}//end testTheCreditIsCappedAtTheMaximumAndZeroBelowTheThreshold()

	/**
	 * Without a child under 12 there is no credit, whatever the partner earns.
	 *
	 * @return void
	 */
	public function testNoChildUnder12GivesNothing(): void {
		$object = self::credits(['hasChildUnder12' => false]);

		$this->assertSame(0, $this->calculate('iack', $object));
		$this->assertStringContainsString('no child under 12', $this->calculate('iackGround', $object));
	}//end testNoChildUnder12GivesNothing()

	/**
	 * A year whose IACK parameters are not filled in yields no figure, never EUR 0.
	 *
	 * @return void
	 */
	public function testMissingYearParametersGiveNoFigure(): void {
		$object = self::credits(['@ref.taxParameters.iackPhaseInRate' => null]);

		$this->assertNull($this->calculate('iack', $object));
	}//end testMissingYearParametersGiveNoFigure()

	/**
	 * The calculation reads the year's parameters through a declared reference to IBTaxParameterYear.
	 *
	 * @return void
	 */
	public function testTheParametersComeFromTheTaxParameterYear(): void {
		$schema = RegisterSchema::schema('IBHeffingskortingenAlgemeen');
		$years  = RegisterSchema::schema('IBTaxParameterYear');

		$this->assertSame('IBTaxParameterYear', $schema['x-openregister-references']['taxParameters']['schema']);
		$this->assertSame('taxParameterYearRef', $schema['x-openregister-references']['taxParameters']['field']);
		foreach (['iackMax', 'iackPhaseInRate', 'iackPhaseInThreshold'] as $field) {
			$this->assertArrayHasKey($field, $years['properties']);
		}
	}//end testTheParametersComeFromTheTaxParameterYear()

}//end class
