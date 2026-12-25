<?php

/**
 * DeliveryStatusUpdateTest — a delivery status update keeps its four values.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Listener;

use OCA\Shillinq\Listener\DeliveryStatusUpdate;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Listener\DeliveryStatusUpdate.
 */
#[CoversClass(DeliveryStatusUpdate::class)]
final class DeliveryStatusUpdateTest extends TestCase {

	/**
	 * The constructed values are kept.
	 *
	 * @return void
	 */
	public function testKeepsAllValues(): void {
		$update = new DeliveryStatusUpdate(objectUri: 'uri-1', status: 'delivered', detail: 'ok', transmissionId: 'tx-9');

		self::assertSame(expected: 'uri-1', actual: $update->objectUri);
		self::assertSame(expected: 'delivered', actual: $update->status);
		self::assertSame(expected: 'ok', actual: $update->detail);
		self::assertSame(expected: 'tx-9', actual: $update->transmissionId);
	}//end testKeepsAllValues()
}//end class
