<?php

/**
 * Scenario tests for the two stock-move lifecycle guards: a posted move cannot
 * be edited, and a move cannot be posted without a reason.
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

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Shillinq\Lifecycle\StockMoveImmutabilityGuard;
use OCA\Shillinq\Lifecycle\StockMoveReasonGuard;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Proves the stock-move guards refuse a locked edit and a post without a reason.
 */
class StockMoveLedgerGuardScenariosTest extends TestCase
{
    /**
     * Scenario: posted move rejects edits.
     *
     * @return void
     */
    public function testAPostedMoveRefusesAChangeOfQuantityOrUnitCost(): void
    {
        $guard   = new StockMoveImmutabilityGuard(
            $this->createStub(ObjectServiceInterface::class),
            $this->createStub(IAppConfig::class),
            $this->createStub(LoggerInterface::class)
        );
        $posted = ['locked' => true, 'lifecycleState' => 'posted', 'quantity' => 50, 'unitCost' => 12.5];

        $this->assertFalse($guard->rejectLockedEdit(current: $posted, proposed: ['quantity' => 60]));
        $this->assertFalse($guard->rejectLockedEdit(current: $posted, proposed: ['unitCost' => 13.0]));
        $this->assertTrue($guard->rejectLockedEdit(current: $posted, proposed: ['quantity' => 50]));
        $this->assertTrue($guard->rejectLockedEdit(current: ['locked' => false, 'quantity' => 50], proposed: ['quantity' => 60]));
    }

    /**
     * Scenario: reason code is mandatory on post.
     *
     * @return void
     */
    public function testADraftWithoutAMovementReasonCannotBePosted(): void
    {
        $appConfig = $this->createStub(IAppConfig::class);
        $appConfig->method('getValueString')->willReturn('');
        $guard = new StockMoveReasonGuard($appConfig, $this->createStub(LoggerInterface::class));

        $this->assertFalse($guard->requireReasonOnPost(['movementNumber' => 'SM-1', 'movementReason' => null]));
        $this->assertFalse($guard->requireReasonOnPost(['movementNumber' => 'SM-1']));
        $this->assertTrue($guard->requireReasonOnPost(['movementNumber' => 'SM-1', 'movementReason' => 'damaged']));
    }
}
