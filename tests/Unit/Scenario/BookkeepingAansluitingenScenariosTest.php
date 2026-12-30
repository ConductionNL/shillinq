<?php

/**
 * Scenario tests for the bookkeeping-aansluitingen spec.
 *
 * Each test checks the shipped code against the GIVEN of one spec scenario and
 * asserts its THEN. The scenario has no screen of its own, so this suite is its
 * proof instead of a Playwright test.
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
 * @spec openspec/specs/bookkeeping-aansluitingen/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Scenario;

use PHPUnit\Framework\TestCase;

/**
 * One test per bookkeeping-aansluitingen scenario the source tree decides.
 */
final class BookkeepingAansluitingenScenariosTest extends TestCase {

	/**
	 * Scenario: Reviewer confirms no parallel report-builder register.
	 *
	 * @return void
	 */
	public function testNoParallelReportBuilderRegisterExists(): void {
		$services = dirname(__DIR__, 3) . '/lib/Service';

		self::assertSame([], (array)glob($services . '/*ReportBuilder*.php'));

		foreach (['AansluitingService', 'AansluitingCalculator'] as $class) {
			self::assertFileExists($services . '/' . $class . '.php');
		}

		$register = (string)file_get_contents(dirname(__DIR__, 3) . '/lib/Settings/register.d/bookkeeping-aansluitingen.json');
		self::assertStringContainsString('"Aansluiting"', $register);
		self::assertStringContainsString('"AansluitingResult"', $register);
	}//end testNoParallelReportBuilderRegisterExists()

	/**
	 * Scenario: Aansluiting Resultaten page surfaces the drill-down.
	 *
	 * @return void
	 */
	public function testResultDetailPageSurfacesTheDrillDown(): void {
		$root     = dirname(__DIR__, 3);
		$manifest = json_decode((string)file_get_contents($root . '/src/manifest.json'), true);
		self::assertIsArray($manifest);

		$detail = null;
		foreach ((array)$manifest['pageInstances'] as $page) {
			if (($page['params']['id'] ?? null) === 'AansluitingResultDetail') {
				$detail = $page['params'];
			}
		}

		self::assertNotNull($detail, 'AansluitingResultDetail page is declared');
		self::assertSame('AansluitingResult', $detail['schema']);
		foreach (['sourceATotal', 'sourceBTotal', 'differenceCents', 'withinTolerance', 'status', 'lineDeltas'] as $field) {
			self::assertContains($field, $detail['include'], "Detail page shows $field");
		}

		$fragment    = json_decode((string)file_get_contents($root . '/lib/Settings/register.d/bookkeeping-aansluitingen.json'), true);
		$transitions = $fragment['components']['schemas']['AansluitingResult']['x-openregister-lifecycle']['transitions'];
		foreach (['explain', 'resolve', 'reopen'] as $action) {
			self::assertArrayHasKey($action, $transitions, "Lifecycle action $action exists for the buttons");
		}
	}//end testResultDetailPageSurfacesTheDrillDown()

	/**
	 * Scenario: Open-count aggregation excludes resolved results.
	 *
	 * @return void
	 */
	public function testOpenCountAggregationOnlyCountsOpenResults(): void {
		$fragment    = json_decode((string)file_get_contents(dirname(__DIR__, 3) . '/lib/Settings/register.d/bookkeeping-aansluitingen.json'), true);
		$aggregation = $fragment['components']['schemas']['AansluitingResult']['x-openregister-aggregations']['openCountByAdministration'];

		self::assertSame('count', $aggregation['metric']);
		self::assertSame(['administrationId'], $aggregation['groupBy']);
		self::assertSame(['status' => 'open'], $aggregation['filter']);
	}//end testOpenCountAggregationOnlyCountsOpenResults()
}//end class
