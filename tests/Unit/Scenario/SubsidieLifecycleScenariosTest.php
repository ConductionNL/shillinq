<?php

/**
 * Scenario tests for the Subsidie lifecycle declaration.
 *
 * The lifecycle is declared as schema metadata and enforced by OpenRegister, so each test
 * reads the shipped register and expects the declaration the scenario relies on.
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
 * @spec openspec/specs/bookkeeping-subsidie-verantwoording/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Scenario;

use PHPUnit\Framework\TestCase;

/**
 * Proves the Subsidie lifecycle declares no skip to payout and gates verlening and reclaim on approval.
 */
final class SubsidieLifecycleScenariosTest extends TestCase
{
    /**
     * The transitions of the Subsidie lifecycle.
     *
     * @return array<string,array<string,mixed>> The transitions by name
     */
    private function transitions(): array
    {
        $path     = dirname(path: __DIR__, levels: 3) . '/lib/Settings/shillinq_register.json';
        $register = json_decode(json: (string) file_get_contents($path), associative: true, flags: JSON_THROW_ON_ERROR);

        return $register['components']['schemas']['Subsidie']['x-openregister-lifecycle']['transitions'];
    }//end transitions()

    /**
     * Scenario: A direct aanvraag to uitbetaald skip fails.
     *
     * @return void
     */
    public function testNoTransitionLeadsFromTheRequestStraightToDisbursed(): void
    {
        $fromRequest = [];
        foreach ($this->transitions() as $transition) {
            $this->assertFalse(
                condition: $transition['from'] === 'request' && $transition['to'] === 'disbursed',
                message: 'a direct request to disbursed path is declared'
            );
            if ($transition['from'] === 'request') {
                $fromRequest[] = $transition['to'];
            }
        }

        sort(array: $fromRequest);
        $this->assertSame(expected: ['granted', 'handled'], actual: $fromRequest, message: 'a request can only be granted or handled');
    }//end testNoTransitionLeadsFromTheRequestStraightToDisbursed()

    /**
     * Scenario: Verlening without approval fails.
     *
     * @return void
     */
    public function testVerleningAndReclaimRequireTheApprovalWorkflowWithDualControl(): void
    {
        $transitions = $this->transitions();

        foreach (['verleen', 'terugvorderen'] as $name) {
            $approval = $transitions[$name]['requires']['approval-workflow'] ?? null;
            $this->assertIsArray(actual: $approval, message: $name . ' declares an approval-workflow');
            $this->assertSame(expected: 'subsidie-coordinator-manager-dual-control', actual: $approval['policy']);
        }

        $this->assertArrayNotHasKey(key: 'approval-workflow', array: $transitions['vaststellen']['requires'], message: 'only the two named transitions are gated');
    }//end testVerleningAndReclaimRequireTheApprovalWorkflowWithDualControl()
}//end class
