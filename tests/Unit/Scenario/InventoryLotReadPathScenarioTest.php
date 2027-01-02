<?php

/**
 * Scenario test for how lots are listed: through OpenRegister, with no shillinq path in the call.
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

use OCA\Shillinq\Tests\Unit\Service\Support\RegisterSchema;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * One test per half of the scenario: the seeded lots OpenRegister lists, and the absence of a shillinq list path.
 */
final class InventoryLotReadPathScenarioTest extends TestCase
{
    /**
     * Scenario: Warehouse operator retrieves lot list via the OpenRegister API (the data half).
     *
     * The demo data the app ships seeds InventoryLot records into the shillinq register, with the fields a list shows.
     *
     * @return void
     */
    public function testTheDemoDataSeedsLotsIntoTheShillinqRegister(): void
    {
        $mock = json_decode(
            json: (string) file_get_contents(dirname(__DIR__, 3) . '/lib/Settings/shillinq_mock_register.json'),
            associative: true,
            flags: JSON_THROW_ON_ERROR
        );

        $lots = [];
        foreach ($mock['components']['objects'] as $object) {
            if (($object['@self']['schema'] ?? null) === 'InventoryLot') {
                $lots[] = $object;
            }
        }

        $this->assertGreaterThanOrEqual(minimum: 3, actual: count($lots));
        $numbers = [];
        foreach ($lots as $lot) {
            $this->assertSame(expected: 'shillinq', actual: $lot['@self']['register']);
            $this->assertNotSame(expected: '', actual: (string) ($lot['lotNumber'] ?? ''));
            $numbers[] = $lot['lotNumber'];
        }

        $this->assertSame(expected: $numbers, actual: array_values(array_unique($numbers)), message: 'Lot numbers repeat.');
        $this->assertArrayHasKey(key: 'lotNumber', array: RegisterSchema::schema(slug: 'InventoryLot')['properties']);
    }

    /**
     * Scenario: Warehouse operator retrieves lot list via the OpenRegister API (the shillinq half).
     *
     * No class or route of shillinq lists lots, so the generic OpenRegister list is the only call path.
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
            if (preg_match('/\bclass\s+(Inventory)?Lot(List|Index)?(Controller|Mapper|Repository)\b/', (string) file_get_contents($path)) === 1) {
                $found[] = $path;
            }
        }

        $this->assertSame(expected: [], actual: $found, message: 'A shillinq-side lot list path is back.');

        $routes  = (string) file_get_contents($root . '/appinfo/routes.php');
        $message = 'A route lists lots through shillinq.';
        $this->assertDoesNotMatchRegularExpression(pattern: "/'name'\s*=>\s*'(inventoryLot|lot|lots)#/", string: $routes, message: $message);
        $this->assertDoesNotMatchRegularExpression(pattern: "#'url'\s*=>\s*'/api/(inventory-lots|lots)['/]#", string: $routes, message: $message);
    }
}
