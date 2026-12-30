<?php

/**
 * Scenario tests for "WHEN {payload} is saved THEN validation MUST pass".
 *
 * Each payload is copied verbatim from its spec scenario and validated against
 * the real merged register schema. Removing any one required field without a
 * default must then fail, which proves the acceptance comes from the schema and not from an
 * empty check.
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
 * @spec openspec/specs/rate-card-management/spec.md
 * @spec openspec/specs/wbso-uren-tagging-and-export/spec.md
 * @spec openspec/specs/bookkeeping-sisa-reporting/spec.md
 * @spec openspec/specs/bookkeeping-sbr-xbrl-reporting/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Scenario;

use OCA\Shillinq\Tests\Unit\Service\Support\RegisterSchema;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Proves the schemas accept the payloads their specs name, field for field.
 */
class MinimalSchemaPayloadScenariosTest extends TestCase
{
    /**
     * The scenario payloads, keyed by test name: [schema slug, payload].
     *
     * @return array<string,array{0:string,1:array<string,mixed>}>
     */
    public static function payloads(): array
    {
        return [
            'minimal rate-card template is valid'                => [
                'RateCardTemplate',
                [
                    'templateId'       => 'RCT-2026-001',
                    'name'             => 'Consulting Rates',
                    'tierStructure'    => ['user', 'role', 'project', 'client', 'blended'],
                    'currency'         => 'EUR',
                    'administrationId' => 'adm-1',
                    'lifecycleState'   => 'active',
                    'createdAt'        => '2026-01-01T00:00:00Z',
                ],
            ],
            'tier-specific rate is correctly stored'             => [
                'RateSchedule',
                [
                    'scheduleId'       => 'RS-001',
                    'versionId'        => 'RCV-001',
                    'tier'             => 'user',
                    'entityId'         => 'user-alice',
                    'rate'             => 130,
                    'unit'             => 'hourly',
                    'effectiveDate'    => '2026-02-01',
                    'administrationId' => 'adm-1',
                    'status'           => 'active',
                ],
            ],
            'baseline activity code accepted'                    => [
                'WBSOActivityCode',
                [
                    'activityCode'     => 'A001',
                    'description'      => 'Software development for R&D',
                    'category'         => 'research-development',
                    'isAllowed'        => true,
                    'administrationId' => 'adm-1',
                    'lifecycleState'   => 'active',
                ],
            ],
            'custom activity code with baseline parent'          => [
                'WBSOActivityCode',
                [
                    'activityCode'       => 'A001-CUSTOM-2026',
                    'description'        => 'Custom R&D coding per 2026 subsidy',
                    'category'           => 'research-development',
                    'isAllowed'          => true,
                    'parentActivityCode' => 'A001',
                    'administrationId'   => 'adm-1',
                    'lifecycleState'     => 'active',
                ],
            ],
            'schema validator accepts a standard WBSO code'      => [
                'WBSOTag',
                [
                    'wbsoCode'         => 'SO',
                    'displayName'      => 'Stand-alone Project',
                    'administrationId' => 'adm-1',
                    'lifecycleState'   => 'active',
                ],
            ],
            'custom codes supported per WBSO update'             => [
                'WBSOTag',
                [
                    'wbsoCode'         => 'CUSTOM-XYZ',
                    'displayName'      => 'Custom RVO 2026 Code',
                    'administrationId' => 'adm-1',
                    'lifecycleState'   => 'active',
                ],
            ],
            'export record created in draft state'               => [
                'WBSOExportLog',
                [
                    'exportId'         => 'EXP-2026-Q1-001',
                    'periodStart'      => '2026-01-01',
                    'periodEnd'        => '2026-03-31',
                    'exportFormat'     => 'csv',
                    'status'           => 'draft',
                    'recordCount'      => 0,
                    'totalHours'       => 0,
                    'administrationId' => 'adm-1',
                ],
            ],
            'schema validator accepts a minimal audit document'  => [
                'AuditDocument',
                [
                    'documentNumber'   => 'DOC-2026-00001',
                    'documentType'     => 'invoice',
                    'glTransactionId'  => 'uuid-123',
                    'administrationId' => 'adm-1',
                    'signingUser'      => 'user@example.com',
                    'signingTimestamp' => '2026-06-15T10:30:00Z',
                    'state'            => 'draft',
                    'lifecycleState'   => 'active',
                    'currency'         => 'EUR',
                ],
            ],
            'schema accepts a 2026 XBRL GL record'               => [
                'XBRLTaxonomy',
                [
                    'taxonomyId'      => 'xbrl-gl-2026',
                    'name'            => 'XBRL GL 2026',
                    'taxonomyVersion' => '2026-01',
                    'publicationDate' => '2025-12-15',
                    'effectiveDate'   => '2026-01-01',
                    'status'          => 'active',
                ],
            ],
        ];
    }

    /**
     * The scenario payload passes, and drops to an error without any required field.
     *
     * @param string              $slug    The schema slug.
     * @param array<string,mixed> $payload The payload from the scenario.
     *
     * @return void
     *
     * @spec openspec/specs/rate-card-management/spec.md#scenario-minimal-rate-card-template-is-valid
     * @spec openspec/specs/wbso-uren-tagging-and-export/spec.md#scenario-export-record-created-in-draft-state
     * @spec openspec/specs/wbso-uren-tagging-and-export/spec.md#scenario-baseline-activity-code-accepted
     * @spec openspec/specs/wbso-uren-tagging-and-export/spec.md#scenario-custom-activity-code-with-baseline-parent
     * @spec openspec/specs/wbso-uren-tagging-and-export/spec.md#scenario-custom-codes-supported-per-wbso-update
     * @spec openspec/specs/wbso-uren-tagging-and-export/spec.md#scenario-schema-validator-accepts-a-standard-wbso-code
     * @spec openspec/specs/rate-card-management/spec.md#scenario-tier-specific-rate-is-correctly-stored
     */
    #[DataProvider('payloads')]
    public function testTheScenarioPayloadPassesAndEachRequiredFieldIsNeeded(string $slug, array $payload): void
    {
        $this->assertSame(expected: [], actual: RegisterSchema::errors(slug: $slug, object: $payload));

        // A required field with a default is filled in by the validator, so
        // only the fields the caller must supply can make the payload fail.
        $schema   = RegisterSchema::schema(slug: $slug);
        $required = array_filter(
            $schema['required'],
            static fn (string $field): bool => array_key_exists('default', $schema['properties'][$field]) === false
        );
        $this->assertNotSame(expected: [], actual: $required);
        foreach ($required as $field) {
            $without = $payload;
            unset($without[$field]);
            $this->assertNotSame(
                expected: [],
                actual: RegisterSchema::errors(slug: $slug, object: $without),
                message: $slug . ' without ' . $field . ' must fail'
            );
        }
    }

    /**
     * A custom activity code names its baseline parent: the field exists on the
     * schema, is optional so baseline codes need none, and a variant that names
     * its parent validates.
     *
     * @return void
     *
     * @spec openspec/specs/wbso-uren-tagging-and-export/spec.md#scenario-custom-activity-code-with-baseline-parent
     */
    public function testACustomActivityCodeNamesItsBaselineParent(): void
    {
        $schema = RegisterSchema::schema(slug: 'WBSOActivityCode');
        $this->assertSame(expected: 'string', actual: $schema['properties']['parentActivityCode']['type']);
        $this->assertNotContains(needle: 'parentActivityCode', haystack: $schema['required']);
        $this->assertContains(needle: 'administrationId', haystack: $schema['required']);
    }

    /**
     * A WBSO code is free text, not a hardcoded enumeration, so RVO updates need no release.
     *
     * @return void
     */
    public function testAWbsoCodeIsNotAHardcodedEnumeration(): void
    {
        $property = RegisterSchema::schema(slug: 'WBSOTag')['properties']['wbsoCode'];
        $this->assertSame(expected: 'string', actual: $property['type']);
        $this->assertArrayNotHasKey(key: 'enum', array: $property);
    }
}
