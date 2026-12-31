<?php

/**
 * Scenario of bookkeeping-r-d-subsidies-mkb about the R&D grants menu entry.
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
 * @spec openspec/specs/bookkeeping-r-d-subsidies-mkb/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Scenario;

use PHPUnit\Framework\TestCase;

/**
 * The R&D grants menu entry, read from the real manifest.
 */
final class RdSubsidiesMenuScenariosTest extends TestCase
{
    /**
     * Every menu entry of the manifest, children included, keyed by id.
     *
     * @param array<int, array<string, mixed>> $entries The menu entries.
     *
     * @return array<string, array<string, mixed>>
     */
    private function flatten(array $entries): array
    {
        $flat = [];
        foreach ($entries as $entry) {
            $flat[(string)$entry['id']] = $entry;
            if (is_array($entry['children'] ?? null) === true) {
                $flat = array_merge($flat, $this->flatten(entries: $entry['children']));
            }
        }

        return $flat;
    }//end flatten()

    /**
     * Scenario: R&D subsidies menu toggles with the feature flag (the ON half).
     *
     * @return void
     */
    public function testTheRdGrantsMenuEntryIsDeclaredAndRoutesToItsPage(): void
    {
        $manifest = json_decode(
            (string)file_get_contents(dirname(__DIR__, 3) . '/src/manifest.json'),
            true,
            512,
            JSON_THROW_ON_ERROR
        );
        $menu     = $this->flatten(entries: $manifest['menu']);

        $this->assertArrayHasKey('RDSubsidies', $menu);
        $this->assertSame('RDSubsidies', $menu['RDSubsidies']['route']);

        $pages = array_column($manifest['pages'], 'id');
        $this->assertContains('RDSubsidies', $pages, 'the entry points at a declared page');
    }//end testTheRdGrantsMenuEntryIsDeclaredAndRoutesToItsPage()
}//end class
