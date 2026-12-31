<?php

/**
 * Scenario of bookings-availability-rules about the Availability Rules index.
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

use PHPUnit\Framework\TestCase;

/**
 * The Availability Rules index, read from its manifest fragment.
 */
final class AvailabilityRulesIndexScenariosTest extends TestCase
{
    /**
     * Scenario: Operator opens the Availability Rules index.
     *
     * @return void
     */
    public function testTheIndexIsReachableFromTheSalesMenuAndListsResourceStatusAndDates(): void
    {
        $fragment = json_decode(
            (string)file_get_contents(dirname(__DIR__, 3) . '/src/manifest.d/bookings-availability-rules.json'),
            true,
            512,
            JSON_THROW_ON_ERROR
        );

        $children = array_column($fragment['menu'][0]['children'], 'route', 'id');
        $this->assertSame('Verkoop', $fragment['menu'][0]['id']);
        $this->assertSame('AvailabilityRules', $children['AvailabilityRules'] ?? null);

        $pages = array_column($fragment['pages'], null, 'id');
        $index = $pages['AvailabilityRules'];
        $this->assertSame('index', $index['type']);
        $this->assertSame('AvailabilityRule', $index['config']['schema']);

        $columns = array_column($index['config']['columns'], 'key');
        foreach (['resource', 'status', 'effectiveFrom', 'effectiveUntil'] as $expected) {
            $this->assertContains($expected, $columns);
        }
    }//end testTheIndexIsReachableFromTheSalesMenuAndListsResourceStatusAndDates()
}//end class
