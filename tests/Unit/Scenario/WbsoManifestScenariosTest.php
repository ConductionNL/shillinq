<?php

/**
 * Scenarios of the WBSO tagging and export manifest requirement, read from the
 * real manifest files: the pages exist, show their records and are reachable
 * from the menu.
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
 * @spec openspec/specs/wbso-uren-tagging-and-export/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Scenario;

use PHPUnit\Framework\TestCase;

/**
 * One test per scenario of REQ-WBSO-010, over the real manifest.
 */
final class WbsoManifestScenariosTest extends TestCase
{
    /**
     * The pages and menu leaves of the base manifest and every fragment.
     *
     * @return array{menu:array<int,string>,pages:array<string,array<string,mixed>>}
     */
    private function effective(): array
    {
        $root     = dirname(__DIR__, 3) . '/src';
        $base     = json_decode((string)file_get_contents($root . '/manifest.json'), true, flags: JSON_THROW_ON_ERROR);
        $menu     = $base['menu'];
        $pageList = $base['pages'];
        foreach ((array)glob($root . '/manifest.d/*.json') as $file) {
            $fragment = json_decode((string)file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
            $menu     = array_merge($menu, $fragment['menu'] ?? []);
            $pageList = array_merge($pageList, $fragment['pages'] ?? []);
        }

        $pages = [];
        foreach ($pageList as $page) {
            $pages[(string)$page['id']] = $page;
        }

        return ['menu' => $this->routes($menu), 'pages' => $pages];
    }//end effective()

    /**
     * Every menu route, at any depth.
     *
     * @param array<int,array<string,mixed>> $items The menu entries.
     *
     * @return array<int,string>
     */
    private function routes(array $items): array
    {
        $routes = [];
        foreach ($items as $item) {
            if (isset($item['route']) === true) {
                $routes[] = (string)$item['route'];
            }

            $routes = array_merge($routes, $this->routes($item['children'] ?? []));
        }

        return $routes;
    }//end routes()

    /**
     * Scenario: WBSO Tags dashboard accessible to admin role (the page is declared and reachable).
     *
     * @return void
     */
    public function testTheTagsDashboardIsAnIndexPageOfWbsoTagsInTheMenu(): void
    {
        $effective = $this->effective();

        $this->assertArrayHasKey('WBSOTags', $effective['pages']);
        $page = $effective['pages']['WBSOTags'];
        $this->assertSame('index', $page['type']);
        $this->assertSame('WBSOTag', $page['config']['schema']);
        $this->assertContains('WBSOTags', $effective['menu'], 'the page has a menu entry');
    }//end testTheTagsDashboardIsAnIndexPageOfWbsoTagsInTheMenu()

    /**
     * Scenario: Manifest validates without errors (both WBSO dashboards are declared, no entry missing).
     *
     * @return void
     */
    public function testBothWbsoDashboardsAndTheActivityCodesAreDeclaredWithAMenuEntry(): void
    {
        $effective = $this->effective();
        $expected  = [
            'WBSOTags'          => 'WBSOTag',
            'WBSOActivityCodes' => 'WBSOActivityCode',
            'WBSOExport'        => 'WBSOExportLog',
        ];

        foreach ($expected as $id => $schema) {
            $this->assertArrayHasKey($id, $effective['pages'], $id . ' is declared');
            $this->assertSame($schema, $effective['pages'][$id]['config']['schema'], $id . ' lists ' . $schema);
            $this->assertContains($id, $effective['menu'], $id . ' is in the menu');
        }

        $routes = array_map(static fn (string $id): string => (string)$effective['pages'][$id]['route'], array_keys($expected));
        $this->assertSame($routes, array_unique($routes), 'no two WBSO pages share a route');
    }//end testBothWbsoDashboardsAndTheActivityCodesAreDeclaredWithAMenuEntry()
}//end class
