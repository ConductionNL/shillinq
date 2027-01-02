<?php

/**
 * Scenario test for the stock balance a move list adds up to.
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

use OCA\Shillinq\Service\StockMoveReplay;
use PHPUnit\Framework\TestCase;

/**
 * The quantity a replay of posted moves reports is what the moves add up to.
 */
final class InventoryStockBalanceScenarioTest extends TestCase
{
    /**
     * Scenario: InventoryStock qty reconciles to StockMove balance.
     *
     * Receipts add and issues take, whatever order the moves arrive in, under both valuation methods.
     *
     * @return void
     */
    public function testTheReplayedQuantityIsReceiptsMinusIssues(): void
    {
        $moves = [
            ['movementType' => 'issue', 'quantity' => 5.25, 'postedAt' => '2026-02-01'],
            ['movementType' => 'receipt', 'quantity' => 30, 'unitCost' => 10, 'postedAt' => '2026-01-01'],
            ['movementType' => 'issue', 'quantity' => 10, 'postedAt' => '2026-03-01'],
            ['movementType' => 'receipt', 'quantity' => 35.25, 'unitCost' => 12, 'postedAt' => '2026-01-15'],
        ];

        $replay = new StockMoveReplay();

        foreach (['FIFO', 'average'] as $method) {
            $state = $replay->replay(moves: $moves, method: $method);

            $this->assertEqualsWithDelta(expected: 50.0, actual: $state['quantity'], delta: 0.005, message: $method);
        }
    }
}
