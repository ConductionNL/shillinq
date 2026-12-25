<?php

/**
 * Scenarios of the accounts-payable consolidation that read the effective
 * navigation: the base manifest plus every manifest.d fragment.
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
 * @spec openspec/specs/accounts-payable-consolidation/spec.md
 * @spec openspec/specs/bookkeeping-accounts-payable-core/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Scenario;

use PHPUnit\Framework\TestCase;

/**
 * One test per scenario, over the real manifest files.
 */
final class AccountsPayableNavigationScenariosTest extends TestCase
{
    /**
     * The legacy base AP ids the consolidation retired.
     */
    private const LEGACY = ['Vendors', 'AccountsPayable', 'APAging'];

    /**
     * The menu sections and pages of the base manifest and every fragment.
     *
     * @return array{menu:array<int,array<string,mixed>>,pages:array<int,array<string,mixed>>,base:array<string,mixed>}
     */
    private function effective(): array
    {
        $root  = dirname(__DIR__, 3) . '/src';
        $base  = json_decode((string)file_get_contents($root . '/manifest.json'), true, flags: JSON_THROW_ON_ERROR);
        $menu  = $base['menu'];
        $pages = $base['pages'];
        foreach ((array)glob($root . '/manifest.d/*.json') as $file) {
            $fragment = json_decode((string)file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
            $menu     = array_merge($menu, $fragment['menu'] ?? []);
            $pages    = array_merge($pages, $fragment['pages'] ?? []);
        }

        return ['menu' => $menu, 'pages' => $pages, 'base' => $base];
    }//end effective()

    /**
     * Every menu id, at any depth.
     *
     * @param array<int,array<string,mixed>> $items The menu entries.
     *
     * @return array<int,string>
     */
    private function ids(array $items): array
    {
        $ids = [];
        foreach ($items as $item) {
            $ids[] = (string)($item['id'] ?? '');
            $ids   = array_merge($ids, $this->ids($item['children'] ?? []));
        }

        return $ids;
    }//end ids()

    /**
     * Scenarios: Navigation shows one AP entry point; Single AP group with clean labels.
     *
     * @return void
     */
    public function testNavigationShowsOneApGroupWithCleanLabelsAndNoLegacyLeaves(): void
    {
        $effective = $this->effective();

        $groups = array_values(array_filter($effective['menu'], static fn (array $entry): bool => str_starts_with((string)($entry['label'] ?? ''), 'Accounts Payable')));
        $this->assertCount(1, $groups, 'exactly one Accounts Payable group');
        $this->assertSame('Accounts Payable', $groups[0]['label'], 'no (T2) suffix');
        $this->assertSame(
            ['Payees', 'AP Invoices', 'AP Aging', 'Dunning Notices', 'Payment Runs'],
            array_column($groups[0]['children'], 'label'),
            'the leaves of the one group'
        );

        $ids = $this->ids($effective['menu']);
        foreach (self::LEGACY as $legacy) {
            $this->assertNotContains($legacy, $ids, $legacy . ' is no longer a menu leaf');
        }

        $baseIds = $this->ids($effective['base']['menu']);
        $this->assertNotContains('PaymentRuns', $baseIds, 'the legacy PaymentRuns base leaf is gone');
        $this->assertContains('PaymentRuns', $this->ids($groups[0]['children']), 'PaymentRuns lives in the one group');
    }//end testNavigationShowsOneApGroupWithCleanLabelsAndNoLegacyLeaves()

    /**
     * Scenario: Orphaned legacy AP page definitions are removed (base manifest pages).
     *
     * @return void
     */
    public function testNoLegacyApPageDefinitionRemainsInTheBaseManifest(): void
    {
        $effective = $this->effective();

        $pageIds = array_column($effective['base']['pages'], 'id');
        foreach ([...self::LEGACY, 'PaymentRuns'] as $legacy) {
            $this->assertNotContains($legacy, $pageIds, $legacy . ' page is not defined in the base manifest');
        }
    }//end testNoLegacyApPageDefinitionRemainsInTheBaseManifest()
}//end class
