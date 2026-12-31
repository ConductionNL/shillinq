<?php

/**
 * Scenario test for the reorder rule's reference to the stock record it watches.
 *
 * The rule is validated against the real merged register schema, so the
 * reference is proven to be required and to name the stock record by id.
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
 * @spec openspec/specs/inventory-reorder-automation/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Scenario;

use OCA\Shillinq\Tests\Unit\Service\Support\RegisterSchema;
use PHPUnit\Framework\TestCase;

/**
 * Proves an InventoryReorderRule must carry the id of its InventoryStock record.
 */
class InventoryReorderRuleStockReferenceScenarioTest extends TestCase
{
    /**
     * A rule for one stock entry, with every required field.
     *
     * @return array<string,mixed>
     */
    private function ruleForStock(): array
    {
        return [
            'inventoryStockId'  => 'stock-amsterdam-sku-001',
            'minimumLevel'      => 20,
            'maximumLevel'      => 200,
            'reorderPoint'      => 50,
            'reorderQuantity'   => 100,
            'autoPurchaseOrder' => false,
            'lifecycleState'    => 'active',
            'administrationId'  => 'adm-1',
        ];
    }

    /**
     * Scenario: reorder rule references existing inventory stock location.
     *
     * @return void
     */
    public function testAReorderRuleCarriesTheIdOfItsStockRecord(): void
    {
        $this->assertSame(expected: [], actual: RegisterSchema::errors(slug: 'InventoryReorderRule', object: $this->ruleForStock()));

        $rule = $this->ruleForStock();
        unset($rule['inventoryStockId']);
        $errors = RegisterSchema::errors(slug: 'InventoryReorderRule', object: $rule);

        $this->assertNotSame(expected: [], actual: $errors);
        $this->assertStringContainsString(needle: 'inventoryStockId', haystack: (string) json_encode($errors));

        $rule['inventoryStockId'] = 42;
        $this->assertNotSame(expected: [], actual: RegisterSchema::errors(slug: 'InventoryReorderRule', object: $rule));
    }
}
