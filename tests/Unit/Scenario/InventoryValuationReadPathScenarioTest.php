<?php

/**
 * Scenario of inventory-valuation-fifo-avg: the current valuation is read through
 * OpenRegister's generic list, and the schema declares the fields the list carries.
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
 * @spec openspec/specs/inventory-valuation-fifo-avg/spec.md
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
 * One test per half of the scenario: the schema's fields, and the absent shillinq-side list path.
 */
final class InventoryValuationReadPathScenarioTest extends TestCase
{
    /**
     * Scenario: Warehouse manager inspects current valuation via the OR API (the fields the list carries).
     *
     * @return void
     */
    public function testTheValuationSchemaDeclaresTheFieldsTheListCarries(): void
    {
        $properties = RegisterSchema::schema(slug: 'InventoryValuation')['properties'];

        foreach (['quantity', 'unitCost', 'totalValue', 'valuationMethod', 'warehouse', 'status'] as $field) {
            $this->assertArrayHasKey(key: $field, array: $properties, message: $field . ' is not declared on InventoryValuation.');
        }
    }

    /**
     * Scenario: Warehouse manager inspects current valuation via the OR API (the shillinq half).
     *
     * @return void
     */
    public function testNoShillinqSideValuationListPathExists(): void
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
            if (preg_match('/\bclass\s+InventoryValuation(Controller|Mapper|Repository)\b/', $source) === 1) {
                $found[] = $path;
            }
        }

        $this->assertSame(expected: [], actual: $found, message: 'A shillinq-side valuation list path is back.');

        $routes = (string) file_get_contents($root . '/appinfo/routes.php');
        $message = 'A route lists valuations through shillinq.';
        $this->assertDoesNotMatchRegularExpression(
            pattern: "/'name'\s*=>\s*'(inventoryValuation|valuation|valuations)#/",
            string: $routes,
            message: $message
        );
        $this->assertDoesNotMatchRegularExpression(
            pattern: "#'url'\s*=>\s*'/api/(inventory-valuations?|valuations?)['/]#",
            string: $routes,
            message: $message
        );
    }
}
