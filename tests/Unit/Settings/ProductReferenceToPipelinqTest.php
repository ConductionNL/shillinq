<?php

/**
 * Stock rows and barcodes reference the pipelinq product master by id.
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
 * @spec openspec/specs/shillinq-product-vendor-to-pipelinq/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * The product definition lives in pipelinq, so the shipped schemas keep only a
 * required `productId` that points into pipelinq's register, never a local
 * product definition.
 */
class ProductReferenceToPipelinqTest extends TestCase {
	use ShippedRegisterAuthorization;

	/**
	 * A stock row persists the pipelinq product id and nothing of the definition.
	 *
	 * @return void
	 */
	public function testAStockRowReferencesAPipelinqProductById(): void {
		$stock = $this->shippedSchemas()['InventoryStock'];

		$this->assertProductReference(schema: $stock, name: 'InventoryStock');
		foreach (['productName', 'sku', 'price', 'description'] as $definition) {
			self::assertArrayNotHasKey(key: $definition, array: $stock['properties'], message: "InventoryStock must not author product $definition");
		}
	}//end testAStockRowReferencesAPipelinqProductById()

	/**
	 * A barcode resolves to a product id of pipelinq, not to a local product row.
	 *
	 * @return void
	 */
	public function testABarcodeResolvesToAPipelinqProductId(): void {
		$schemas = $this->shippedSchemas();

		$this->assertProductReference(schema: $schemas['Barcode'], name: 'Barcode');
		self::assertArrayNotHasKey(key: 'Product', array: $schemas, message: 'no local Product row for a barcode to resolve to');
	}//end testABarcodeResolvesToAPipelinqProductId()

	/**
	 * The schema requires `productId` and marks it as a reference into the pipelinq register.
	 *
	 * @param array<string,mixed> $schema The merged schema.
	 * @param string              $name   Schema name, for messages.
	 *
	 * @return void
	 */
	private function assertProductReference(array $schema, string $name): void {
		self::assertContains(needle: 'productId', haystack: $schema['required'] ?? [], message: "$name requires productId");
		$property = ($schema['properties']['productId'] ?? []);
		self::assertSame(expected: 'string', actual: $property['type'] ?? null, message: "$name.productId type");
		self::assertSame(expected: 'pipelinq', actual: $property['x-external-register'] ?? null, message: "$name.productId points into pipelinq");
	}//end assertProductReference()
}//end class
