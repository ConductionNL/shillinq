<?php

/**
 * Every schema takes the administration id the app hands out.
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
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Settings;

use OCA\Shillinq\Service\SettingsService;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * The administration context answers business keys such as `ADM-001` or
 * `adm-consultancy-nl`, and the records carry them in `administrationId`.
 * FixedAsset alone declared that field as `format: uuid`, so OpenRegister
 * refused every fixed asset created in a real administration (e2e
 * tax-investment-deduction-claims). No schema may narrow the field to a uuid.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
final class AdministrationIdIsABusinessKeyTest extends TestCase {

	/**
	 * The register as the import sees it: the monolith with every fragment merged in.
	 *
	 * @return array<string, array<string, mixed>> The merged schemas by key.
	 */
	private function mergedSchemas(): array {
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

		return $config['components']['schemas'];
	}//end mergedSchemas()

	/**
	 * No schema's administrationId carries a uuid format.
	 *
	 * @return void
	 */
	public function testNoSchemaDemandsAUuidAdministrationId(): void {
		$narrowed = [];
		foreach ($this->mergedSchemas() as $key => $schema) {
			$field = ($schema['properties']['administrationId'] ?? null);
			if (is_array($field) === true && ($field['format'] ?? null) === 'uuid') {
				$narrowed[] = $key;
			}
		}

		self::assertSame([], $narrowed, 'these schemas refuse the administration ids the app hands out');

	}//end testNoSchemaDemandsAUuidAdministrationId()
}//end class
