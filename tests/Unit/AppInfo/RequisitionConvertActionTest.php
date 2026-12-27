<?php

/**
 * Unit test for the convert action on the RequisitionDetail page.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Converting a requisition is a dedicated controller call, not a lifecycle
 * transition: the manifest action must call the convert endpoint and that
 * endpoint must be a registered POST route. The route table is read as
 * source text, as PlatformPropertiesTest does, because including
 * `appinfo/routes.php` needs routes the unit bootstrap does not load.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\AppInfo
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/purchase-requisition/spec.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\AppInfo;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * The convert-to-purchase-order action calls the dedicated convert endpoint.
 */
#[CoversNothing]
class RequisitionConvertActionTest extends TestCase {

	/**
	 * The action is an api-call to the convert route, not a lifecycle transition.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/purchase-requisition/spec.md#scenario-manifest-json-wires-convert-as-a-custom-action-not-a-lifecycle-transition
	 */
	public function testConvertIsAnApiCallToTheDedicatedEndpoint(): void {
		$manifest = json_decode((string) file_get_contents(__DIR__.'/../../../src/manifest.json'), true, 512, JSON_THROW_ON_ERROR);
		$pages    = array_values(array_filter($manifest['pages'], static fn (array $page): bool => ($page['id'] ?? '') === 'RequisitionDetail'));
		self::assertCount(1, $pages);

		$actions = array_values(array_filter(
			($pages[0]['actions'] ?? $pages[0]['config']['actions'] ?? []),
			static fn (array $action): bool => ($action['id'] ?? '') === 'convert-to-purchase-order'
		));
		self::assertCount(1, $actions);
		self::assertSame('api-call', $actions[0]['type']);
		self::assertSame('POST', $actions[0]['method']);
		self::assertSame('/apps/shillinq/api/requisitions/@objectId/convert', $actions[0]['url']);

		$routes = (string) file_get_contents(__DIR__.'/../../../appinfo/routes.php');
		self::assertStringContainsString("['name' => 'requisition#convert', 'url' => '/api/requisitions/{id}/convert', 'verb' => 'POST']", $routes);
	}//end testConvertIsAnApiCallToTheDedicatedEndpoint()
}//end class
