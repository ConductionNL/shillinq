<?php

/**
 * Scenario test for the bookkeeping-consultancy-project-accounting spec.
 *
 * The recognised revenue of a project is a declared calculation on the
 * `engagement` schema, evaluated by OpenRegister on save. This suite evaluates
 * the shipped expression with the operators it uses, the way the expense
 * capture calculation test does.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Scenario
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bookkeeping-consultancy-project-accounting/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Scenario;

use OCA\Shillinq\Tests\Unit\Service\Support\RegisterSchema;
use PHPUnit\Framework\TestCase;

/**
 * The declared recognised-revenue calculation of a project.
 */
final class BookkeepingConsultancyProjectAccountingScenariosTest extends TestCase {

	/**
	 * Evaluate a JSON-AST node against an object.
	 *
	 * @param mixed               $node   The node.
	 * @param array<string,mixed> $object The project.
	 *
	 * @return mixed
	 */
	private function evaluate(mixed $node, array $object): mixed {
		$operator = array_key_first($node);
		$args = $node[$operator];
		if ($operator === 'lit') {
			return $args;
		}

		if ($operator === 'prop') {
			return ($object[$args] ?? null);
		}

		if ($operator === 'if') {
			if ($this->evaluate($args[0], $object) === true) {
				return $this->evaluate($args[1], $object);
			}

			return $this->evaluate($args[2], $object);
		}

		$values = array_map(fn (array $arg): mixed => $this->evaluate($arg, $object), $args);
		return match ($operator) {
			'eq' => ($values[0] === $values[1]),
			'gt' => ($values[0] > $values[1]),
			'*' => ($values[0] * $values[1]),
			'/' => ($values[0] / $values[1]),
			'-' => ($values[0] - $values[1]),
			'max' => max($values),
			'coalesce' => ($values[0] ?? $values[1]),
		};
	}//end evaluate()

	/**
	 * The recognised revenue of a project.
	 *
	 * @param array<string,mixed> $project The project fields.
	 *
	 * @return mixed
	 */
	private function recognisedRevenue(array $project): mixed {
		$calculation = RegisterSchema::schema(slug: 'engagement')['x-openregister-calculations']['recognisedRevenue'];
		return $this->evaluate($calculation['expression'], $project);
	}//end recognisedRevenue()

	/**
	 * A completed-contract project.
	 *
	 * @param string $state The lifecycle state.
	 *
	 * @return array<string,mixed>
	 */
	private static function completedContract(string $state): array {
		return [
			'recognitionMethod'    => 'completed-contract',
			'state'                => $state,
			'totalContractValue'   => 100000,
			'totalEstimatedCosts'  => 70000,
			'costsIncurredToDate'  => 35000,
		];
	}//end completedContract()

	/**
	 * Scenario: A completed-contract project recognises only on close.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bookkeeping-consultancy-project-accounting/spec.md
	 */
	public function testACompletedContractProjectRecognisesNothingUntilItIsClosed(): void {
		self::assertEquals(0, $this->recognisedRevenue(self::completedContract(state: 'active')));
		self::assertEquals(0, $this->recognisedRevenue(self::completedContract(state: 'on-hold')));
		self::assertEquals(100000, $this->recognisedRevenue(self::completedContract(state: 'closed')));
	}//end testACompletedContractProjectRecognisesNothingUntilItIsClosed()
}//end class
