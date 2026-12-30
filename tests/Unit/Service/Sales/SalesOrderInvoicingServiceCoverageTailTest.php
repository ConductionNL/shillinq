<?php

/**
 * Coverage tail tests for SalesOrderInvoicingService.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service\Sales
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

namespace OCA\Shillinq\Tests\Unit\Service\Sales;

use OCA\Shillinq\Service\Sales\SalesOrderInvoicingService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * Order state after a partial invoice, and non-numeric amounts.
 */
#[CoversClass(\OCA\Shillinq\Service\Sales\SalesOrderInvoicingService::class)]
#[UsesClass(\OCA\Shillinq\Support\Cents::class)]
final class SalesOrderInvoicingServiceCoverageTailTest extends TestCase {

	/**
	 * A line left out of the invoice with quantity remaining keeps the order partly invoiced.
	 *
	 * @return void
	 */
	public function testStateAfterWithUninvoicedRemainingLineIsPartlyInvoiced(): void {
		$method = new ReflectionMethod(SalesOrderInvoicingService::class, 'stateAfter');
		$lines  = [
			['id' => 'a', 'quantity' => 2, 'invoicedQuantity' => 2],
			['id' => 'b', 'quantity' => 3, 'invoicedQuantity' => 1],
		];
		$this->assertSame('partly-invoiced', $method->invoke(null, $lines, ['a']));
		$this->assertSame('invoiced', $method->invoke(null, $lines, ['a', 'b']));
	}

	/**
	 * A non-numeric amount converts to zero cents.
	 *
	 * @return void
	 */
	public function testCentsOfNonNumericIsZero(): void {
		$method = new ReflectionMethod(SalesOrderInvoicingService::class, 'cents');
		$this->assertSame(0, $method->invoke(null, 'abc'));
		$this->assertSame(0, $method->invoke(null, null));
		$this->assertSame(1250, $method->invoke(null, '12.50'));
	}
}
