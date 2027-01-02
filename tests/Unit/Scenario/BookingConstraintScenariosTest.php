<?php

/**
 * Scenario tests for the booking constraint scenarios of
 * bookings-availability-rules that no other test named.
 *
 * Each test reads the real merged register schema.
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
 * Proves a standard constraint and a vacation blackout are valid, and that a
 * maximum below the minimum is refused by the declared cross-field validator.
 */
class BookingConstraintScenariosTest extends TestCase
{
    /**
     * A booking constraint that satisfies every required field.
     *
     * @return array<string,mixed>
     */
    private function constraint(): array
    {
        return [
            'administrationId'    => 'adm-1',
            'bookingConstraintId' => 'bc-1',
            'availabilityRule'    => 'rule-001',
            'status'              => 'active',
        ];
    }

    /**
     * Scenario: operator declares a standard SMB booking constraint.
     *
     * @return void
     */
    public function testAStandardConstraintIsValidAndActiveByDefault(): void
    {
        $standard = [
            'minAdvanceNoticeDays'      => 1,
            'maxAdvanceNoticeDays'      => 30,
            'preBufferMinutes'          => 15,
            'postBufferMinutes'         => 15,
            'cancellationDeadlineHours' => 24,
        ] + $this->constraint();
        $this->assertSame(expected: [], actual: RegisterSchema::errors(slug: 'BookingConstraint', object: $standard));

        $schema = RegisterSchema::schema(slug: 'BookingConstraint');
        $this->assertSame(expected: 'active', actual: $schema['x-openregister-lifecycle']['initialState']);
        $this->assertSame(expected: 'active', actual: $schema['properties']['status']['default']);

        $negativeNotice = RegisterSchema::errors(slug: 'BookingConstraint', object: ['cancellationDeadlineHours' => -1] + $this->constraint());
        $this->assertNotSame(expected: [], actual: $negativeNotice);
    }

    /**
     * Scenario: reject constraint with max less than min advance notice.
     *
     * The schema cannot compare two fields, so the refusal is the declared
     * cross-field validator that OpenRegister runs on save. This test pins
     * its condition: no maximum, or a maximum at least the minimum (0 when no
     * minimum), else the message.
     *
     * @return void
     */
    public function testAMaximumBelowTheMinimumIsRefusedByTheDeclaredValidator(): void
    {
        $validator = RegisterSchema::schema(slug: 'BookingConstraint')['x-openregister-calculations']['maxAdvanceNoticeBoundsValidator']['expression'];

        $this->assertSame(
            expected: [
                'or' => [
                    ['eq' => [['prop' => 'maxAdvanceNoticeDays'], ['lit' => null]]],
                    ['gte' => [['prop' => 'maxAdvanceNoticeDays'], ['coalesce' => [['prop' => 'minAdvanceNoticeDays'], ['lit' => 0]]]]],
                ],
            ],
            actual: $validator['if'][0]
        );
        $this->assertSame(expected: ['lit' => null], actual: $validator['if'][1], message: 'a valid constraint returns no error');
        $this->assertSame(expected: ['lit' => 'maxAdvanceNoticeDays must be >= minAdvanceNoticeDays'], actual: $validator['if'][2]);
    }

    /**
     * Scenario: operator schedules a vacation blackout.
     *
     * @return void
     */
    public function testAVacationBlackoutIsAcceptedOnAConstraint(): void
    {
        $blackout = ['blackoutDates' => [['startDate' => '2026-07-15', 'endDate' => '2026-07-29', 'reason' => 'Zomervakantie']]] + $this->constraint();
        $this->assertSame(expected: [], actual: RegisterSchema::errors(slug: 'BookingConstraint', object: $blackout));

        $notAList = RegisterSchema::errors(slug: 'BookingConstraint', object: ['blackoutDates' => 'zomervakantie'] + $this->constraint());
        $this->assertNotSame(expected: [], actual: $notAList, message: 'the blackout field is a list');
    }
}
