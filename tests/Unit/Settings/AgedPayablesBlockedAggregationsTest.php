<?php

/**
 * Unit tests for the blocked-capability notes on the aged payables aggregations.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/spend-analytics/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * REQ-SPA-004: an aggregation that asks for more than the engine runs says so.
 */
final class AgedPayablesBlockedAggregationsTest extends TestCase
{
    /**
     * The two AP cross-tab aggregations the spec names.
     */
    private const NAMED = [
        'agedPayablesDetail',
        'agedPayablesSummary',
    ];

    /**
     * The aggregations declared on APTransaction in the accounts payable fragment.
     *
     * @return array<string,array<string,mixed>> Aggregation name to its declaration.
     */
    private function declarations(): array
    {
        $path = dirname(path: __DIR__, levels: 3).'/lib/Settings/register.d/bookkeeping-accounts-payable-core.json';
        $json = json_decode(json: (string) file_get_contents(filename: $path), associative: true, flags: JSON_THROW_ON_ERROR);

        return $json['components']['schemas']['APTransaction']['x-openregister-aggregations'];
    }

    /**
     * Each named aggregation declares a multi-field groupBy and says it is inert and blocked on openregister#432.
     *
     * @return void
     */
    public function testNamedAggregationsAreDocumentedAsBlocked(): void
    {
        $declared = $this->declarations();
        foreach (self::NAMED as $name) {
            self::assertArrayHasKey(key: $name, array: $declared);
            self::assertGreaterThan(expected: 1, actual: count(value: $declared[$name]['groupBy']), message: $name.' groupBy is multi-field');
            $description = $declared[$name]['description'];
            self::assertStringContainsString(needle: 'INERT', haystack: $description, message: $name.' says it is inert');
            self::assertStringContainsString(needle: 'openregister#432', haystack: $description, message: $name.' names the issue');
        }
    }

    /**
     * A single-field aggregation the engine honours carries no blocked note.
     *
     * @return void
     */
    public function testHonouredAggregationsAreNotMarkedBlocked(): void
    {
        foreach ($this->declarations() as $name => $aggregation) {
            if (in_array(needle: $name, haystack: self::NAMED, strict: true) === true) {
                continue;
            }

            if (is_array(value: $aggregation['groupBy'] ?? null) === true && count(value: $aggregation['groupBy']) === 1) {
                $description = (string) ($aggregation['description'] ?? '');
                self::assertStringNotContainsString(needle: 'openregister#432', haystack: $description, message: $name);
            }
        }

        self::assertCount(expectedCount: 2, haystack: array_intersect(self::NAMED, array_keys(array: $this->declarations())));
    }
}
