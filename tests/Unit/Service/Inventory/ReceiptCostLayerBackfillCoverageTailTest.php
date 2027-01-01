<?php

/**
 * Coverage tail tests for ReceiptCostLayerBackfill.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service\Inventory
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

namespace OCA\Shillinq\Tests\Unit\Service\Inventory;

use OCA\Shillinq\Service\Inventory\ReceiptCostLayerBackfill;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * A move without id or movement number has no posted COGS.
 */
#[CoversClass(\OCA\Shillinq\Service\Inventory\ReceiptCostLayerBackfill::class)]
final class ReceiptCostLayerBackfillCoverageTailTest extends TestCase {

	/**
	 * A move without id or movement number has no posted COGS.
	 *
	 * @return void
	 */
	public function testMoveWithoutReferenceHasNoPostedCogs(): void {
		$subject = (new ReflectionClass(ReceiptCostLayerBackfill::class))->newInstanceWithoutConstructor();
		$method  = new ReflectionMethod($subject, 'postedCogsCents');
		$this->assertSame(0, $method->invoke($subject, ['quantity' => 3]));
	}
}
