<?php

/**
 * The convert action on the requisition detail page is a plain API call.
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
 * @spec openspec/specs/purchase-requisition/spec.md#requirement-req-req-006
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * The generic lifecycle engine can only flip `statusCode`, so converting a requisition must go to
 * the controller that creates the purchase order.
 */
class RequisitionConvertActionManifestTest extends TestCase {

	/**
	 * The convert action of the RequisitionDetail page is an api-call to the dedicated endpoint.
	 *
	 * @return void
	 */
	public function testConvertIsAnApiCallToTheDedicatedEndpointNotALifecycleTransition(): void {
		$manifest = json_decode((string) file_get_contents(dirname(__DIR__, 3) . '/src/manifest.json'), true, 512, JSON_THROW_ON_ERROR);

		$pages = array_values(array_filter($manifest['pages'], static fn (array $page): bool => $page['id'] === 'RequisitionDetail'));
		self::assertCount(1, $pages, 'RequisitionDetail must be declared once');

		$actions = $pages[0]['config']['actions'] ?? [];
		$convert = array_values(array_filter($actions, static fn (array $action): bool => $action['id'] === 'convert-to-purchase-order'));
		self::assertCount(1, $convert, 'the convert action must be declared once');

		self::assertSame('api-call', $convert[0]['type']);
		self::assertSame('/apps/shillinq/api/requisitions/@objectId/convert', $convert[0]['url']);
		self::assertSame('POST', $convert[0]['method']);
		self::assertNotSame('lifecycle-transition', $convert[0]['type']);
	}//end testConvertIsAnApiCallToTheDedicatedEndpointNotALifecycleTransition()
}//end class
