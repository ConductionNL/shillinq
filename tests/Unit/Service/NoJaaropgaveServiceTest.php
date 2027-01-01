<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * The annual wage statement (jaaropgave) is made in Humaniq: shillinq holds no
 * service, class or method for it, and the payroll guide points there.
 *
 * @spec openspec/specs/payroll-engine-nl/spec.md#scenario-the-jaaropgave-has-one-live-home
 */
class NoJaaropgaveServiceTest extends TestCase {

	/**
	 * No class, function or file of lib/ is named after the jaaropgave.
	 *
	 * @return void
	 */
	public function testNoCodeIsNamedAfterTheJaaropgave(): void {
		$root = dirname(__DIR__, 3).'/lib';
		$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, RecursiveDirectoryIterator::SKIP_DOTS));
		$seen = 0;
		foreach ($files as $file) {
			if ($file->getExtension() !== 'php') {
				continue;
			}

			$seen++;
			$this->assertStringNotContainsStringIgnoringCase(needle: 'jaaropgave', haystack: $file->getFilename(), message: $file->getPathname());
			$declared = [];
			preg_match_all('/\b(?:class|interface|trait|function)\s+([A-Za-z0-9_]+)/', (string)file_get_contents($file->getPathname()), $declared);
			foreach ($declared[1] as $name) {
				$this->assertStringNotContainsStringIgnoringCase(needle: 'jaaropgave', haystack: $name, message: $file->getPathname());
			}
		}

		$this->assertGreaterThan(minimum: 50, actual: $seen);
	}//end testNoCodeIsNamedAfterTheJaaropgave()

	/**
	 * The payroll user guide sends the reader to Humaniq for the jaaropgave.
	 *
	 * @return void
	 */
	public function testTheGuidePointsAtHumaniq(): void {
		$guide = (string)file_get_contents(dirname(__DIR__, 3).'/docs/Features/payroll-engine-nl/user-guide-nl.md');

		$this->assertMatchesRegularExpression(pattern: '/jaaropgave[^\n]*Humaniq|Humaniq[^\n]*jaaropgave/i', string: $guide);
	}//end testTheGuidePointsAtHumaniq()
}//end class
