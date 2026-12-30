<?php

/**
 * Scenario tests for the inventory lot expiry and exhaustion transitions.
 *
 * The lifecycle is declared on the InventoryLot schema of the merged register.
 * These tests read that declaration, so they fail when a transition, its
 * guard condition or its refusal message is dropped or changed.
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
 * Proves the InventoryLot lifecycle guards the expired and exhausted transitions.
 */
class InventoryLotExpiryLifecycleScenariosTest extends TestCase
{
    /**
     * The declared transitions of the InventoryLot lifecycle.
     *
     * @return array<string,array<string,mixed>>
     */
    private function transitions(): array
    {
        return RegisterSchema::schema(slug: 'InventoryLot')['x-openregister-lifecycle']['transitions'];
    }

    /**
     * Scenario: an active lot whose expiry date lies ahead cannot be moved to expired.
     *
     * @return void
     */
    public function testAnActiveLotCannotExpireBeforeItsExpiryDate(): void
    {
        $expire = $this->transitions()['expireFromActive'];

        $this->assertSame(expected: 'active', actual: $expire['from']);
        $this->assertSame(expected: 'expired', actual: $expire['to']);
        $message = $expire['validations']['expiryDateReached']['message'];
        $this->assertStringContainsString(needle: 'expiry date not yet reached', haystack: $message);
        $this->assertStringContainsString(needle: '@now <= expiryDate', haystack: $expire['validations']['expiryDateReached']['condition']);
    }

    /**
     * Scenario: a lot drained to zero moves from active to exhausted, and only a lot with no stock may.
     *
     * @return void
     */
    public function testAnActiveLotIsExhaustedOnlyWhenNoStockIsLeft(): void
    {
        $exhaust = $this->transitions()['exhaust'];

        $this->assertSame(expected: 'active', actual: $exhaust['from']);
        $this->assertSame(expected: 'exhausted', actual: $exhaust['to']);
        $this->assertSame(expected: 'quantity > 0', actual: $exhaust['validations']['quantityZero']['condition']);
    }

    /**
     * The expired and exhausted states are terminal: no transition leaves them.
     *
     * @return void
     */
    public function testNoTransitionLeavesAnExpiredOrExhaustedLot(): void
    {
        foreach ($this->transitions() as $name => $transition) {
            $this->assertNotContains(needle: $transition['from'], haystack: ['expired', 'exhausted'], message: $name);
        }
    }
}
