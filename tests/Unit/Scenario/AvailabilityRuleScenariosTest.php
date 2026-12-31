<?php

/**
 * Scenario tests for the availability rule and resource break scenarios of
 * bookings-availability-rules that no other test named.
 *
 * Each test reads the real merged register schema, so a change to the rule's
 * lifecycle or to the break's defaults and cross-field validator fails here.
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
 * @spec openspec/specs/bookings-availability-rules/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Scenario;

use OCA\Shillinq\Tests\Unit\Service\Support\RegisterSchema;
use PHPUnit\Framework\TestCase;

/**
 * Proves the rule starts in draft, moves draft to active to archived, and
 * that a break is recurring and active unless said otherwise.
 */
class AvailabilityRuleScenariosTest extends TestCase
{
    /**
     * An availability rule that satisfies every required field.
     *
     * @return array<string,mixed>
     */
    private function rule(): array
    {
        return [
            'administrationId'   => 'adm-1',
            'availabilityRuleId' => 'rule-001',
            'resource'           => 'res-1',
            'status'             => 'draft',
        ];
    }

    /**
     * Scenario: create an availability rule.
     *
     * @return void
     */
    public function testANewRuleIsValidAndStartsInDraft(): void
    {
        $this->assertSame(expected: [], actual: RegisterSchema::errors(slug: 'AvailabilityRule', object: $this->rule()));

        $schema = RegisterSchema::schema(slug: 'AvailabilityRule');
        $this->assertSame(expected: 'status', actual: $schema['x-openregister-lifecycle']['field']);
        $this->assertSame(expected: 'draft', actual: $schema['x-openregister-lifecycle']['initialState']);
        $this->assertSame(expected: 'draft', actual: $schema['properties']['status']['default']);

        $withoutResource = $this->rule();
        unset($withoutResource['resource']);
        $this->assertNotSame(expected: [], actual: RegisterSchema::errors(slug: 'AvailabilityRule', object: $withoutResource));
    }

    /**
     * Scenarios: activate a draft rule, archive an active rule.
     *
     * @return void
     */
    public function testARuleActivatesFromDraftAndArchivesFromActive(): void
    {
        $transitions = RegisterSchema::schema(slug: 'AvailabilityRule')['x-openregister-lifecycle']['transitions'];

        $this->assertSame(expected: ['from' => 'draft', 'to' => 'active'], actual: array_intersect_key($transitions['activate'], ['from' => 1, 'to' => 1]));
        $this->assertSame(expected: ['from' => 'active', 'to' => 'archived'], actual: array_intersect_key($transitions['archive'], ['from' => 1, 'to' => 1]));
        $this->assertSame(expected: ['from' => 'archived', 'to' => 'draft'], actual: array_intersect_key($transitions['reactivate'], ['from' => 1, 'to' => 1]));
        $this->assertCount(expectedCount: 3, haystack: $transitions, message: 'a draft cannot be archived and an archived rule cannot activate directly');
    }

    /**
     * Scenario: operator declares a Monday lunch break.
     *
     * @return void
     */
    public function testAMondayLunchBreakIsRecurringAndActiveByDefault(): void
    {
        $break = [
            'administrationId' => 'adm-1',
            'resourceBreakId'  => 'brk-1',
            'availabilityRule' => 'rule-001',
            'breakType'        => 'lunch',
            'dayOfWeek'        => 'monday',
            'startTime'        => '12:00',
            'endTime'          => '13:00',
            'status'           => 'active',
        ];
        $this->assertSame(expected: [], actual: RegisterSchema::errors(slug: 'ResourceBreak', object: $break));

        $schema = RegisterSchema::schema(slug: 'ResourceBreak');
        $this->assertSame(expected: 'active', actual: $schema['x-openregister-lifecycle']['initialState']);
        $this->assertTrue(condition: $schema['properties']['isRecurring']['default']);
        $this->assertSame(expected: 'active', actual: $schema['properties']['status']['default']);
    }

    /**
     * Scenario: reject break with end time before start time.
     *
     * The schema cannot compare two fields, so the refusal is the declared
     * cross-field validator that OpenRegister runs on save; this test pins
     * that its condition is endTime greater than startTime.
     *
     * @return void
     */
    public function testABreakEndingBeforeItStartsIsRefusedByTheDeclaredValidator(): void
    {
        $validator = RegisterSchema::schema(slug: 'ResourceBreak')['x-openregister-calculations']['endTimeAfterStartValidator']['expression'];

        $this->assertSame(
            expected: ['gt' => [['prop' => 'endTime'], ['prop' => 'startTime']]],
            actual: $validator['if'][0]
        );
        $this->assertSame(expected: ['lit' => null], actual: $validator['if'][1], message: 'a valid break returns no error');
        $this->assertStringContainsString(needle: 'endTime must be strictly greater than startTime', haystack: $validator['if'][2]['lit']);
    }
}
