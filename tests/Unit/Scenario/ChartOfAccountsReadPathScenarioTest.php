<?php

/**
 * Scenario of bookkeeping-chart-of-accounts: the chart of accounts is read
 * through OpenRegister's generic list, with no shillinq controller in the call path.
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
 * @spec openspec/specs/bookkeeping-chart-of-accounts/spec.md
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
 * One test per scenario, over the source tree.
 */
final class ChartOfAccountsReadPathScenarioTest extends TestCase
{
    /**
     * Scenario: Operator inspects the chart of accounts via the OpenRegister API (the shillinq half).
     *
     * @return void
     */
    public function testNoShillinqSideAccountListPathExists(): void
    {
        $root  = dirname(__DIR__, 3);
        $files = [];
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
            if (preg_match('/\bclass\s+(Account|ChartOfAccounts|LedgerAccount)(Controller|Service|Mapper|Repository)\b/', $source) === 1) {
                $found[] = $path;
            }
        }

        $this->assertSame(expected: [], actual: $found, message: 'A shillinq-side chart-of-accounts path is back.');

        $routes = (string) file_get_contents($root . '/appinfo/routes.php');
        $message = 'A route lists accounts through shillinq.';
        $this->assertDoesNotMatchRegularExpression(
            pattern: "/'name'\s*=>\s*'(account|accounts|chartOfAccounts)#/",
            string: $routes,
            message: $message
        );
        $this->assertDoesNotMatchRegularExpression(
            pattern: "#'url'\s*=>\s*'/api/(chart-of-accounts|accounts)['/]#",
            string: $routes,
            message: $message
        );
    }
}
