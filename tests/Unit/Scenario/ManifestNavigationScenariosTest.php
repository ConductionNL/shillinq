<?php

/**
 * Scenarios that name a navigation entry in the base manifest: which menu
 * section holds it and which page it opens.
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
 * @spec openspec/specs/bookkeeping-audit-trail/spec.md
 * @spec openspec/specs/bookkeeping-bcf-vat-compensation/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Scenario;

use PHPUnit\Framework\TestCase;

/**
 * One test per scenario, over the real src/manifest.json.
 */
final class ManifestNavigationScenariosTest extends TestCase
{
    /**
     * The decoded base manifest.
     *
     * @return array<string,mixed>
     */
    private function manifest(): array
    {
        return json_decode((string)file_get_contents(dirname(__DIR__, 3) . '/src/manifest.json'), true, flags: JSON_THROW_ON_ERROR);
    }//end manifest()

    /**
     * The menu entry with an id inside a section, and the page it opens.
     *
     * @param string $section The id of the menu section.
     * @param string $id      The id of the entry.
     *
     * @return array{0:array<string,mixed>,1:array<string,mixed>}
     */
    private function entryAndPage(string $section, string $id): array
    {
        $manifest = $this->manifest();
        $sections = array_values(array_filter($manifest['menu'], static fn (array $menu): bool => ($menu['id'] ?? '') === $section));
        $this->assertCount(1, $sections, 'one ' . $section . ' section');

        $entries = array_values(array_filter($sections[0]['children'] ?? [], static fn (array $entry): bool => ($entry['id'] ?? '') === $id));
        $this->assertCount(1, $entries, $id . ' sits in ' . $section . ' exactly once');

        $pages = array_values(array_filter($manifest['pages'], static fn (array $page): bool => ($page['id'] ?? '') === $entries[0]['route']));
        $this->assertCount(1, $pages, 'the entry opens a page that exists');

        return [$entries[0], $pages[0]];
    }//end entryAndPage()

    /**
     * Scenario: Audit Trail navigation entry exists in the manifest.
     *
     * @return void
     */
    public function testTheAuditTrailEntryOpensAPageFilteredToBookkeepingObjectTypes(): void
    {
        [$entry, $page] = $this->entryAndPage(section: 'Bookkeeping', id: 'BookkeepingAuditTrail');

        $this->assertSame('Audit Trail', $entry['label']);
        $this->assertSame('logs', $page['type']);
        $this->assertMatchesRegularExpression('#^/index\.php/apps/openregister/api/audit-trails\?objectTypes=#', $page['config']['source']);

        parse_str((string)parse_url($page['config']['source'], PHP_URL_QUERY), $query);
        $types = explode(',', (string)$query['objectTypes']);
        foreach (['Account', 'GLTransaction', 'JournalEntry', 'FiscalPeriod'] as $bookkeepingType) {
            $this->assertContains($bookkeepingType, $types, 'the page is pre-filtered to ' . $bookkeepingType);
        }
    }//end testTheAuditTrailEntryOpensAPageFilteredToBookkeepingObjectTypes()

    /**
     * Scenario: Surface BCF claims in the navigation.
     *
     * @return void
     */
    public function testBcfClaimsAreAnIndexEntryUnderGovernmentVisibleToMunicipalitiesOnly(): void
    {
        [$entry, $page] = $this->entryAndPage(section: 'Overheid', id: 'BcfClaims');

        $this->assertSame('BCF-claims', $entry['label']);
        $this->assertSame('index', $page['type']);
        $this->assertSame('BcfClaim', $page['config']['schema']);
        $this->assertSame(['field' => 'administrationType', 'in' => ['municipality']], $page['config']['visibility']);
    }//end testBcfClaimsAreAnIndexEntryUnderGovernmentVisibleToMunicipalitiesOnly()
}//end class
