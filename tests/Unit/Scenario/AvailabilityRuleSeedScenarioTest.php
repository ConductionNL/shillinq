<?php

/**
 * Scenario test for the seeded availability rules of bookings-availability-rules.
 *
 * It reads the register fragment the InitializeRegister step imports, so a
 * seed that stops validating or points at a resource that no longer exists
 * fails here.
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
 * Proves the seeded rules, breaks and constraints are valid, belong together
 * and point at seeded resources.
 */
class AvailabilityRuleSeedScenarioTest extends TestCase
{
    private const RULES     = __DIR__ . '/../../../lib/Settings/register.d/bookings-availability-rules.json';
    private const RESOURCES = __DIR__ . '/../../../lib/Settings/register.d/bookings-resource-calendar.json';

    /**
     * The seeded objects of one schema in a register fragment.
     *
     * @param string $file   The fragment path.
     * @param string $schema The schema slug.
     *
     * @return array<int,array<string,mixed>>
     */
    private function seeds(string $file, string $schema): array
    {
        $fragment = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
        $objects  = array_filter($fragment['objects'], static fn (mixed $o): bool => is_array($o) === true && ($o['@self']['schema'] ?? null) === $schema);

        return array_values($objects);
    }

    /**
     * Scenario: fresh install loads seeded availability rules.
     *
     * @return void
     */
    public function testTheSeededRulesBreaksAndConstraintsAreValidAndPointAtSeededResources(): void
    {
        $rules       = $this->seeds(file: self::RULES, schema: 'AvailabilityRule');
        $breaks      = $this->seeds(file: self::RULES, schema: 'ResourceBreak');
        $constraints = $this->seeds(file: self::RULES, schema: 'BookingConstraint');
        $resources   = array_column($this->seeds(file: self::RESOURCES, schema: 'Resource'), 'resourceId');

        $this->assertGreaterThanOrEqual(3, count($rules), 'the requirement asks for 3 to 5 seeded rules');
        $this->assertLessThanOrEqual(5, count($rules));
        $this->assertContains(needle: 'res-003', haystack: $resources, message: 'the resource seeds are read');

        $ruleIds = [];
        foreach ($rules as $rule) {
            $this->assertSame(expected: [], actual: RegisterSchema::errors(slug: 'AvailabilityRule', object: $rule), message: (string) $rule['availabilityRuleId']);
            $this->assertContains(needle: $rule['resource'], haystack: $resources, message: 'each rule points at an existing Resource');
            $ruleIds[] = $rule['availabilityRuleId'];
        }

        foreach ($breaks as $break) {
            $this->assertSame(expected: [], actual: RegisterSchema::errors(slug: 'ResourceBreak', object: $break), message: (string) $break['resourceBreakId']);
            $this->assertContains(needle: $break['availabilityRule'], haystack: $ruleIds, message: 'each break belongs to a seeded rule');
        }

        foreach ($constraints as $constraint) {
            $this->assertSame(expected: [], actual: RegisterSchema::errors(slug: 'BookingConstraint', object: $constraint), message: (string) $constraint['bookingConstraintId']);
            $this->assertContains(needle: $constraint['availabilityRule'], haystack: $ruleIds, message: 'each constraint belongs to a seeded rule');
        }

        $this->assertNotSame(expected: [], actual: $breaks, message: 'the rules come with breaks');
        $this->assertNotSame(expected: [], actual: $constraints, message: 'the rules come with constraints');
    }

    /**
     * The seeds carry the Dutch standard rule with its lunch break and a July vacation blackout.
     *
     * @return void
     */
    public function testTheSeedsCarryTheStandardRuleItsLunchBreakAndTheSummerBlackout(): void
    {
        $descriptions = array_column($this->seeds(file: self::RULES, schema: 'AvailabilityRule'), 'description');
        $this->assertNotSame(expected: [], actual: array_filter($descriptions, static fn (string $d): bool => str_starts_with($d, 'Standaard beschikbaarheid')));
        $this->assertNotSame(expected: [], actual: array_filter($descriptions, static fn (string $d): bool => str_starts_with($d, 'Zomervakantie')));

        $lunch = array_filter(
            $this->seeds(file: self::RULES, schema: 'ResourceBreak'),
            static fn (array $b): bool => $b['breakType'] === 'lunch' && $b['startTime'] === '12:00' && $b['endTime'] === '13:00'
        );
        $this->assertNotSame(expected: [], actual: $lunch, message: 'a lunch break 12:00 to 13:00 is seeded');

        $summer = [];
        foreach ($this->seeds(file: self::RULES, schema: 'BookingConstraint') as $constraint) {
            foreach ($constraint['blackoutDates'] ?? [] as $span) {
                if ($span['startDate'] === '2026-07-15' && $span['endDate'] === '2026-07-29') {
                    $summer[] = $span['reason'];
                }
            }
        }

        $this->assertSame(expected: ['Zomervakantie'], actual: $summer);
    }
}
