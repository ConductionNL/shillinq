<?php

/**
 * Scenario of bookkeeping-aansluitingen about the open-count aggregation.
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
 * @spec openspec/specs/bookkeeping-aansluitingen/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Scenario;

use PHPUnit\Framework\TestCase;

/**
 * The openCountByAdministration declaration, applied to the scenario's records.
 */
final class AansluitingOpenCountScenariosTest extends TestCase
{
    /**
     * The aggregation declaration of the AansluitingResult schema.
     *
     * @return array<string, mixed>
     */
    private function aggregation(): array
    {
        $fragment = json_decode(
            (string)file_get_contents(dirname(__DIR__, 3) . '/lib/Settings/register.d/bookkeeping-aansluitingen.json'),
            true,
            512,
            JSON_THROW_ON_ERROR
        );

        return $fragment['components']['schemas']['AansluitingResult']['x-openregister-aggregations']['openCountByAdministration'];
    }//end aggregation()

    /**
     * Scenario: Open-count aggregation excludes resolved results.
     *
     * The declaration is applied here the way OpenRegister reads it: keep the rows that match
     * its filter, then count them per groupBy key.
     *
     * @return void
     */
    public function testOpenCountByAdministrationCountsOpenResultsAndLeavesResolvedOnesOut(): void
    {
        $aggregation = $this->aggregation();
        $this->assertSame('count', $aggregation['metric']);
        $this->assertSame(['administrationId'], $aggregation['groupBy']);

        $rows = [];
        foreach (['open', 'open', 'open', 'resolved', 'resolved'] as $status) {
            $rows[] = ['administrationId' => 'adm-1', 'status' => $status];
        }

        $counts = [];
        foreach ($rows as $row) {
            foreach ($aggregation['filter'] as $field => $wanted) {
                if ($row[$field] !== $wanted) {
                    continue 2;
                }
            }

            $key          = $row['administrationId'];
            $counts[$key] = (($counts[$key] ?? 0) + 1);
        }

        $this->assertSame(['adm-1' => 3], $counts);
    }//end testOpenCountByAdministrationCountsOpenResultsAndLeavesResolvedOnesOut()
}//end class
