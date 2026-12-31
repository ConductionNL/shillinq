<?php

/**
 * Scenario test for what the InventoryLot schema declares for discovery and for its parent product.
 *
 * Both checks read the real merged register schema, the one the app imports
 * into OpenRegister at install time.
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
 * @spec openspec/specs/inventory-lot-batch-expiry/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Scenario;

use OCA\Shillinq\Tests\Unit\Service\Support\RegisterSchema;
use PHPUnit\Framework\TestCase;

/**
 * Proves the InventoryLot schema carries its Schema.org type and points at its parent product.
 */
class InventoryLotSchemaDeclarationScenariosTest extends TestCase
{
    /**
     * Scenario: schema annotation surfaces in MCP discovery output.
     *
     * OpenRegister reads the annotation from the schema, so the schema must declare the lot as a schema:Product.
     *
     * @return void
     */
    public function testInventoryLotDeclaresItselfAsASchemaOrgProduct(): void
    {
        $schema = RegisterSchema::schema(slug: 'InventoryLot');

        $this->assertSame(expected: 'schema:Product', actual: $schema['x-schema-org']);
    }

    /**
     * Scenario: lot resolves its parent product.
     *
     * The lot names its product by id, requires it, and says which register resolves it.
     *
     * @return void
     */
    public function testInventoryLotNamesItsParentProductAsARequiredReference(): void
    {
        $schema = RegisterSchema::schema(slug: 'InventoryLot');

        $this->assertContains(needle: 'productId', haystack: $schema['required']);
        $this->assertSame(expected: 'string', actual: $schema['properties']['productId']['type']);
        $this->assertSame(expected: 'pipelinq', actual: $schema['properties']['productId']['x-external-register']);
    }
}
