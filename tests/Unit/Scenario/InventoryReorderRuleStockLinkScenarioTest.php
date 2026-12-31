<?php

/**
 * Scenario test for the link between a reorder rule and its inventory stock record.
 *
 * The link is declared on the InventoryReorderRule schema of the merged register.
 * This test reads that declaration, so it fails when the stock id stops being a
 * required field of the rule or the low-stock aggregation stops reading the
 * stock record the rule points at.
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
 * @spec openspec/specs/inventory-reorder-automation/spec.md#scenario-reorder-rule-references-existing-inventory-stock-location
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Scenario;

use OCA\Shillinq\Tests\Unit\Service\Support\RegisterSchema;
use PHPUnit\Framework\TestCase;

/**
 * Proves a reorder rule carries the id of the inventory stock record it applies to.
 */
class InventoryReorderRuleStockLinkScenarioTest extends TestCase
{
    /**
     * Scenario: a reorder rule carries inventoryStockId, and the stock it names is the one its trigger reads.
     *
     * @return void
     */
    public function testAReorderRuleCarriesTheIdOfItsInventoryStock(): void
    {
        $schema = RegisterSchema::schema(slug: 'InventoryReorderRule');

        $this->assertContains(needle: 'inventoryStockId', haystack: $schema['required']);
        $this->assertSame(expected: 'string', actual: $schema['properties']['inventoryStockId']['type']);
        $this->assertStringContainsString(needle: 'InventoryStock', haystack: $schema['properties']['inventoryStockId']['description']);

        $trigger = $schema['x-openregister-aggregations']['lowStockTrigger'];
        $this->assertSame(expected: 'InventoryStock', actual: $trigger['source']);
        $this->assertSame(expected: ['field' => 'id', 'equals' => '{inventoryStockId}'], actual: $trigger['filter']);
    }
}
