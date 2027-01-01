<?php

/**
 * Architecture test: the jaaropgave has one live home, and it is Humaniq.
 *
 * Shillinq books payroll journals but never produces the annual statement
 * (jaaropgave). No class, trait, interface or method under lib/ may carry
 * the name, and the payroll documentation names Humaniq as the place it is
 * made.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/payroll-engine-nl/spec.md#scenario-the-jaaropgave-has-one-live-home
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Tests that no jaaropgave service exists in lib/ and the docs point at Humaniq.
 */
class PayrollJaaropgaveHomeTest extends TestCase {

	/**
	 * The PHP files under lib/.
	 *
	 * @return array<int, string> Absolute paths.
	 */
	private function libFiles(): array {
		$root  = dirname(__DIR__, 3).'/lib';
		$files = [];
		$walk  = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, RecursiveDirectoryIterator::SKIP_DOTS));
		foreach ($walk as $file) {
			if ($file->getExtension() === 'php') {
				$files[] = $file->getPathname();
			}
		}

		return $files;
	}//end libFiles()

	/**
	 * No file, class, interface, trait or method under lib/ is named jaaropgave.
	 *
	 * @return void
	 */
	public function testNoJaaropgaveServiceExists(): void {
		$files = $this->libFiles();
		self::assertNotEmpty($files, 'lib/ holds PHP files, so the search is meaningful');

		foreach ($files as $path) {
			self::assertStringNotContainsStringIgnoringCase('jaaropgave', basename($path), $path);
			$declared = preg_match('/\b(class|interface|trait|enum|function)\s+\w*jaaropgave\w*/i', (string)file_get_contents($path));
			self::assertSame(0, $declared, $path.' declares a jaaropgave symbol');
		}
	}//end testNoJaaropgaveServiceExists()

	/**
	 * The payroll user guide sends the reader to Humaniq for the jaaropgave.
	 *
	 * @return void
	 */
	public function testTheDocsPointAtHumaniq(): void {
		$guide = (string)file_get_contents(dirname(__DIR__, 3).'/docs/Features/payroll-engine-nl/user-guide-nl.md');

		self::assertMatchesRegularExpression('/jaaropgave maak je in Humaniq/', $guide);
	}//end testTheDocsPointAtHumaniq()
}//end class
