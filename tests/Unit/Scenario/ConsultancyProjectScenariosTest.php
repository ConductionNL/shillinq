<?php

/**
 * Scenarios of bookkeeping-consultancy-project-accounting that state the shape
 * of the Project schema (the `engagement` schema of the register).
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
 * @spec openspec/specs/bookkeeping-consultancy-project-accounting/spec.md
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
final class ConsultancyProjectScenariosTest extends TestCase
{
    /**
     * Scenario: A minimal project validates.
     *
     * @return void
     */
    public function testAMinimalProjectValidatesAndNeedsItsIdentifyingFields(): void
    {
        $project = [
            'administrationId'     => 'mkb-a',
            'projectNumber'        => 'PRJ-2026-001',
            'name'                 => 'OR-rollout client X',
            'customerId'           => 'cust-1',
            'state'                => 'active',
            'totalContractValue'   => 100000,
            'totalEstimatedCosts'  => 70000,
            'recognitionMethod'    => 'percentage-of-completion-cost-to-cost',
            'recognitionStage'     => 'initiation',
        ];
        $this->assertSame(expected: [], actual: RegisterSchema::errors(slug: 'engagement', object: $project));

        $required = ['administrationId', 'projectNumber', 'name', 'customerId', 'totalContractValue', 'totalEstimatedCosts', 'recognitionMethod'];
        foreach ($required as $field) {
            $incomplete = $project;
            unset($incomplete[$field]);
            $errors = RegisterSchema::errors(slug: 'engagement', object: $incomplete);
            $this->assertNotSame(expected: [], actual: $errors, message: $field . ' is required');
        }
    }//end testAMinimalProjectValidatesAndNeedsItsIdentifyingFields()
}//end class
