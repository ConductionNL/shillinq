<?php

/**
 * Scenario test for the inventory lot schema accepting a minimal lot.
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
 * Proves the InventoryLot schema accepts a lot that carries only its required fields.
 */
class InventoryLotAcceptanceScenariosTest extends TestCase
{
    /**
     * A lot that carries only the required fields.
     *
     * @return array<string,mixed>
     */
    private function minimalLot(): array
    {
        return ['lotNumber' => 'LOT-2026-001', 'productId' => 'prod-1', 'quantity' => 240, 'lotStatus' => 'active'];
    }

    /**
     * Scenario: schema validator accepts a minimal lot.
     *
     * @return void
     */
    public function testInventoryLotAcceptsAMinimalLot(): void
    {
        $this->assertSame(expected: [], actual: RegisterSchema::errors(slug: 'InventoryLot', object: $this->minimalLot()));
    }

    /**
     * Each identifying field of the minimal lot is required: without it the lot is refused and the error names it.
     *
     * @return void
     */
    public function testInventoryLotRefusesAMinimalLotThatLacksARequiredField(): void
    {
        foreach (['lotNumber', 'productId', 'quantity'] as $field) {
            $lot = $this->minimalLot();
            unset($lot[$field]);

            $errors = RegisterSchema::errors(slug: 'InventoryLot', object: $lot);

            $this->assertNotSame(expected: [], actual: $errors, message: $field . ' is required');
            $this->assertStringContainsString(needle: $field, haystack: (string) json_encode($errors));
        }
    }

    /**
     * Scenario: the lot schema carries the Schema.org type the discovery output exposes.
     *
     * @return void
     */
    public function testInventoryLotDeclaresTheSchemaOrgProductType(): void
    {
        $schema = RegisterSchema::schema(slug: 'InventoryLot');

        $this->assertSame(expected: 'schema:Product', actual: $schema['x-schema-org']);
    }
}
