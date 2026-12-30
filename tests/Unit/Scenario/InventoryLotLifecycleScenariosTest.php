<?php

/**
 * Scenario tests for the inventory lot quarantine lifecycle.
 *
 * The lifecycle is declared on the InventoryLot schema of the merged register.
 * These tests read that declaration, so they fail when a transition is dropped
 * or pointed at the wrong state.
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
 * Proves the InventoryLot lifecycle declares the quarantine and release transitions.
 */
class InventoryLotLifecycleScenariosTest extends TestCase
{
    /**
     * The declared lifecycle of the InventoryLot schema.
     *
     * @return array<string,mixed>
     */
    private function lifecycle(): array
    {
        return RegisterSchema::schema(slug: 'InventoryLot')['x-openregister-lifecycle'];
    }

    /**
     * Scenario: quarantining a lot moves it from active to quarantined on the lotStatus field.
     *
     * @return void
     */
    public function testAnActiveLotCanBeQuarantined(): void
    {
        $lifecycle = $this->lifecycle();

        $this->assertSame(expected: 'lotStatus', actual: $lifecycle['field']);
        $this->assertSame(expected: 'active', actual: $lifecycle['initialState']);
        $this->assertSame(expected: 'active', actual: $lifecycle['transitions']['quarantine']['from']);
        $this->assertSame(expected: 'quarantined', actual: $lifecycle['transitions']['quarantine']['to']);
    }

    /**
     * Scenario: the operator releases a quarantined lot back to active.
     *
     * @return void
     */
    public function testAQuarantinedLotCanBeReleasedBackToActive(): void
    {
        $release = $this->lifecycle()['transitions']['release'];

        $this->assertSame(expected: 'quarantined', actual: $release['from']);
        $this->assertSame(expected: 'active', actual: $release['to']);
    }
}
