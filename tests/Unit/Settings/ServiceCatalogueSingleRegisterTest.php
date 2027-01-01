<?php

/**
 * The service catalogue lives in one register: the register declaration lists the Service schema once, and
 * no other file declares a register of its own.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bookings-service-catalog/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * Reads the register configuration files and counts where the Service register and schema are declared.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
final class ServiceCatalogueSingleRegisterTest extends TestCase {

	/**
	 * The register and schema declarations of every register file, decoded.
	 *
	 * @return array<string, array<string, mixed>> The decoded files, keyed by path relative to `lib/Settings`.
	 */
	private static function registerFiles(): array {
		$settings = dirname(__DIR__, 3) . '/lib/Settings';
		$fragments = glob($settings . '/register.d/*.json');
		self::assertIsArray($fragments, 'the register fragments can be listed');
		$paths = array_merge([$settings . '/shillinq_register.json'], $fragments);
		$files = [];
		foreach ($paths as $path) {
			$decoded = json_decode((string) file_get_contents($path), true);
			self::assertIsArray($decoded, $path . ' is valid JSON');
			$files[substr($path, strlen($settings) + 1)] = $decoded;
		}

		return $files;

	}//end registerFiles()

	/**
	 * Exactly one register is declared, and it lists the Service schema once.
	 *
	 * @return void
	 */
	public function testExactlyOneRegisterListsTheServiceSchemaOnce(): void {
		$registers = [];
		foreach (self::registerFiles() as $file => $content) {
			foreach (($content['components']['registers'] ?? []) as $slug => $register) {
				$registers[$slug] = ['file' => $file, 'schemas' => $register['schemas'] ?? []];
			}
		}

		$this->assertSame(['shillinq'], array_keys($registers), 'one register declaration exists in the whole configuration');
		$this->assertSame(
			1,
			count(array_keys($registers['shillinq']['schemas'], 'Service', true)),
			'the register lists the Service schema exactly once'
		);

	}//end testExactlyOneRegisterListsTheServiceSchemaOnce()

	/**
	 * No schema other than Service, and its one override, carries a service name of its own.
	 *
	 * @return void
	 */
	public function testNoSecondServiceSchemaIsDeclared(): void {
		$serviceNamed = [];
		foreach (self::registerFiles() as $content) {
			foreach (array_keys($content['components']['schemas'] ?? []) as $name) {
				if (stripos((string) $name, 'service') !== false) {
					$serviceNamed[$name] = true;
				}
			}
		}

		$names = array_keys($serviceNamed);
		sort($names);
		$this->assertSame(
			['Service', 'ServiceCategoryOverride'],
			$names,
			'the only schemas named after a service are the catalogue and its category override'
		);

	}//end testNoSecondServiceSchemaIsDeclared()
}//end class
