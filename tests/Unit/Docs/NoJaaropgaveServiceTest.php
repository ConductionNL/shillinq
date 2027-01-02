<?php

/**
 * The annual payroll statement has one live home, and it is Humaniq.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Docs
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/payroll-engine-nl/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Docs;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Scenario "The jaaropgave has one live home": no statement code in lib/, docs point at Humaniq.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
final class NoJaaropgaveServiceTest extends TestCase {

	/**
	 * Root of the app checkout.
	 *
	 * @return string
	 */
	private function root(): string {
		return dirname(__DIR__, 3);
	}

	/**
	 * No class or file under lib/ is named after the annual statement.
	 *
	 * @return void
	 */
	public function testNoJaaropgaveClassExistsInLib(): void {
		$found = [];
		$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($this->root().'/lib', RecursiveDirectoryIterator::SKIP_DOTS));
		foreach ($iterator as $file) {
			if ($file->getExtension() !== 'php') {
				continue;
			}

			if (preg_match('/jaaropgave|annualstatement|annualpayrollstatement/i', $file->getFilename()) === 1) {
				$found[] = $file->getPathname();
			}

			if (preg_match('/^\s*(?:final\s+|abstract\s+)?class\s+\w*(?:Jaaropgave|AnnualStatement)\w*/mi', (string) file_get_contents($file->getPathname())) === 1) {
				$found[] = $file->getPathname();
			}
		}

		$this->assertSame([], $found, 'Shillinq carries no jaaropgave service, Humaniq owns it.');
	}

	/**
	 * The payroll developer guide says Humaniq produces the statement.
	 *
	 * @return void
	 */
	public function testDocsPointAtHumaniq(): void {
		$guide = (string) file_get_contents($this->root().'/docs/Features/payroll-engine-nl/developer-guide.md');
		$this->assertMatchesRegularExpression('/jaaropgave[^.]*produced by Humaniq/is', $guide);
	}
}
