<?php

/**
 * Scenario test: a BBV-shaped budget create is not refused.
 *
 * Validates a BbvProgrammeBudget with only the BBV fields against the real
 * merged register schema, the way OpenRegister validates on create.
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
 * @spec openspec/specs/budget-core-schema/spec.md#req-bcs-001
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Scenario;

use OCA\Shillinq\Tests\Unit\Service\Support\RegisterSchema;
use PHPUnit\Framework\TestCase;

/**
 * Proves a BbvProgrammeBudget needs none of the commitment fields.
 */
class BbvProgrammeBudgetCreateScenarioTest extends TestCase
{
    /**
     * Scenario: a BBV-shaped create is no longer refused by cross-vocabulary
     * required fields.
     *
     * A budget with only budgetName, totalAmount, programmeStructure, status,
     * fiscalYear and administrationId validates, and the commitment fields
     * financialYear and authorised_amount are not required.
     *
     * @return void
     *
     * @spec openspec/specs/budget-core-schema/spec.md#req-bcs-001
     */
    public function testABbvShapedBudgetValidatesWithoutTheCommitmentFields(): void
    {
        $budget = [
            'budgetName'         => 'Mobiliteit operationeel 2026',
            'totalAmount'        => 500000,
            'programmeStructure' => 'mobiliteit',
            'status'             => 'approved',
            'fiscalYear'         => 2026,
            'administrationId'   => 'adm-provincie-noord-holland',
        ];

        $this->assertSame(expected: [], actual: RegisterSchema::errors(slug: 'BbvProgrammeBudget', object: $budget));

        $required = (RegisterSchema::schema(slug: 'BbvProgrammeBudget')['required'] ?? []);
        $this->assertNotContains(needle: 'financialYear', haystack: $required);
        $this->assertNotContains(needle: 'authorised_amount', haystack: $required);
    }
}
