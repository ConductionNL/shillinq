<?php

/**
 * Scenario of inventory-lot-batch-expiry: lots are listed through OpenRegister's
 * generic list, with no shillinq controller in the call path.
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
 * @spec openspec/specs/inventory-lot-batch-expiry/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Scenario;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * One test per half of the scenario: what the app ships, and what it does not.
 */
final class InventoryLotListPathScenarioTest extends TestCase
{
    /**
     * Scenario: Warehouse operator retrieves lot list via the OpenRegister API (the seeded records).
     *
     * @return void
     */
    public function testTheMockRegisterSeedsLotsForTheGenericList(): void
    {
        $root     = dirname(__DIR__, 3);
        $register = json_decode((string) file_get_contents($root . '/lib/Settings/shillinq_mock_register.json'), true);
        $this->assertIsArray(actual: $register);

        $lots = [];
        $this->collectLots(node: $register, lots: $lots);

        $this->assertGreaterThanOrEqual(minimum: 3, actual: count($lots), message: 'The demo data seeds too few lots to page.');
        foreach ($lots as $lot) {
            $this->assertSame(expected: 'shillinq', actual: $lot['@self']['register']);
            $this->assertNotSame(expected: '', actual: (string) ($lot['lotNumber'] ?? ''));
            $this->assertContains(needle: $lot['lotStatus'] ?? null, haystack: ['active', 'quarantined', 'expired', 'exhausted']);
        }
    }

    /**
     * Scenario: Warehouse operator retrieves lot list via the OpenRegister API (no shillinq controller).
     *
     * @return void
     */
    public function testNoShillinqSideLotListPathExists(): void
    {
        $root     = dirname(__DIR__, 3);
        $files    = [];
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/lib', RecursiveDirectoryIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if ($file->isFile() === true && $file->getExtension() === 'php') {
                $files[] = $file->getPathname();
            }
        }

        $this->assertGreaterThan(minimum: 100, actual: count($files), message: 'lib/ was not searched.');

        $found = [];
        foreach ($files as $path) {
            $source = (string) file_get_contents($path);
            if (preg_match('/\bclass\s+(InventoryLot|Lot)(Controller|Mapper|Repository|Lister)\b/', $source) === 1) {
                $found[] = $path;
            }
        }

        $this->assertSame(expected: [], actual: $found, message: 'A shillinq-side lot list path is back.');

        $routes  = (string) file_get_contents($root . '/appinfo/routes.php');
        $message = 'A route lists lots through shillinq.';
        $this->assertDoesNotMatchRegularExpression(pattern: "/'name'\s*=>\s*'(lot|lots|inventoryLot)#/i", string: $routes, message: $message);
        $this->assertDoesNotMatchRegularExpression(pattern: "#'url'\s*=>\s*'/api/(lots|inventory-lots)['/]#", string: $routes, message: $message);
    }

    /**
     * Collects every seeded InventoryLot object under a decoded JSON node.
     *
     * @param array<mixed>               $node The decoded JSON node to walk.
     * @param array<int,array<string,mixed>> $lots The lots found so far, by reference.
     *
     * @return void
     */
    private function collectLots(array $node, array &$lots): void
    {
        if (($node['@self']['schema'] ?? null) === 'InventoryLot') {
            $lots[] = $node;
            return;
        }

        foreach ($node as $child) {
            if (is_array($child) === true) {
                $this->collectLots(node: $child, lots: $lots);
            }
        }
    }
}
