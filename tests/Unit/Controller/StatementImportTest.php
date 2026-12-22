<?php

/**
 * StatementImportTest — the payload is normalised and the format and contents are checked.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Controller;

use OCA\Shillinq\Controller\StatementImport;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Controller\StatementImport.
 */
#[CoversClass(StatementImport::class)]
final class StatementImportTest extends TestCase {

	/**
	 * Format is lower-cased and trimmed, the account trimmed, and contents kept raw.
	 *
	 * @return void
	 */
	public function testNormalisesThePayload(): void {
		$import = new StatementImport(
			administrationId: 'adm-1',
			payload: ['format' => ' CAMT053 ', 'contents' => " <xml/> ", 'glAccountId' => ' 1100 ']
		);

		self::assertSame(expected: 'adm-1', actual: $import->administrationId);
		self::assertSame(expected: 'camt053', actual: $import->format);
		self::assertSame(expected: ' <xml/> ', actual: $import->contents);
		self::assertSame(expected: '1100', actual: $import->glAccountId);
		self::assertTrue(condition: $import->supportedFormat());
		self::assertFalse(condition: $import->isEmpty());
	}//end testNormalisesThePayload()

	/**
	 * The three supported formats pass and others do not.
	 *
	 * @return void
	 */
	public function testSupportedFormats(): void {
		foreach (['camt053' => true, 'mt940' => true, 'csv' => true, 'ofx' => false, '' => false] as $format => $supported) {
			$import = new StatementImport(administrationId: 'adm-1', payload: ['format' => (string) $format]);

			self::assertSame(expected: $supported, actual: $import->supportedFormat(), message: 'format ' . $format);
		}
	}//end testSupportedFormats()

	/**
	 * Missing fields default to empty and whitespace-only contents count as empty.
	 *
	 * @return void
	 */
	public function testMissingAndBlankContentsAreEmpty(): void {
		$missing = new StatementImport(administrationId: 'adm-1', payload: []);
		$blank   = new StatementImport(administrationId: 'adm-1', payload: ['contents' => "  \n "]);

		self::assertSame(expected: '', actual: $missing->format);
		self::assertSame(expected: '', actual: $missing->glAccountId);
		self::assertTrue(condition: $missing->isEmpty());
		self::assertTrue(condition: $blank->isEmpty());
	}//end testMissingAndBlankContentsAreEmpty()
}//end class
