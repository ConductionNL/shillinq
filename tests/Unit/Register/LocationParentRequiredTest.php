<?php

/**
 * Unit tests for the parent rule declared on the Location schema.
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
 * @spec openspec/specs/inventory-multi-warehouse/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Register;

use OCA\Shillinq\Tests\Unit\Service\Support\RegisterSchema;
use PHPUnit\Framework\TestCase;

/**
 * The rule is read from the merged register and its condition is evaluated
 * here with the operators it uses (and, or, in, ==, !, var), the way
 * OpenRegister's NamedConditionEvaluator reads a condition node tree.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
final class LocationParentRequiredTest extends TestCase {

	/**
	 * Evaluate a condition node against an object.
	 *
	 * @param mixed               $node   The condition node.
	 * @param array<string,mixed> $object The object under test.
	 *
	 * @return mixed
	 */
	private function evaluate(mixed $node, array $object): mixed {
		if (is_array($node) === false || array_is_list($node) === true) {
			return $node;
		}

		$operator = (string)array_key_first($node);
		$args     = $node[$operator];
		if ($operator === 'var') {
			return $object[$args] ?? null;
		}

		$values = array_map(fn($arg) => $this->evaluate($arg, $object), $args);
		return match ($operator) {
			'and'   => array_reduce($values, fn($carry, $value) => $carry && $value, true),
			'or'    => array_reduce($values, fn($carry, $value) => $carry || $value, false),
			'in'    => in_array($values[0], $values[1], true),
			'=='    => $values[0] === $values[1],
			'!'     => $values[0] === false,
			default => self::fail('Unsupported operator ' . $operator),
		};
	}

	/**
	 * Whether the register's rule refuses this location.
	 *
	 * @param array<string,mixed> $location The location under test.
	 * @param string              $name     The validation to evaluate.
	 *
	 * @return bool
	 */
	private function refused(array $location, string $name='zoneOrBinRequiresParent'): bool {
		$schema = RegisterSchema::schema('Location');
		$rule   = $schema['x-openregister-validations'][$name] ?? null;
		$this->assertIsArray($rule, 'The Location schema must declare the ' . $name . ' validation');
		$this->assertSame('refuse', $rule['severity']);

		return $this->evaluate($rule['condition'], $location) === true;
	}

	/**
	 * A zone without a parent is refused, and the message names the parent.
	 *
	 * @return void
	 */
	public function testZoneWithoutParentIsRefused(): void {
		$location = ['locationType' => 'zone', 'code' => 'Z-01', 'administrationId' => 'adm-1'];
		$this->assertTrue($this->refused($location));

		$rule = RegisterSchema::schema('Location')['x-openregister-validations']['zoneOrBinRequiresParent'];
		$this->assertStringContainsString('parent', $rule['message']['en']);
		$this->assertStringContainsString('bovenliggende', $rule['message']['nl']);
	}

	/**
	 * A bin with a null or empty parent is refused too.
	 *
	 * @return void
	 */
	public function testBinWithEmptyParentIsRefused(): void {
		$this->assertTrue($this->refused(['locationType' => 'bin', 'parentLocationId' => null]));
		$this->assertTrue($this->refused(['locationType' => 'bin', 'parentLocationId' => '']));
	}

	/**
	 * A zone or bin with a parent, and a warehouse without one, are accepted.
	 *
	 * @return void
	 */
	public function testParentedZoneAndParentlessWarehouseAreAccepted(): void {
		$this->assertFalse($this->refused(['locationType' => 'zone', 'parentLocationId' => 'loc-w01']));
		$this->assertFalse($this->refused(['locationType' => 'warehouse']));
		$this->assertFalse($this->refused(['locationType' => 'in-transit']));
	}

	/**
	 * A warehouse or in-transit location with a parent is refused, and the message says these types take none.
	 *
	 * @return void
	 */
	public function testWarehouseOrInTransitWithAParentIsRefused(): void {
		$this->assertTrue($this->refused(['locationType' => 'warehouse', 'parentLocationId' => 'loc-w02'], 'warehouseNoParent'));
		$this->assertTrue($this->refused(['locationType' => 'in-transit', 'parentLocationId' => 'loc-w02'], 'warehouseNoParent'));

		$rule = RegisterSchema::schema('Location')['x-openregister-validations']['warehouseNoParent'];
		$this->assertSame('refuse', $rule['severity']);
		$this->assertStringContainsString('no parent', $rule['message']['en']);
	}

	/**
	 * A zone with a parent, and a parentless or empty-parent warehouse, pass the rule.
	 *
	 * @return void
	 */
	public function testAZoneWithAParentAndAParentlessWarehouseSave(): void {
		$this->assertFalse($this->refused(['locationType' => 'zone', 'parentLocationId' => 'loc-w01'], 'warehouseNoParent'));
		$this->assertFalse($this->refused(['locationType' => 'warehouse'], 'warehouseNoParent'));
		$this->assertFalse($this->refused(['locationType' => 'warehouse', 'parentLocationId' => ''], 'warehouseNoParent'));
	}
}
