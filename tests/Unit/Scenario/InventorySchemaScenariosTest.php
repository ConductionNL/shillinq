<?php

/**
 * Scenario tests for the inventory schema validation scenarios.
 *
 * Each scenario names a payload the schema must refuse. The test validates that
 * payload against the real merged register schema, starting from an otherwise
 * valid object, so the refusal is proven to come from the one field the
 * scenario names.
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
 * Proves the inventory schemas refuse the values their specs name.
 */
class InventorySchemaScenariosTest extends TestCase
{
    /**
     * A Barcode that satisfies every required field.
     *
     * @return array<string,mixed>
     */
    private function barcode(): array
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
     * Whether the errors name the given field.
     *
     * @param array<string,mixed> $errors The formatted validation errors
     * @param string              $field  The field name
     *
     * @return bool
     */
    private function names(array $errors, string $field): bool
    {
        return str_contains(haystack: (string) json_encode($errors), needle: $field);
    }

    /**
     * Scenario: schema validator rejects an unknown barcodeType.
     *
     * @return void
     */
    public function testBarcodeRefusesAnUnknownBarcodeType(): void
    {
        $this->assertSame(expected: [], actual: RegisterSchema::errors(slug: 'Barcode', object: $this->barcode()), message: 'base is valid');

        $errors = RegisterSchema::errors(slug: 'Barcode', object: ['barcodeType' => 'UNKNOWN'] + $this->barcode());

        $this->assertNotSame(expected: [], actual: $errors);
        $this->assertTrue(condition: $this->names(errors: $errors, field: 'barcodeType'));
    }

    /**
     * Scenario: schema validator rejects negative or zero quantity.
     *
     * @return void
     */
    public function testBarcodeRefusesAQuantityBelowOne(): void
    {
        $errors = RegisterSchema::errors(slug: 'Barcode', object: ['quantity' => 0] + $this->barcode());

        $this->assertNotSame(expected: [], actual: $errors);
        $this->assertTrue(condition: $this->names(errors: $errors, field: 'quantity'));
    }

    /**
     * Scenario: schema validator rejects a negative lot quantity and an unknown lotStatus.
     *
     * @return void
     */
    public function testInventoryLotRefusesANegativeQuantityAndAnUnknownStatus(): void
    {
        $lot = ['lotNumber' => 'LOT-2026-001', 'productId' => 'prod-1', 'quantity' => 240, 'lotStatus' => 'active'];
        $this->assertSame(expected: [], actual: RegisterSchema::errors(slug: 'InventoryLot', object: $lot), message: 'the base object is valid');

        $negative = RegisterSchema::errors(slug: 'InventoryLot', object: ['quantity' => -5] + $lot);
        $this->assertNotSame(expected: [], actual: $negative);
        $this->assertTrue(condition: $this->names(errors: $negative, field: 'quantity'));

        $unknown = RegisterSchema::errors(slug: 'InventoryLot', object: ['lotStatus' => 'damaged'] + $lot);
        $this->assertNotSame(expected: [], actual: $unknown);
        $this->assertTrue(condition: $this->names(errors: $unknown, field: 'lotStatus'));
    }

    /**
     * Scenario: schema validator rejects an unknown valuationMethod.
     *
     * @return void
     */
    public function testInventoryValuationRefusesLifo(): void
    {
        $valuation = [
            'quantity'         => 50,
            'unitCost'         => 12.5,
            'totalValue'       => 625,
            'valuationMethod'  => 'FIFO',
            'date'             => '2026-05-01T00:00:00Z',
            'status'           => 'active',
            'administrationId' => 'adm-1',
        ];
        $this->assertSame(expected: [], actual: RegisterSchema::errors(slug: 'InventoryValuation', object: $valuation), message: 'base is valid');

        $errors = RegisterSchema::errors(slug: 'InventoryValuation', object: ['valuationMethod' => 'LIFO'] + $valuation);

        $this->assertNotSame(expected: [], actual: $errors);
        $this->assertTrue(condition: $this->names(errors: $errors, field: 'valuationMethod'));
    }

    /**
     * Scenario: schema rejects negative counted quantities.
     *
     * @return void
     */
    public function testCycleCountLineRefusesANegativeCountedQuantity(): void
    {
        $line = [
            'lineId'           => 'CC-2026-05-00001-001',
            'countId'          => 'CC-2026-05-00001',
            'sku'              => 'SKU-1',
            'locationId'       => 'loc-1',
            'expectedQuantity' => 10,
            'unitCost'         => 4.5,
            'administrationId' => 'adm-1',
            'countedQuantity'  => 3,
        ];
        $this->assertSame(expected: [], actual: RegisterSchema::errors(slug: 'InventoryCycleCountLine', object: $line), message: 'base is valid');

        $errors = RegisterSchema::errors(slug: 'InventoryCycleCountLine', object: ['countedQuantity' => -5] + $line);

        $this->assertNotSame(expected: [], actual: $errors);
        $this->assertTrue(condition: $this->names(errors: $errors, field: 'countedQuantity'));
    }
    /**
     * Scenario: schema validator accepts a minimal full count.
     *
     * @return void
     */
    public function testCycleCountAcceptsAMinimalFullCount(): void
    {
        $count = [
            'countId'          => 'CC-2026-05-00001',
            'countDate'        => '2026-05-20',
            'initiatedBy'      => 'user-1',
            'countType'        => 'full',
            'state'            => 'draft',
            'administrationId' => 'adm-1',
        ];

        $this->assertSame(expected: [], actual: RegisterSchema::errors(slug: 'InventoryCycleCount', object: $count));

        $schema = RegisterSchema::schema(slug: 'InventoryCycleCount');
        $this->assertNotContains(needle: 'expectedValue', haystack: $schema['required'], message: 'the expected value is not required');
        $this->assertNotContains(needle: 'countedValue', haystack: $schema['required'], message: 'the counted value is not required');
    }

    /**
     * Scenario: schema validator accepts a minimal reorder rule.
     *
     * @return void
     */
    public function testReorderRuleAcceptsAMinimalRule(): void
    {
        $rule = [
            'inventoryStockId' => 'stock-1',
            'minimumLevel'     => 10,
            'maximumLevel'     => 100,
            'reorderPoint'     => 25,
            'reorderQuantity'  => 50,
            'lifecycleState'   => 'active',
            'administrationId' => 'adm-1',
        ];

        $this->assertSame(expected: [], actual: RegisterSchema::errors(slug: 'InventoryReorderRule', object: $rule));

        $properties = RegisterSchema::schema(slug: 'InventoryReorderRule')['properties'];
        $this->assertFalse(condition: $properties['autoPurchaseOrder']['default'], message: 'autoPurchaseOrder defaults to false');
    }
    /**
     * Scenario: a reorder rule references an existing inventory stock record.
     *
     * @return void
     */
    public function testReorderRuleCarriesTheIdOfItsStockRecord(): void
    {
        $rule = [
            'inventoryStockId'  => 'stock-amsterdam-sku-001',
            'minimumLevel'      => 10,
            'maximumLevel'      => 100,
            'reorderPoint'      => 25,
            'reorderQuantity'   => 50,
            'autoPurchaseOrder' => false,
            'lifecycleState'    => 'active',
            'administrationId'  => 'adm-1',
        ];

        $this->assertSame(expected: [], actual: RegisterSchema::errors(slug: 'InventoryReorderRule', object: $rule));

        $schema = RegisterSchema::schema(slug: 'InventoryReorderRule');
        $this->assertSame(expected: 'string', actual: $schema['properties']['inventoryStockId']['type']);
        $this->assertContains(needle: 'inventoryStockId', haystack: $schema['required']);

        unset($rule['inventoryStockId']);
        $this->assertTrue(
            condition: $this->names(errors: RegisterSchema::errors(slug: 'InventoryReorderRule', object: $rule), field: 'inventoryStockId'),
            message: 'a rule without the id of its stock record is refused'
        );
    }

    /**
     * Scenario: the SKU template file structure is valid JSON.
     *
     * @return void
     */
    public function testSkuTemplateFileIsValidJsonWithTheRequiredFields(): void
    {
        $path    = dirname(path: __DIR__, levels: 3) . '/lib/Settings/sku-templates.json';
        $decoded = json_decode(json: (string) file_get_contents($path), associative: true, flags: JSON_THROW_ON_ERROR);

        $this->assertNotEmpty(actual: $decoded['templates']);
        foreach ($decoded['templates'] as $template) {
            foreach (['templateId', 'pattern', 'rules'] as $field) {
                $this->assertArrayHasKey(key: $field, array: $template, message: (string) ($template['templateId'] ?? 'template'));
            }
        }
    }
}
