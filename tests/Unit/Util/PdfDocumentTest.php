<?php

/**
 * PdfDocumentTest — the PDF document writer assembles objects with a valid cross-reference table.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Util
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Util;

use OCA\Shillinq\Util\PdfDocument;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Util\PdfDocument.
 */
#[CoversClass(PdfDocument::class)]
final class PdfDocumentTest extends TestCase {

	/**
	 * Objects are written in number order with correct byte offsets in the xref.
	 *
	 * @return void
	 */
	public function testAssembleWritesHeaderObjectsXrefAndTrailer(): void {
		$pdf = (new PdfDocument())->assemble(objects: [2 => '<< /Type /Pages >>', 1 => '<< /Type /Catalog >>']);

		self::assertStringStartsWith(prefix: "%PDF-1.7\n", string: $pdf);
		self::assertStringEndsWith(suffix: '%%EOF', string: $pdf);

		$first = strpos($pdf, "1 0 obj\n<< /Type /Catalog >>\nendobj\n");
		$second = strpos($pdf, "2 0 obj\n<< /Type /Pages >>\nendobj\n");
		self::assertNotFalse(condition: $first);
		self::assertNotFalse(condition: $second);
		self::assertLessThan(expected: $second, actual: $first);

		$xref = strpos($pdf, "xref\n");
		self::assertStringContainsString(
			needle: "xref\n0 3\n0000000000 65535 f \n" . sprintf("%010d 00000 n \n", $first) . sprintf("%010d 00000 n \n", $second),
			haystack: $pdf
		);
		$trailer = '<< /Size 3 /Root 1 0 R /ID [<' . md5((string)$xref) . '> <' . md5($xref . '-2') . '>] >>';
		self::assertStringContainsString(needle: $trailer, haystack: $pdf);
		self::assertStringContainsString(needle: "startxref\n" . $xref . "\n%%EOF", haystack: $pdf);
	}//end testAssembleWritesHeaderObjectsXrefAndTrailer()

	/**
	 * No objects give an xref with only the free entry and size one.
	 *
	 * @return void
	 */
	public function testAssembleWithoutObjectsHasOnlyTheFreeEntry(): void {
		$pdf = (new PdfDocument())->assemble(objects: []);

		self::assertStringContainsString(needle: "xref\n0 1\n0000000000 65535 f \ntrailer\n<< /Size 1 ", haystack: $pdf);
	}//end testAssembleWithoutObjectsHasOnlyTheFreeEntry()

	/**
	 * Backslashes and parentheses are escaped, control characters dropped, tab and newline kept.
	 *
	 * @return void
	 */
	public function testEscapeStringEscapesDelimitersAndDropsControlCharacters(): void {
		$escaped = (new PdfDocument())->escapeString(value: "a\\b (c)\x01\x1F\td\n");

		self::assertSame(expected: "a\\\\b \\(c\\)\td\n", actual: $escaped);
	}//end testEscapeStringEscapesDelimitersAndDropsControlCharacters()
}//end class
