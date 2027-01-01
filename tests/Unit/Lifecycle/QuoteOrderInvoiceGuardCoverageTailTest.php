<?php

/**
 * Coverage tail tests for QuoteOrderInvoiceGuard.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Lifecycle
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

namespace OCA\Shillinq\Tests\Unit\Lifecycle;

use OCA\Shillinq\Lifecycle\QuoteOrderInvoiceGuard;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * A delivery whose lines are not a list is not blocked on stock.
 */
#[CoversClass(\OCA\Shillinq\Lifecycle\QuoteOrderInvoiceGuard::class)]
final class QuoteOrderInvoiceGuardCoverageTailTest extends TestCase {

	/**
	 * A delivery whose lines are not a list is not blocked on stock.
	 *
	 * @return void
	 */
	public function testNonArrayLinesAreTreatedAsAvailable(): void {
		$subject = (new ReflectionClass(QuoteOrderInvoiceGuard::class))->newInstanceWithoutConstructor();
		$method  = new ReflectionMethod($subject, 'deliveryStockAvailable');
		$this->assertTrue($method->invoke($subject, ['administrationId' => 'adm-1', 'lines' => 'not-a-list']));
	}
}
