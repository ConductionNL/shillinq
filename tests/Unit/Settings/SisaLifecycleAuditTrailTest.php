<?php

/**
 * SisaLifecycleAuditTrailTest
 *
 * @category Tests
 * @package  OCA\Shillinq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://shillinq.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Settings;

use OCA\Shillinq\Tests\Unit\Service\Support\RegisterSchema;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * The SiSa schemas leave their lifecycle audit to OpenRegister.
 *
 * Each schema declares a lifecycle and switches OpenRegister's audit trail on,
 * so every transition is recorded there; no shillinq class writes its own audit
 * entry for them.
 *
 * @spec openspec/specs/bookkeeping-sisa-reporting/spec.md
 */
#[CoversNothing]
final class SisaLifecycleAuditTrailTest extends TestCase {

	/**
	 * The schemas the scenario names.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function sisaSchemas(): array {
		return [
			'APTransaction' => ['APTransaction'],
			'ARInvoice'     => ['ARInvoice'],
			'JournalEntry'  => ['JournalEntry'],
			'AuditDocument' => ['AuditDocument'],
		];
	}//end sisaSchemas()

	/**
	 * A schema with a lifecycle has OpenRegister's audit trail switched on.
	 *
	 * @param string $slug The schema slug.
	 *
	 * @spec openspec/specs/bookkeeping-sisa-reporting/spec.md
	 *
	 * @return void
	 */
	#[DataProvider('sisaSchemas')]
	public function testATransitionIsAuditedByOpenRegister(string $slug): void {
		$schema = RegisterSchema::schema(slug: $slug);

		self::assertNotEmpty(actual: ($schema['x-openregister-lifecycle']['transitions'] ?? []), message: $slug.' declares lifecycle transitions');
		self::assertTrue(condition: (($schema['x-openregister-audit-trail']['enabled'] ?? false) === true), message: $slug.' switches the audit trail on');
	}//end testATransitionIsAuditedByOpenRegister()

	/**
	 * No shillinq class writes an app-local audit entry for one of these schemas.
	 *
	 * @spec openspec/specs/bookkeeping-sisa-reporting/spec.md
	 *
	 * @return void
	 */
	public function testShillinqWritesNoAppLocalAuditEntryForThem(): void {
		$lib       = dirname(__DIR__, 3).'/lib';
		$offenders = [];
		$files     = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($lib, RecursiveDirectoryIterator::SKIP_DOTS));
		foreach ($files as $file) {
			if ($file->getExtension() !== 'php') {
				continue;
			}

			$code = (string)file_get_contents($file->getPathname());
			if (preg_match('/AuditTrailMapper|createAuditTrail/', $code) !== 1) {
				continue;
			}

			foreach (array_keys(self::sisaSchemas()) as $slug) {
				if (preg_match('/[\'"]'.$slug.'[\'"]/', $code) === 1) {
					$offenders[] = substr($file->getPathname(), strlen($lib) + 1).' ('.$slug.')';
				}
			}
		}

		self::assertSame(expected: [], actual: $offenders);
	}//end testShillinqWritesNoAppLocalAuditEntryForThem()
}//end class
