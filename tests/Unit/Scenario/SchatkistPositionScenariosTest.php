<?php

/**
 * Scenario tests for the treasury banking (schatkist) position scenarios.
 *
 * Each test reads the shipped register declaration or manifest and expects what the
 * scenario says the app declares, so changing one without the spec fails the build.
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
 * @spec openspec/specs/bookkeeping-schatkistbankieren/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Scenario;

use PHPUnit\Framework\TestCase;

/**
 * Proves the SchatkistPosition schema, the Account flag and the treasury page declare what the spec names.
 */
final class SchatkistPositionScenariosTest extends TestCase
{
    /**
     * Read a JSON file of the repository.
     *
     * @param string $path The path below the repository root
     *
     * @return array<string,mixed> The decoded file
     */
    private function json(string $path): array
    {
        return json_decode(json: (string) file_get_contents(dirname(path: __DIR__, levels: 3) . '/' . $path), associative: true, flags: JSON_THROW_ON_ERROR);
    }//end json()

    /**
     * One schema of the bookkeeping operations register fragment.
     *
     * @param string $name The schema name
     *
     * @return array<string,mixed> The schema
     */
    private function schema(string $name): array
    {
        $schemas = $this->json(path: 'lib/Settings/register.d/add-shillinq-bookkeeping-operations.json')['components']['schemas'];
        $this->assertArrayHasKey(key: $name, array: $schemas);

        return $schemas[$name];
    }//end schema()

    /**
     * Scenario: An unflagged account stays out of the position.
     *
     * @return void
     */
    public function testOnlyTreasuryFlaggedAccountsCountTowardThePosition(): void
    {
        $flag = $this->schema(name: 'Account')['properties']['isTreasuryAccount'];

        $this->assertSame(expected: 'boolean', actual: $flag['type']);
        $this->assertFalse(condition: $flag['default'], message: 'an account is unflagged until someone flags it');
        $this->assertSame(expected: 'Is Schatkist Account', actual: $flag['title']);

        $position = $this->schema(name: 'SchatkistPosition')['x-openregister-aggregations']['position'];
        $this->assertSame(expected: 'GLLine', actual: $position['from']);
        $this->assertTrue(condition: $position['filter']['isTreasuryAccount'], message: 'the aggregation keeps flagged accounts only');
    }//end testOnlyTreasuryFlaggedAccountsCountTowardThePosition()

    /**
     * Scenario: The day's postings make the position.
     *
     * @return void
     */
    public function testThePositionSumsDebitAndCreditOfThatBusinessDayOnly(): void
    {
        $position = $this->schema(name: 'SchatkistPosition')['x-openregister-aggregations']['position'];

        $this->assertSame(expected: '@self.businessDate', actual: $position['filter']['postingDate']);

        $sides = [];
        foreach ($position['metrics'] as $metric) {
            $this->assertSame(expected: 'sum', actual: $metric['metric']);
            $this->assertSame(expected: 'amount', actual: $metric['field']);
            $sides[$metric['as']] = $metric['condition']['side'];
        }

        $this->assertSame(expected: ['debit' => 'debit', 'credit' => 'credit'], actual: $sides);
    }//end testThePositionSumsDebitAndCreditOfThatBusinessDayOnly()

    /**
     * Scenario: A position above the drempelbedrag alerts the treasurer.
     *
     * @return void
     */
    public function testAPositionAboveTheThresholdNotifiesTheTreasuryOfficersWithTheDate(): void
    {
        $alert = $this->schema(name: 'SchatkistPosition')['x-openregister-notifications']['onAboveThreshold'];

        $this->assertSame(expected: 'updated', actual: $alert['trigger']['type']);
        $this->assertSame(expected: ['field' => 'aboveThreshold', 'operator' => 'equals', 'value' => true], actual: $alert['trigger']['condition']);
        $this->assertTrue(condition: $alert['enabled']);
        $this->assertSame(expected: ['nc-notification'], actual: $alert['channels']);

        $groups = [];
        foreach ($alert['recipients'] as $recipient) {
            if ($recipient['kind'] === 'groups') {
                $groups = $recipient['groups'];
            }
        }

        $this->assertSame(expected: ['treasury-officer'], actual: $groups);

        foreach (['en', 'nl'] as $language) {
            $this->assertStringContainsString(needle: '{{position}}', haystack: $alert['subject'][$language]);
            $this->assertStringContainsString(needle: '{{businessDate}}', haystack: $alert['subject'][$language]);
        }
    }//end testAPositionAboveTheThresholdNotifiesTheTreasuryOfficersWithTheDate()

    /**
     * Scenario: Only a gemeente sees the treasury position.
     *
     * @return void
     */
    public function testTheTreasuryPositionPageIsOfferedToMunicipalitiesOnly(): void
    {
        $manifest = $this->json(path: 'src/manifest.json');

        $pages = array_values(array: array_filter(array: $manifest['pages'], callback: static fn (array $page): bool => ($page['id'] ?? '') === 'SchatkistPositie'));
        $this->assertCount(expectedCount: 1, haystack: $pages);
        $this->assertSame(expected: '/overheid/schatkist-positie', actual: $pages[0]['route']);
        $this->assertSame(expected: 'SchatkistPosition', actual: $pages[0]['config']['schema']);
        $this->assertSame(expected: ['field' => 'administrationType', 'in' => ['municipality']], actual: $pages[0]['config']['visibility']);

        $entries = [];
        foreach ($manifest['menu'] as $section) {
            foreach ($section['children'] ?? [] as $entry) {
                if (($entry['route'] ?? '') === 'SchatkistPositie') {
                    $entries[] = $entry;
                }
            }
        }

        $this->assertCount(expectedCount: 1, haystack: $entries, message: 'the page has one menu entry');
    }//end testTheTreasuryPositionPageIsOfferedToMunicipalitiesOnly()
}//end class
