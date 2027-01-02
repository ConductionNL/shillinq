<?php

/**
 * Scenario test: the barcode fields on InventoryItem are optional.
 *
 * Validates items against the real merged register schema, so an item
 * written before the three barcode fields existed is proven to still save.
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
 * @spec openspec/specs/inventory-barcode-sku/spec.md#req-sku-006-the-inventoryitem-schema-shall-be-patched-with-three-additive-barcode-related-fields
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Scenario;

use OCA\Shillinq\Tests\Unit\Service\Support\RegisterSchema;
use PHPUnit\Framework\TestCase;

/**
 * Proves an InventoryItem without the barcode fields stays valid.
 */
class InventoryItemBarcodeFieldsScenarioTest extends TestCase
{
    /**
     * Scenario: existing products are not affected by the patch.
     *
     * An item with none of skuTemplate, defaultBarcode or barcodeFormat
     * validates, the schema declares all three and requires none of them,
     * and an item that does carry them validates too.
     *
     * @return void
     *
     * @spec openspec/specs/inventory-barcode-sku/spec.md#req-sku-006-the-inventoryitem-schema-shall-be-patched-with-three-additive-barcode-related-fields
     */
    public function testAnItemWithoutTheBarcodeFieldsStillValidates(): void
    {
        $item = ['name' => 'Nike running shirt', 'sku' => 'AP-NK-M-000'];

        $this->assertSame(expected: [], actual: RegisterSchema::errors(slug: 'InventoryItem', object: $item));

        $schema = RegisterSchema::schema(slug: 'InventoryItem');
        foreach (['skuTemplate', 'defaultBarcode', 'barcodeFormat'] as $field) {
            $this->assertArrayHasKey(key: $field, array: $schema['properties'], message: $field . ' is declared');
            $this->assertNotContains(needle: $field, haystack: ($schema['required'] ?? []), message: $field . ' is optional');
        }

        $patched = $item + [
            'skuTemplate'    => 'RETAIL_APPAREL_TEMPLATE',
            'defaultBarcode' => '5410317126589',
            'barcodeFormat'  => 'EAN-13',
        ];
        $this->assertSame(expected: [], actual: RegisterSchema::errors(slug: 'InventoryItem', object: $patched));
    }
}
