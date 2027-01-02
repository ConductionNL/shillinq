<?php

/**
 * Scenario test for how the lease register is listed: through OpenRegister, with no shillinq path in the call.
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
 * @spec openspec/specs/bookkeeping-lease-contracts/spec.md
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
 * One test per half of the scenario: the seeded leases OpenRegister lists, and the absence of a shillinq list path.
 */
final class LeaseRegisterReadPathScenarioTest extends TestCase
{
    /**
     * Scenario: Operator views the lease register via the OpenRegister API (the data half).
     *
     * The demo data the app ships seeds LeaseContract records into the shillinq register, each with its lease number.
     *
     * @return void
     */
    public function testTheDemoDataSeedsLeaseContractsIntoTheShillinqRegister(): void
    {
        $mock = json_decode(
            json: (string) file_get_contents(dirname(__DIR__, 3) . '/lib/Settings/shillinq_mock_register.json'),
            associative: true,
            flags: JSON_THROW_ON_ERROR
        );

        $leases = [];
        foreach ($mock['components']['objects'] as $object) {
            if (($object['@self']['schema'] ?? null) === 'LeaseContract') {
                $leases[] = $object;
            }
        }

        $this->assertGreaterThanOrEqual(minimum: 3, actual: count($leases));
        $numbers = [];
        foreach ($leases as $lease) {
            $this->assertSame(expected: 'shillinq', actual: $lease['@self']['register']);
            $this->assertNotSame(expected: '', actual: (string) ($lease['leaseNumber'] ?? ''));
            $numbers[] = $lease['leaseNumber'];
        }

        $this->assertSame(expected: $numbers, actual: array_values(array_unique($numbers)), message: 'Lease numbers repeat.');
        $this->assertArrayHasKey(key: 'leaseNumber', array: RegisterSchema::schema(slug: 'LeaseContract')['properties']);
    }

    /**
     * Scenario: Operator views the lease register via the OpenRegister API (the shillinq half).
     *
     * No class or route of shillinq lists lease contracts (the schedule, disclosure and audit-pack calls are different),
     * so the generic OpenRegister list is the only call path.
     *
     * @return void
     */
    public function testNoShillinqSideLeaseRegisterListPathExists(): void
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
            if (preg_match('/\bclass\s+Lease(Contract|Register)(List|Index)?(Controller|Mapper|Repository)\b/', $source) === 1) {
                $found[] = $path;
            }
        }

        $this->assertSame(expected: [], actual: $found, message: 'A shillinq-side lease register path is back.');

        $routes  = (string) file_get_contents($root . '/appinfo/routes.php');
        $message = 'A route lists lease contracts through shillinq.';
        $this->assertDoesNotMatchRegularExpression(
            pattern: "/'name'\s*=>\s*'(lease#(index|list|register)|leaseContracts?#|leaseRegister#)/",
            string: $routes,
            message: $message
        );
        $this->assertDoesNotMatchRegularExpression(
            pattern: "#'url'\s*=>\s*'/api/(leases|lease-contracts)'#",
            string: $routes,
            message: $message
        );
    }
}
