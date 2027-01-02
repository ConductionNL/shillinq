<?php

/**
 * Scenario test for the InventoryValuation schema accepting a minimal valuation record.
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
 * @spec openspec/specs/inventory-valuation-fifo-avg/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Scenario;

use OCA\Shillinq\Tests\Unit\Service\Support\RegisterSchema;
use PHPUnit\Framework\TestCase;

/**
 * Proves the InventoryValuation schema accepts a valuation record that carries only its required fields.
 */
class InventoryValuationAcceptanceScenariosTest extends TestCase
{
    /**
     * A valuation record that carries only the required fields.
     *
     * @return array<string,mixed>
     */
    private function minimalValuation(): array
    {
        return [
            'quantity'         => 50,
            'unitCost'         => 12.5,
            'totalValue'       => 625,
            'valuationMethod'  => 'FIFO',
            'date'             => '2026-05-01T00:00:00Z',
            'status'           => 'active',
            'administrationId' => 'adm-1',
        ];
    }

    /**
     * Scenario: schema validator accepts a minimal valuation record.
     *
     * @return void
     */
    public function testInventoryValuationAcceptsAMinimalValuationRecord(): void
    {
        $this->assertSame(expected: [], actual: RegisterSchema::errors(slug: 'InventoryValuation', object: $this->minimalValuation()));
    }

    /**
     * Each field of the minimal valuation record is required: without it the record is refused and the error names it.
     *
     * @return void
     */
    public function testInventoryValuationRefusesAValuationRecordThatLacksARequiredField(): void
    {
        foreach (['quantity', 'unitCost', 'totalValue', 'valuationMethod', 'date', 'administrationId'] as $field) {
            $valuation = $this->minimalValuation();
            unset($valuation[$field]);

            $errors = RegisterSchema::errors(slug: 'InventoryValuation', object: $valuation);

            $this->assertNotSame(expected: [], actual: $errors, message: $field . ' is required');
            $this->assertStringContainsString(needle: $field, haystack: (string) json_encode($errors));
        }
    }
}
