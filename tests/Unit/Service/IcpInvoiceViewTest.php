<?php

/**
 * IcpInvoiceViewTest — the ICP invoice view keeps the values it renders.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\Shillinq\Service\IcpInvoiceView;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Service\IcpInvoiceView.
 */
#[CoversClass(IcpInvoiceView::class)]
final class IcpInvoiceViewTest extends TestCase {

	/**
	 * The constructed values are kept.
	 *
	 * @return void
	 */
	public function testKeepsAllValues(): void {
		$view = new IcpInvoiceView(
			invoice: ['id' => 'inv-1'],
			customerName: 'Buyer BV',
			sellerName: 'Seller BV',
			sellerVatId: 'NL001',
			buyerVatId: 'DE002',
			treatAsIcp: true,
			supplyType: 'T',
			triangulation: false,
		);

		self::assertSame(expected: ['id' => 'inv-1'], actual: $view->invoice);
		self::assertSame(expected: 'Buyer BV', actual: $view->customerName);
		self::assertSame(expected: 'Seller BV', actual: $view->sellerName);
		self::assertSame(expected: 'NL001', actual: $view->sellerVatId);
		self::assertSame(expected: 'DE002', actual: $view->buyerVatId);
		self::assertTrue(condition: $view->treatAsIcp);
		self::assertSame(expected: 'T', actual: $view->supplyType);
		self::assertFalse(condition: $view->triangulation);
	}//end testKeepsAllValues()
}//end class
