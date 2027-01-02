<?php

/**
 * Unit tests for the PDF/A-3b writer (facturx-pdfa3-invoice, REQ-EINV-011).
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service\EInvoice;

use DateTimeImmutable;
use DateTimeZone;
use OCA\Shillinq\Service\EInvoice\PdfA3Writer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Structure of the written PDF, the text encoding and the resource guard.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
#[CoversClass(PdfA3Writer::class)]
final class PdfA3WriterTest extends TestCase {
	/**
	 * Write a small document.
	 *
	 * @param PdfA3Writer  $writer     The writer.
	 * @param string|null  $annotation An annotation, or null.
	 *
	 * @return string
	 */
	private function write(PdfA3Writer $writer, ?string $annotation = null): string {
		return $writer->write(
			contentStream: 'BT /F1 12 Tf 56 770 Td (Hello) Tj ET',
			annotation: $annotation,
			attachment: [
				'filename' => 'data.xml',
				'content' => '<a/>',
				'mimeType' => 'text/xml',
				'description' => 'Data (1)',
				'relationship' => 'Data',
			],
			meta: [
				'title' => 'A & B',
				'xmp' => '<rdf:Description rdf:about=""/>',
				'date' => new DateTimeImmutable('2027-01-02 03:04:05', new DateTimeZone('UTC')),
			]
		);
	}//end write()

	/**
	 * Every cross-reference entry points at its object, the trailer names the
	 * size and carries an ID, and the streams declare their exact length.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/facturx-pdfa3-invoice/specs/bookkeeping-einvoicing-ubl-peppol/spec.md#requirement-req-einv-011-the-invoice-pdf-of-the-cii-profile-shall-be-pdfa-3-factur-x
	 */
	public function testTheCrossReferenceAndTrailerAreExact(): void {
		$pdf = $this->write(writer: new PdfA3Writer());

		self::assertStringStartsWith("%PDF-1.7\n%\xE2\xE3\xCF\xD3\n", $pdf);
		self::assertSame(1, preg_match('/\nxref\n0 (\d+)\n/', $pdf, $size));
		self::assertSame('13', $size[1]);
		$table = explode("\n", substr($pdf, (strpos($pdf, "\nxref\n") + 6)));
		for ($i = 1; $i <= 12; $i++) {
			$offset = (int)substr($table[($i + 1)], 0, 10);
			self::assertSame($i . ' 0 obj', substr($pdf, $offset, strlen($i . ' 0 obj')));
		}

		self::assertMatchesRegularExpression('#trailer\n<< /Size 13 /Root 1 0 R /ID \[<[0-9a-f]{32}> <[0-9a-f]{32}>\] >>#', $pdf);
		self::assertSame(1, preg_match('#startxref\n(\d+)\n%%EOF\n$#', $pdf, $start));
		self::assertSame("xref\n", substr($pdf, (int)$start[1], 5));
		self::assertStringContainsString("/Length 4 >>\nstream\n<a/>\nendstream", $pdf);
	}//end testTheCrossReferenceAndTrailerAreExact()

	/**
	 * The attachment, the metadata and the annotation land where the caller put them.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/facturx-pdfa3-invoice/specs/bookkeeping-einvoicing-ubl-peppol/spec.md#requirement-req-einv-011-the-invoice-pdf-of-the-cii-profile-shall-be-pdfa-3-factur-x
	 */
	public function testTheAttachmentMetadataAndAnnotation(): void {
		$pdf = $this->write(writer: new PdfA3Writer(), annotation: '<< /Type /Annot /Subtype /Link /F 4 >>');

		self::assertStringContainsString('/F (data.xml) /UF (data.xml) /AFRelationship /Data /Desc (Data \\(1\\))', $pdf);
		self::assertStringContainsString("/ModDate (D:20270102030405+00'00') /Size 4", $pdf);
		self::assertStringContainsString('<rdf:li xml:lang="x-default">A &amp; B</rdf:li>', $pdf);
		self::assertStringContainsString('<xmp:CreateDate>2027-01-02T03:04:05+00:00</xmp:CreateDate>', $pdf);
		self::assertStringContainsString('<rdf:Description rdf:about=""/></rdf:RDF>', $pdf);
		self::assertStringContainsString("13 0 obj\n<< /Type /Annot /Subtype /Link /F 4 >>", $pdf);
		self::assertStringContainsString('/Annots [13 0 R]', $pdf);
		self::assertStringNotContainsString('/Annots', $this->write(writer: new PdfA3Writer()));
	}//end testTheAttachmentMetadataAndAnnotation()

	/**
	 * Text is encoded as Windows-1252 and a character outside it becomes '?'.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/facturx-pdfa3-invoice/specs/bookkeeping-einvoicing-ubl-peppol/spec.md#requirement-req-einv-011-the-invoice-pdf-of-the-cii-profile-shall-be-pdfa-3-factur-x
	 */
	public function testTextIsEncodedForTheEmbeddedFont(): void {
		self::assertSame("caf\xE9 \x80 ?", (new PdfA3Writer())->encodeText(text: 'café € ł'));
		self::assertSame('(a\\(b\\)c\\\\)', PdfA3Writer::pdfString(value: "a(b)c\\\x01"));
	}//end testTextIsEncodedForTheEmbeddedFont()

	/**
	 * A missing resource stops the write instead of producing a PDF that
	 * claims PDF/A without its font or profile.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/facturx-pdfa3-invoice/specs/bookkeeping-einvoicing-ubl-peppol/spec.md#requirement-req-einv-011-the-invoice-pdf-of-the-cii-profile-shall-be-pdfa-3-factur-x
	 */
	public function testAMissingResourceRefuses(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('PDF/A resource missing: sRGB.icc');

		$this->write(writer: new PdfA3Writer(resourceDir: sys_get_temp_dir() . '/no-such-pdfa-dir'));
	}//end testAMissingResourceRefuses()
}//end class
