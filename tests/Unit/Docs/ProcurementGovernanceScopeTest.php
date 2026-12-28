<?php

/**
 * Unit tests for the scope the procurement-governance change settled: every purchaseq slug has a recorded
 * decision, and no jurisdiction-locked screening capability was built.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Docs
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/procurement-governance/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters

namespace OCA\Shillinq\Tests\Unit\Docs;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Reads the archived design of the change and the shipped schemas and file names.
 */
class ProcurementGovernanceScopeTest extends TestCase {

	/**
	 * The rows of the decision table in the archived design, as cells.
	 *
	 * @return array<int, array<int, string>>
	 */
	private static function decisionRows(): array {
		$design = dirname(__DIR__, 3) . '/openspec/changes/archive/2026-07-15-procurement-governance/design.md';
		$rows   = [];
		foreach (file($design, FILE_IGNORE_NEW_LINES) as $line) {
			if (preg_match('/^\|\s*\d+\s*\|/', $line) === 1) {
				$rows[] = array_map('trim', explode('|', trim($line, '| ')));
			}
		}

		return $rows;

	}//end decisionRows()

	/**
	 * The decision table dispositions all ten slugs, each with a known disposition.
	 *
	 * @return void
	 */
	public function testTheDecisionTableDispositionsAllTenSlugs(): void {
		$rows = self::decisionRows();
		self::assertCount(10, $rows);

		foreach ($rows as $row) {
			self::assertMatchesRegularExpression('/`[a-z0-9-]+`/', $row[1], 'row ' . $row[0] . ' names its slug');
			self::assertMatchesRegularExpression(
				'/already-shipped|already-covered|drop|build/i',
				$row[3],
				'row ' . $row[0] . ' carries a disposition'
			);
		}

	}//end testTheDecisionTableDispositionsAllTenSlugs()

	/**
	 * Only supplier onboarding and the framework agreement are marked build.
	 *
	 * @return void
	 */
	public function testOnlySupplierOnboardingAndTheFrameworkAgreementAreBuilt(): void {
		$built = [];
		foreach (self::decisionRows() as $row) {
			if (preg_match('/\bbuild\b/i', $row[3]) === 1) {
				$built[] = $row[1];
			}
		}

		self::assertCount(2, $built);
		self::assertStringContainsString('supplier-onboarding', $built[0]);
		self::assertStringContainsString('raamovereenkomst', $built[1]);

	}//end testOnlySupplierOnboardingAndTheFrameworkAgreementAreBuilt()

	/**
	 * No file name and no schema name under lib/ or src/ carries a jurisdiction-locked screening capability.
	 *
	 * @return void
	 */
	public function testNoJurisdictionLockedScreeningCapabilityIsBuilt(): void {
		$root    = dirname(__DIR__, 3);
		$pattern = '/bibob|mvi-?sroi|wnra/i';

		foreach (['lib', 'src'] as $dir) {
			$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/' . $dir, RecursiveDirectoryIterator::SKIP_DOTS));
			foreach ($files as $file) {
				self::assertSame(0, preg_match($pattern, $file->getFilename()), $file->getPathname());
			}
		}

		foreach (glob($root . '/lib/Settings/register.d/*.json') as $fragment) {
			$data = json_decode((string) file_get_contents($fragment), true);
			foreach (array_keys($data['components']['schemas'] ?? []) as $schema) {
				self::assertSame(0, preg_match($pattern, (string) $schema), $fragment . ' declares ' . $schema);
			}
		}

	}//end testNoJurisdictionLockedScreeningCapabilityIsBuilt()

}//end class
