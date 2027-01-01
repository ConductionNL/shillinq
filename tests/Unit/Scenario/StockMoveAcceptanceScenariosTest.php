<?php

/**
 * Scenario test for the StockMove schema accepting a minimal receipt movement.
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
 * @spec openspec/specs/inventory-stock-movement-ledger/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Scenario;

use OCA\Shillinq\Tests\Unit\Service\Support\RegisterSchema;
use PHPUnit\Framework\TestCase;

/**
 * Proves the StockMove schema accepts a receipt movement that carries its required fields.
 */
class StockMoveAcceptanceScenariosTest extends TestCase
{
    /**
     * A receipt movement that carries the required fields and a destination.
     *
     * @return array<string,mixed>
     */
    private function minimalReceipt(): array
    {
        return [
            'movementNumber'        => 'SM-2026-0001',
            'itemId'                => 'prod-123',
            'quantity'              => 100,
            'unitCost'              => 12.5,
            'movementType'          => 'receipt',
            'destinationLocationId' => 'loc-warehouse-01',
            'movementReason'        => 'normal',
            'draftedAt'             => '2026-05-01T08:00:00Z',
            'administrationId'      => 'adm-1',
            'lifecycleState'        => 'draft',
        ];
    }

    /**
     * Scenario: schema validator accepts a minimal receipt movement.
     *
     * @return void
     */
    public function testStockMoveAcceptsAMinimalReceipt(): void
    {
        $this->assertSame(expected: [], actual: RegisterSchema::errors(slug: 'StockMove', object: $this->minimalReceipt()));
    }

    /**
     * Each field of the minimal receipt movement is required: without it the movement is refused and the error names it.
     *
     * @return void
     */
    public function testStockMoveRefusesAReceiptThatLacksARequiredField(): void
    {
        foreach (['movementNumber', 'itemId', 'quantity', 'unitCost', 'movementType', 'draftedAt', 'administrationId'] as $field) {
            $receipt = $this->minimalReceipt();
            unset($receipt[$field]);

            $errors = RegisterSchema::errors(slug: 'StockMove', object: $receipt);

            $this->assertNotSame(expected: [], actual: $errors, message: $field . ' is required');
            $this->assertStringContainsString(needle: $field, haystack: (string) json_encode($errors));
        }
    }
}
