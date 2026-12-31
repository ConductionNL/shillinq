<?php

/**
 * Scenarios of bookkeeping-waterschappen-bbv-variant: the dashboard page route
 * is left to the app shell while its data sits under /api, and the technical
 * doc names the compliance thresholds.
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
 * @spec openspec/specs/bookkeeping-waterschappen-bbv-variant/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Scenario;

use PHPUnit\Framework\TestCase;

/**
 * One test per scenario, over the route table, the manifest fragment and the doc.
 */
final class BbvDashboardPageRouteScenarioTest extends TestCase
{
    /**
     * The URLs of every route declared in appinfo/routes.php.
     *
     * @return array<int,string>
     */
    private function declaredUrls(): array
    {
        $source  = (string) file_get_contents(dirname(__DIR__, 3) . '/appinfo/routes.php');
        $matches = [];
        preg_match_all("/'url'\s*=>\s*'([^']+)'/", $source, $matches);

        return $matches[1];
    }

    /**
     * Scenario: the page route is not swallowed by JSON.
     *
     * @return void
     */
    public function testTheDashboardPageRouteBelongsToTheAppShellAndItsDataToApi(): void
    {
        $fragment = json_decode(
            (string) file_get_contents(dirname(__DIR__, 3) . '/src/manifest.d/bookkeeping-waterschappen-bbv-variant-04-manifest-routes.json'),
            true
        );
        $this->assertIsArray(actual: $fragment);

        $pageRoutes = array_column(array: $fragment['pages'], column_key: 'route');
        $this->assertContains(needle: '/bbv-dashboard', haystack: $pageRoutes);

        $urls = $this->declaredUrls();
        $this->assertNotContains(needle: '/bbv-dashboard', haystack: $urls, message: 'A server route swallows the page route.');
        $this->assertContains(needle: '/api/bbv-dashboard', haystack: $urls);
    }

    /**
     * Scenario: a developer finds the thresholds.
     *
     * @return void
     */
    public function testTheTechnicalDocNamesTheSeventyFiveAndNinetyPercentThresholds(): void
    {
        $doc = (string) file_get_contents(dirname(__DIR__, 3) . '/docs/Technical/waterschappen-bbv-variant.md');

        $this->assertMatchesRegularExpression(pattern: '/on-track.{0,12}75\s*%.{0,20}at-risk.{0,12}90\s*%/s', string: $doc);
    }
}
