<?php

/**
 * Unit test for the contract schemas: they hold file references, never file content.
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
 * @spec openspec/specs/contract-lifecycle-management/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Register;

use PHPUnit\Framework\TestCase;

/**
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
final class ContractRegisterStoresNoFilesTest extends TestCase {

	private const FRAGMENT = __DIR__ . '/../../../lib/Settings/register.d/contract-lifecycle-management.json';

	private const ROUTES = __DIR__ . '/../../../appinfo/routes.php';

	/**
	 * Every property of the fragment's schemas, as a dotted path to its definition.
	 *
	 * @param array<string, mixed> $schemas The schemas of the fragment.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function properties(array $schemas): array {
		$found = [];
		$walk  = static function (array $node, string $path) use (&$found, &$walk): void {
			foreach (($node['properties'] ?? []) as $name => $definition) {
				$found[$path . '.' . $name] = $definition;
				$walk($definition, $path . '.' . $name);
				if (isset($definition['items']) === true) {
					$walk($definition['items'], $path . '.' . $name . '[]');
				}
			}
		};
		foreach ($schemas as $schemaName => $schema) {
			$walk($schema, (string) $schemaName);
		}

		return $found;
	}

	/**
	 * Scenario: Reviewer confirms no file storage in shillinq.
	 *
	 * A contract keeps its documents and evidence as Nextcloud Files references (file id and path), so no
	 * property carries file content (a binary or base64 string), no schema is an attachment register and
	 * no contract route accepts an upload.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/contract-lifecycle-management/spec.md#scenario-reviewer-confirms-no-file-storage-in-shillinq
	 */
	public function testContractsStoreFileReferencesOnly(): void {
		$fragment = json_decode((string) file_get_contents(self::FRAGMENT), true, 512, JSON_THROW_ON_ERROR);
		$schemas  = $fragment['components']['schemas'];

		$this->assertSame(['Contract', 'ContractObligation'], array_keys($schemas));
		$content = [];
		foreach (self::properties(schemas: $schemas) as $path => $definition) {
			if (in_array(($definition['format'] ?? ''), ['binary', 'byte', 'base64'], true) === true || ($definition['contentEncoding'] ?? '') === 'base64') {
				$content[] = $path;
			}
		}

		$this->assertSame([], $content, 'no property may carry file content');

		$properties = self::properties(schemas: $schemas);
		foreach (['Contract.documents[]', 'ContractObligation.evidence[]'] as $items) {
			$referenced = array_values(array_filter(array_keys($properties), static fn (string $path): bool => str_starts_with($path, $items . '.')));
			$this->assertSame([$items . '.fileId', $items . '.path'], $referenced, 'only a file id and a display path are kept');
		}

		$routes = (string) file_get_contents(self::ROUTES);
		$this->assertSame(0, preg_match('/contract[A-Za-z]*#[A-Za-z]*(upload|attach)|\/contracts?[^\']*(upload|attachment)/i', $routes), 'no contract route accepts an upload');
	}//end testContractsStoreFileReferencesOnly()
}//end class
