<?php

/**
 * PayrollEngineJaaropgaveHomeScenarioTest — Shillinq carries no jaaropgave code and the docs point at Humaniq.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Scenario
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/payroll-engine-nl/spec.md#scenario-the-jaaropgave-has-one-live-home
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Scenario;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Searches lib/ for a jaaropgave class and reads the developer guide.
 */
final class PayrollEngineJaaropgaveHomeScenarioTest extends TestCase {

	/**
	 * No class under lib/ is named after the annual statement.
	 *
	 * @return void
	 */
	public function testNoJaaropgaveServiceExists(): void {
		$root     = dirname(__DIR__, 3) . '/lib';
		$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, RecursiveDirectoryIterator::SKIP_DOTS));
		$found    = [];
		foreach ($iterator as $file) {
			if ($file->getExtension() === 'php' && stripos($file->getFilename(), 'jaaropgave') !== false) {
				$found[] = $file->getPathname();
			}
		}

		self::assertSame([], $found, 'Shillinq must carry no jaaropgave class');

	}//end testNoJaaropgaveServiceExists()

	/**
	 * The developer guide says the jaaropgave is produced by Humaniq.
	 *
	 * @return void
	 */
	public function testTheDocsPointAtHumaniq(): void {
		$guide = (string)file_get_contents(dirname(__DIR__, 3) . '/docs/Features/payroll-engine-nl/developer-guide.md');

		self::assertMatchesRegularExpression('/jaaropgave itself is produced by\s+Humaniq/i', $guide);

	}//end testTheDocsPointAtHumaniq()
}//end class
