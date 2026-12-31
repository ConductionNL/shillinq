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
 * The audit trail comes from OpenRegister and the variance figures are
 * aggregated by the register, so lib/ holds no audit table writer, no
 * app-local events log and no variance service.
 */
class NoAppLocalAuditOrVarianceCodeTest extends TestCase {

	/**
	 * Every PHP file under lib/.
	 *
	 * @return array<string, string> Path to contents.
	 */
	private function sources(): array {
		$found = [];
		$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(dirname(__DIR__, 3).'/lib', RecursiveDirectoryIterator::SKIP_DOTS));
		foreach ($files as $file) {
			if ($file->getExtension() === 'php') {
				$found[$file->getPathname()] = (string)file_get_contents($file->getPathname());
			}
		}

		return $found;
	}//end sources()

	/**
	 * No code writes to a `journal_audit_*` table or keeps its own events log.
	 *
	 * @spec openspec/specs/bookkeeping-journal-entries/spec.md#scenario-reviewer-confirms-no-audit-duplication
	 *
	 * @return void
	 */
	public function testNoCodeDuplicatesTheAuditTrail(): void {
		$sources = $this->sources();
		$this->assertGreaterThan(minimum: 50, actual: count($sources));
		foreach ($sources as $path => $code) {
			$this->assertStringNotContainsStringIgnoringCase(needle: 'journal_audit', haystack: $code, message: $path);
			$this->assertSame(expected: 0, actual: preg_match('/(events?_?log|auditLog)\s*(=|\()/i', (string)preg_replace('#/\*.*?\*/|//[^\n]*#s', '', $code)), message: $path.' keeps its own log');
		}
	}//end testNoCodeDuplicatesTheAuditTrail()

	/**
	 * No service file is named after a variance report.
	 *
	 * @spec openspec/specs/bookkeeping-reconciliation-reports/spec.md#scenario-reviewer-confirms-no-variance-report-service
	 *
	 * @return void
	 */
	public function testNoVarianceReportServiceExists(): void {
		$this->assertSame(expected: [], actual: glob(dirname(__DIR__, 3).'/lib/Service/*Variance*.php'));
		$this->assertSame(expected: [], actual: glob(dirname(__DIR__, 3).'/lib/Service/*/*Variance*.php'));
	}//end testNoVarianceReportServiceExists()
}//end class
