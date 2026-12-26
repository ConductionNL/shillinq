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
}//end class
