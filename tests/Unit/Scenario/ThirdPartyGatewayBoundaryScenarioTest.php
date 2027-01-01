<?php

/**
 * The scenario "Public REST API exposure config is refused as a boundary crossing" of the
 * consume-platform-abstractions spec: the gateway's Endpoint and Consumer configuration belong to the
 * gateway's own repository, so shillinq ships none and documents the real path instead.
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
 * @spec openspec/specs/consume-platform-abstractions/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Scenario;

use FilesystemIterator;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
final class ThirdPartyGatewayBoundaryScenarioTest extends TestCase {

	private const ROOT = __DIR__ . '/../../..';

	/**
	 * The configuration fragments that declare an Endpoint or a Consumer, as relative paths.
	 *
	 * @return list<string>
	 */
	private function gatewayConfigurations(): array {
		$found    = [];
		$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(self::ROOT . '/lib/Settings', FilesystemIterator::SKIP_DOTS));
		foreach ($iterator as $file) {
			if ($file->isFile() === false || $file->getExtension() !== 'json') {
				continue;
			}

			$decoded = json_decode((string) file_get_contents($file->getPathname()), true);
			if (is_array($decoded) === false) {
				continue;
			}

			$schemas = (is_array($decoded['components'] ?? null) === true && is_array($decoded['components']['schemas'] ?? null) === true) ? $decoded['components']['schemas'] : [];
			$names   = array_map('strtolower', array_merge(array_keys($decoded), array_keys($schemas)));
			if (array_intersect($names, ['endpoint', 'endpoints', 'consumer', 'consumers']) !== []) {
				$found[] = substr($file->getPathname(), (strlen(self::ROOT) + 1));
			}
		}

		return $found;
	}

	/**
	 * Shillinq commits no Endpoint or Consumer configuration, and its documentation names the real gateway path and where each piece lives.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/consume-platform-abstractions/spec.md#scenario-public-rest-api-exposure-config-is-refused-as-a-boundary-crossing
	 */
	public function testNoGatewayEndpointOrConsumerConfigurationIsShippedAndThePathIsDocumented(): void {
		$this->assertSame([], $this->gatewayConfigurations(), 'shillinq must not commit an Endpoint or Consumer fragment');

		$page = (string) file_get_contents(self::ROOT . '/docs/api/third-party-rest-access.md');
		$this->assertStringContainsString('/index.php/apps/openconnector/api/endpoint/', $page);
		$this->assertStringContainsString('/index.php/apps/openregister/api/objects/', $page);
		$this->assertStringContainsString('Shillinq ships **no** API controller', $page);
	}//end testNoGatewayEndpointOrConsumerConfigurationIsShippedAndThePathIsDocumented()
}//end class
