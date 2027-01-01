<?php

/**
 * Scenarios of the WBSO tagging and export requirements that the register
 * itself declares: the auto-tagging rule on a time registration, the eligible
 * and ineligible hour totals, and the export log's formats and totals fields.
 * They read the real merged register, so a change to a declaration fails here.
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
 * @spec openspec/specs/wbso-uren-tagging-and-export/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Scenario;

use OCA\Shillinq\Tests\Unit\Service\Support\RegisterSchema;
use PHPUnit\Framework\TestCase;

/**
 * One test per scenario of REQ-WBSO-001, -003, -004, -005, -007 and -008 whose
 * Then the register declaration can prove.
 */
final class WbsoTaggingAndTotalsScenariosTest extends TestCase
{
    /**
     * The auto-tagging aggregation of the time registration schema.
     *
     * @return array<string,mixed>
     */
    private function autoTag(): array
    {
        $schema = RegisterSchema::schema('UrenRegistratie');
        $this->assertArrayHasKey('wbsoAutoTag', $schema['x-openregister-aggregations']);

        return $schema['x-openregister-aggregations']['wbsoAutoTag'];
    }//end autoTag()

    /**
     * A time registration carries both WBSO foreign keys, null-safe, as strings.
     *
     * @return void
     */
    public function testATimeEntryCarriesBothWbsoReferencesAndTheyAreOptional(): void
    {
        $schema = RegisterSchema::schema('UrenRegistratie');
        foreach (['wbsoTagId', 'activityCodeId'] as $field) {
            $this->assertSame('string', $schema['properties'][$field]['type']);
            $this->assertTrue($schema['properties'][$field]['nullable']);
            $this->assertNotContains($field, $schema['required'] ?? []);
        }
    }//end testATimeEntryCarriesBothWbsoReferencesAndTheyAreOptional()

    /**
     * Auto-tagging reads the entry's project and only fires when both codes exist.
     *
     * @return void
     */
    public function testAutoTaggingCopiesBothCodesFromTheProjectAndMarksTheEntryAuto(): void
    {
        $rule = $this->autoTag();

        $this->assertSame('engagement', $rule['source']['schema']);
        $this->assertSame('projectId', $rule['source']['foreignKey']);
        $this->assertContains('create', $rule['trigger']);

        $guarded = array_column($rule['precondition']['allOf'], 'op', 'field');
        $this->assertSame(['wbsoTagId' => 'notNull', 'activityCodeId' => 'notNull'], $guarded);

        $set = $rule['onMatch']['set'];
        $this->assertSame('@source.wbsoTagId', $set['wbsoTagId']);
        $this->assertSame('@source.activityCodeId', $set['activityCodeId']);
        $this->assertSame('auto', $set['tagSource']);
        $this->assertSame('@now', $set['wbsoTaggedAt']);
    }//end testAutoTaggingCopiesBothCodesFromTheProjectAndMarksTheEntryAuto()

    /**
     * A project without both codes leaves the entry untagged with a warning
     * and copies nothing.
     *
     * @return void
     */
    public function testAnIncompleteProjectLeavesTheEntryUntaggedWithAWarning(): void
    {
        $mismatch = $this->autoTag()['onMismatch'];

        $this->assertSame(['tagSource' => 'untagged'], $mismatch['set']);
        $this->assertStringContainsString('Manual activity code assignment required', $mismatch['warn']);

        $schema = RegisterSchema::schema('UrenRegistratie');
        $this->assertContains('untagged', $schema['properties']['tagSource']['enum']);
    }//end testAnIncompleteProjectLeavesTheEntryUntaggedWithAWarning()

    /**
     * Eligible and ineligible hours are two sums split on the activity code's flag.
     *
     * @return void
     */
    public function testEligibleAndIneligibleHoursAreSummedOnTheActivityCodeFlag(): void
    {
        $aggregations = RegisterSchema::schema('UrenRegistratie')['x-openregister-aggregations'];

        foreach (['wbsoEligibleHours' => true, 'wbsoIneligibleHours' => false] as $name => $allowed) {
            $this->assertSame('sum', $aggregations[$name]['type']);
            $this->assertSame('hours', $aggregations[$name]['field']);
            $join = $aggregations[$name]['filter']['join'];
            $this->assertSame('WBSOActivityCode', $join['schema']);
            $this->assertSame('activityCodeId', $join['localKey']);
            $this->assertSame($allowed, $join['where']['isAllowed']);
        }
    }//end testEligibleAndIneligibleHoursAreSummedOnTheActivityCodeFlag()

    /**
     * The export log stores both totals and takes exactly the three formats.
     *
     * @return void
     */
    public function testTheExportLogStoresBothTotalsAndTakesCsvPdfAndXml(): void
    {
        $schema = RegisterSchema::schema('WBSOExportLog');

        $this->assertSame('number', $schema['properties']['totalHours']['type']);
        $this->assertSame('number', $schema['properties']['totalHoursIneligible']['type']);
        $this->assertContains('totalHours', $schema['required']);
        $this->assertNotContains('totalHoursIneligible', $schema['required']);

        $formats = $schema['properties']['exportFormat']['enum'];
        sort($formats);
        $this->assertSame(['csv', 'pdf', 'xml'], $formats);
    }//end testTheExportLogStoresBothTotalsAndTakesCsvPdfAndXml()
}//end class
