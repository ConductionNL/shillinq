<?php

/**
 * Scenario test for the SisaReport schema accepting a minimal report.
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
 * @spec openspec/specs/bookkeeping-sisa-reporting/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Scenario;

use OCA\Shillinq\Tests\Unit\Service\Support\RegisterSchema;
use PHPUnit\Framework\TestCase;

/**
 * Proves the SisaReport schema accepts a report that carries only its required fields.
 */
final class SisaReportAcceptanceScenarioTest extends TestCase
{
    /**
     * The payload the scenario saves.
     *
     * @return array<string,mixed>
     */
    private function minimalReport(): array
    {
        return [
            'reportNumber'     => 'SISA-2026-ADM001',
            'fiscalYear'       => 2026,
            'administrationId' => 'adm-1',
            'reportDate'       => '2026-12-31T00:00:00+00:00',
            'currency'         => 'EUR',
            'auditOpinion'     => 'unqualified',
            'complianceStatus' => 'compliant',
            'lifecycleState'   => 'draft',
        ];
    }

    /**
     * Scenario: schema validator accepts a minimal SiSa report.
     *
     * @return void
     */
    public function testSisaReportAcceptsAMinimalReport(): void
    {
        $this->assertSame(expected: [], actual: RegisterSchema::errors(slug: 'SisaReport', object: $this->minimalReport()));
    }

    /**
     * Each required field without a default is needed: without it the report is refused
     * and the error names it. Currency and lifecycleState default to EUR and draft.
     *
     * @return void
     */
    public function testSisaReportRefusesAMinimalReportThatLacksARequiredField(): void
    {
        $required = ['reportNumber', 'fiscalYear', 'administrationId', 'reportDate', 'auditOpinion', 'complianceStatus'];
        foreach ($required as $field) {
            $report = $this->minimalReport();
            unset($report[$field]);

            $errors = RegisterSchema::errors(slug: 'SisaReport', object: $report);

            $this->assertNotSame(expected: [], actual: $errors, message: $field . ' is required');
            $this->assertStringContainsString(needle: $field, haystack: (string) json_encode($errors));
        }
    }
}
