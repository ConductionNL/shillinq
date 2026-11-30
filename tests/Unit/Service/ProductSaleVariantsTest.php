<?php

/**
 * Unit tests for ProductSaleVariants.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-30-invoice-line-product-variant/specs/shillinq-invoice-quick-draft/spec.md#requirement-req-iqd-010-a-quick-draft-line-can-be-picked-from-the-product-master-with-its-variant
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\Shillinq\Service\ProductSaleVariants;
use PHPUnit\Framework\TestCase;

/**
 * The variants an invoice line can sell.
 */
class ProductSaleVariantsTest extends TestCase {

	/**
	 * An active variant with a code is listed with its own price; one without a
	 * price takes the product's; an inactive one and one without a code are left out.
	 *
	 * @return void
	 */
	public function testOnlyActiveCodedVariantsAreSoldAndAMissingPriceTakesTheProducts(): void {
		$sale = (new ProductSaleVariants())->forSale(
			variants: [
				['sku' => 'WS-M', 'name' => 'Maat M', 'unitPrice' => '12.5', 'attributes' => ['Maat' => 'M']],
				['sku' => ' WS-L ', 'attributes' => 'not a map'],
				['sku' => 'WS-XL', 'status' => 'inactive', 'unitPrice' => 20],
				['name' => 'No code', 'unitPrice' => 9],
				['sku' => ''],
				'not a variant',
			],
			productPrice: 10.0
		);

		self::assertSame(
			expected: [
				['sku' => 'WS-M', 'name' => 'Maat M', 'unitPrice' => 12.5, 'attributes' => ['Maat' => 'M']],
				['sku' => 'WS-L', 'name' => 'WS-L', 'unitPrice' => 10.0, 'attributes' => []],
			],
			actual: $sale
		);

	}//end testOnlyActiveCodedVariantsAreSoldAndAMissingPriceTakesTheProducts()

	/**
	 * A product without a variants list sells no variant.
	 *
	 * @return void
	 */
	public function testAProductWithoutVariantsSellsNone(): void {
		self::assertSame(expected: [], actual: (new ProductSaleVariants())->forSale(variants: null, productPrice: 10.0));
		self::assertSame(expected: [], actual: (new ProductSaleVariants())->forSale(variants: 'WS-M', productPrice: null));

	}//end testAProductWithoutVariantsSellsNone()
}//end class
