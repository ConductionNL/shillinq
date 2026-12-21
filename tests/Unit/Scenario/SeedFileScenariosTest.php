<?php

/**
 * Scenario tests for the "the shipped seed holds ..." scenarios.
 *
 * Each scenario reads a shipped seed file and expects named values in it. The
 * suite reads the same files, so changing a statutory figure fails the build
 * until the spec and the seed agree again.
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
 * @spec openspec/specs/bookkeeping-archiefwet-retention/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Scenario;

use PHPUnit\Framework\TestCase;

/**
 * Proves the retention, treasury threshold and ZZP deduction seeds hold the figures their specs name.
 */
class SeedFileScenariosTest extends TestCase
{
    /**
     * Read a shipped seed file.
     *
     * @param string $name The seed file name
     *
     * @return array<string,mixed> The decoded seed
     */
    private function seed(string $name): array
    {
        $path = dirname(path: __DIR__, levels: 3) . '/lib/Settings/seeds/' . $name;

        return json_decode(json: (string) file_get_contents($path), associative: true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * Scenario: the seed holds three defaults.
     *
     * @return void
     */
    public function testRetentionSeedListsThreePoliciesOfFiveSevenAndThreeYears(): void
    {
        $years = array_column(array: $this->seed(name: 'retention-policies.json')['policies'], column_key: 'retentionYears');

        $this->assertSame(expected: [5, 7, 3], actual: $years);
    }

    /**
     * Scenario: the seed names both sizes.
     *
     * @return void
     */
    public function testTreasurySeedNamesBothMunicipalitySizesWithTheirCitation(): void
    {
        $thresholds = $this->seed(name: 'schatkist-thresholds.json')['thresholds'];
        $bySize     = array_column(array: $thresholds, column_key: null, index_key: 'size');

        $this->assertSame(expected: 0.75, actual: $bySize['small_municipality']['percentageOfBegroting']);
        $this->assertSame(expected: 0.5, actual: $bySize['large_municipality']['percentageOfBegroting']);
        $this->assertNotSame(expected: '', actual: $bySize['small_municipality']['citation']);
        $this->assertNotSame(expected: '', actual: $bySize['large_municipality']['citation']);
        $this->assertCount(expectedCount: 2, haystack: $thresholds);
    }

    /**
     * Scenario: the 2026 seed holds the 2026 amounts.
     *
     * @return void
     */
    public function testZzpSeedHoldsTheTaxYear2026Amounts(): void
    {
        $seed = $this->seed(name: 'zzp-deduction-amounts-2026.json');
        $byId = array_column(array: $seed['amounts'], column_key: null, index_key: 'id');

        $this->assertSame(expected: 2026, actual: $seed['taxYear']);
        $this->assertSame(expected: 3750.0, actual: $byId['zelfstandigenaftrek-2026']['amount']);
        $this->assertSame(expected: 2123.0, actual: $byId['startersaftrek-2026']['amount']);
        $this->assertSame(expected: 0.127, actual: $byId['mkb-winstvrijstelling-2026']['percentage']);
        foreach ($byId as $id => $amount) {
            $this->assertNotSame(expected: '', actual: (string) ($amount['citation'] ?? ''), message: $id);
        }
    }
}
