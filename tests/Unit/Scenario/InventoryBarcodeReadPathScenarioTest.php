<?php

/**
 * Scenario test for how barcodes are listed: through OpenRegister, with no shillinq path in the call.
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
 * @spec openspec/specs/inventory-barcode-sku/spec.md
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
 * One test per half of the scenario: the seeded barcodes OpenRegister lists, and the absence of a shillinq list path.
 */
final class InventoryBarcodeReadPathScenarioTest extends TestCase
{
    /**
     * Scenario: Warehouse manager retrieves barcode list via the OpenRegister API (the data half).
     *
     * The demo data the app ships seeds Barcode records into the shillinq register, each with its code.
     *
     * @return void
     */
    public function testTheDemoDataSeedsBarcodesIntoTheShillinqRegister(): void
    {
        $mock = json_decode(
            json: (string) file_get_contents(dirname(__DIR__, 3) . '/lib/Settings/shillinq_mock_register.json'),
            associative: true,
            flags: JSON_THROW_ON_ERROR
        );

        $barcodes = [];
        foreach ($mock['components']['objects'] as $object) {
            if (($object['@self']['schema'] ?? null) === 'Barcode') {
                $barcodes[] = $object;
            }
        }

        $this->assertGreaterThanOrEqual(minimum: 3, actual: count($barcodes));
        $codes = [];
        foreach ($barcodes as $barcode) {
            $this->assertSame(expected: 'shillinq', actual: $barcode['@self']['register']);
            $this->assertNotSame(expected: '', actual: (string) ($barcode['barcode'] ?? ''));
            $codes[] = $barcode['barcode'];
        }

        $this->assertSame(expected: $codes, actual: array_values(array_unique($codes)), message: 'Barcodes repeat.');
        $this->assertArrayHasKey(key: 'barcode', array: RegisterSchema::schema(slug: 'Barcode')['properties']);
    }

    /**
     * Scenario: Warehouse manager retrieves barcode list via the OpenRegister API (the shillinq half).
     *
     * No class or route of shillinq lists barcodes (the lookup by code is a different call), so the generic OpenRegister list is the only call path.
     *
     * @return void
     */
    public function testNoShillinqSideBarcodeListPathExists(): void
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
            if (preg_match('/\bclass\s+Barcode(List|Index)?(Controller|Mapper|Repository)\b/', (string) file_get_contents($path)) === 1) {
                $found[] = $path;
            }
        }

        $this->assertSame(expected: [], actual: $found, message: 'A shillinq-side barcode list path is back.');

        $routes  = (string) file_get_contents($root . '/appinfo/routes.php');
        $message = 'A route lists barcodes through shillinq.';
        $this->assertDoesNotMatchRegularExpression(pattern: "/'name'\s*=>\s*'(barcode|barcodes|barcodeList)#/", string: $routes, message: $message);
        $this->assertDoesNotMatchRegularExpression(
            pattern: "#'url'\s*=>\s*'/api/(barcodes|inventory-barcodes)['/]#",
            string: $routes,
            message: $message
        );
    }
}
