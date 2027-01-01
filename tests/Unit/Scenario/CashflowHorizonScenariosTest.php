<?php

/**
 * Scenarios of bookkeeping-cashflow-13wk that state the shape of the
 * CashflowForecastHorizon schema.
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
 * @spec openspec/specs/bookkeeping-cashflow-13wk/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Scenario;

use OCA\Shillinq\Tests\Unit\Service\Support\RegisterSchema;
use PHPUnit\Framework\TestCase;

/**
 * One test per scenario, over the real merged register.
 */
final class CashflowHorizonScenariosTest extends TestCase
{
    /**
     * Scenario: Schema validation accepts opening saldo breakdown.
     *
     * @return void
     */
    public function testAHorizonWithAnOpeningBalanceBreakdownValidates(): void
    {
        $horizon = [
            'horizonId'        => '3f2b1c1e-0000-4000-8000-000000000001',
            'enterpriseId'     => 'ent-1',
            'administrationId' => 'adm-1',
            'horizonStart'     => '2026-05-25',
            'horizonEnd'       => '2026-08-23',
            'rolledOn'         => '2026-05-25T02:00:00Z',
            'lifecycleState'   => 'active',
            'openingBalance'   => [
                'businessAccount'     => 14820.00,
                'savings_goal_vat'    => 3200.00,
                'savings_goal_ib'     => 5800.00,
                'savings_goal_buffer' => 8200.00,
                'total'               => 32020.00,
            ],
        ];
        $this->assertSame(expected: [], actual: RegisterSchema::errors(slug: 'CashflowForecastHorizon', object: $horizon));

        foreach (['businessAccount', 'savings_goal_vat', 'savings_goal_ib', 'savings_goal_buffer', 'total'] as $bucket) {
            $incomplete = $horizon;
            unset($incomplete['openingBalance'][$bucket]);
            $errors = RegisterSchema::errors(slug: 'CashflowForecastHorizon', object: $incomplete);
            $this->assertNotSame(expected: [], actual: $errors, message: $bucket . ' is required in the opening balance');
        }

        $notABreakdown = array_replace($horizon, ['openingBalance' => 14820.00]);
        $this->assertNotSame(expected: [], actual: RegisterSchema::errors(slug: 'CashflowForecastHorizon', object: $notABreakdown));
    }//end testAHorizonWithAnOpeningBalanceBreakdownValidates()
}//end class
