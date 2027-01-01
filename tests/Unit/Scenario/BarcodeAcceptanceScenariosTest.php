<?php

/**
 * Scenario test for the Barcode schema accepting a minimal barcode.
 *
 * The payload is validated against the real merged register schema, and each
 * required field is taken away in turn, so the acceptance is proven to depend
 * on exactly the fields the schema requires.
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
 * @spec openspec/specs/inventory-barcode-sku/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Scenario;

use OCA\Shillinq\Tests\Unit\Service\Support\RegisterSchema;
use PHPUnit\Framework\TestCase;

/**
 * Proves the Barcode schema accepts a barcode that carries only its required fields.
 */
class BarcodeAcceptanceScenariosTest extends TestCase
{
    /**
     * A barcode that carries only the required fields.
     *
     * @return array<string,mixed>
     */
    private function minimalBarcode(): array
    {
        return [
            'barcode'     => '5410317126589',
            'barcodeType' => 'EAN',
            'format'      => 'EAN-13',
            'productId'   => 'prod-1',
            'uomCode'     => 'EA',
            'quantity'    => 1,
        ];
    }

    /**
     * Scenario: schema validator accepts a minimal barcode.
     *
     * @return void
     */
    public function testBarcodeAcceptsAMinimalBarcode(): void
    {
        $this->assertSame(expected: [], actual: RegisterSchema::errors(slug: 'Barcode', object: $this->minimalBarcode()));
    }

    /**
     * Scenario: barcode resolves its parent InventoryItem.
     *
     * The barcode names its product by id, requires it, and says which register resolves it;
     * productSku survives only as a read-only alias, so it cannot point anywhere else.
     *
     * @spec openspec/specs/inventory-barcode-sku/spec.md#scenario-barcode-resolves-its-parent-inventoryitem
     *
     * @return void
     */
    public function testBarcodeNamesItsParentProductAsARequiredReference(): void
    {
        $schema = RegisterSchema::schema(slug: 'Barcode');

        $this->assertContains(needle: 'productId', haystack: $schema['required']);
        $this->assertSame(expected: 'string', actual: $schema['properties']['productId']['type']);
        $this->assertSame(expected: 'pipelinq', actual: $schema['properties']['productId']['x-external-register']);
        $this->assertNotContains(needle: 'productSku', haystack: $schema['required']);
        $this->assertTrue(condition: $schema['properties']['productSku']['readOnly']);
    }

    /**
     * Each identifying field of the minimal barcode is required: without it the barcode is refused and the error names it.
     *
     * @return void
     */
    public function testBarcodeRefusesAMinimalBarcodeThatLacksARequiredField(): void
    {
        foreach (['barcode', 'barcodeType', 'format', 'productId', 'uomCode', 'quantity'] as $field) {
            $barcode = $this->minimalBarcode();
            unset($barcode[$field]);

            $errors = RegisterSchema::errors(slug: 'Barcode', object: $barcode);

            $this->assertNotSame(expected: [], actual: $errors, message: $field . ' is required');
            $this->assertStringContainsString(needle: $field, haystack: (string) json_encode($errors));
        }
    }
}
