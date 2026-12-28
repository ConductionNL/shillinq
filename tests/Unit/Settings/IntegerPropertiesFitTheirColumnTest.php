<?php

/**
 * Every integer value shillinq ships must fit the column OpenRegister makes for
 * its property.
 *
 * OpenRegister stores an integer property in an INTEGER column unless the
 * property declares a maximum above 2147483647, which makes it a BIGINT. A
 * value above that limit without such a maximum is refused by the database, and
 * the whole example set stops there (the conduction demo image build failed on
 * 23 Dec 2026 on contractedStorageBytes = 2000000000000).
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
 * @spec openspec/specs/portal-contribution/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Settings;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Reads the register files and example sets from disk.
 */
class IntegerPropertiesFitTheirColumnTest extends TestCase {

	private const INTEGER_MAX = 2147483647;

	private const SETTINGS = __DIR__ . '/../../../lib/Settings';

	/**
	 * The integer properties of every schema, merged over the register and its fragments in file order.
	 *
	 * @return array<string, array<string, array<string, mixed>>> Property definitions by schema and property name
	 */
	private static function integerProperties(): array {
		$files = array_merge(
			[self::SETTINGS . '/shillinq_register.json'],
			glob(self::SETTINGS . '/register.d/*.json')
		);
		$properties = [];
		foreach ($files as $file) {
			$register = json_decode((string)file_get_contents($file), true);
			foreach (($register['components']['schemas'] ?? []) as $schema => $definition) {
				foreach (($definition['properties'] ?? []) as $name => $property) {
					if (is_array($property) === true) {
						$properties[$schema][$name] = array_merge($properties[$schema][$name] ?? [], $property);
					}
				}
			}
		}

		foreach ($properties as $schema => $byName) {
			$properties[$schema] = array_filter($byName, fn (array $property): bool => ($property['type'] ?? null) === 'integer');
		}

		return $properties;
	}//end integerProperties()

	/**
	 * The integer values above the INTEGER range, from examples and example sets.
	 *
	 * @return array<string, array{0: string, 1: string, 2: int}> Cases by label
	 */
	public static function largeValues(): array {
		$properties = self::integerProperties();
		$cases = [];
		foreach ($properties as $schema => $byName) {
			foreach ($byName as $name => $property) {
				$example = $property['example'] ?? null;
				if (is_int($example) === true && $example > self::INTEGER_MAX) {
					$cases["$schema.$name example"] = [$schema, $name, $example];
				}
			}
		}

		foreach (glob(self::SETTINGS . '/example-sets/*.json') as $file) {
			$set = json_decode((string)file_get_contents($file), true);
			foreach (($set['objects'] ?? []) as $object) {
				$schema = $object['schema'] ?? '';
				foreach (($object['data'] ?? []) as $name => $value) {
					if (isset($properties[$schema][$name]) === true && is_int($value) === true && $value > self::INTEGER_MAX) {
						$cases[basename($file) . ' ' . ($object['key'] ?? '?') . ".$name"] = [$schema, $name, $value];
					}
				}
			}
		}

		return $cases;
	}//end largeValues()

	/**
	 * The scan sees the contracted storage of the conduction subscription.
	 *
	 * @return void
	 */
	public function testTheScanFindsTheContractedStorage(): void {
		$this->assertArrayHasKey(key: 'conduction.json cd-subscription-noorderwaard.contractedStorageBytes', array: self::largeValues());
	}//end testTheScanFindsTheContractedStorage()

	/**
	 * A value above the INTEGER range has a property whose maximum makes the column a BIGINT.
	 *
	 * @param string $schema The schema name.
	 * @param string $name The property name.
	 * @param int $value The value shipped.
	 *
	 *
	 * @return void
	 */
	#[DataProvider('largeValues')]
	public function testALargeValueHasABigintColumn(string $schema, string $name, int $value): void {
		$maximum = self::integerProperties()[$schema][$name]['maximum'] ?? null;
		$this->assertIsInt(actual: $maximum, message: "$schema.$name ships $value but declares no maximum, so OpenRegister makes it an INTEGER column");
		$this->assertGreaterThanOrEqual(expected: $value, actual: $maximum, message: "$schema.$name ships $value above its maximum");
		$this->assertGreaterThan(expected: self::INTEGER_MAX, actual: $maximum);
	}//end testALargeValueHasABigintColumn()
}//end class
