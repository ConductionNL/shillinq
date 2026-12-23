<?php

/**
 * Unit tests for InvoicePdfGenerator, including the hybrid PDF embed path
 * added by add-invoice-pdf-export-with-ubl-peppol-support (REQ-EINV-002)
 * and corrected by facturx-cii-conformance (REQ-EINV-002 / REQ-EINV-008):
 * the embedded filename is `ubl-invoice.xml` (not the Factur-X/ZUGFeRD
 * well-known `factur-x.xml`, since the payload is UBL not CII) and the
 * PDF's XMP metadata does NOT assert `pdfaid:part`/`pdfaid:conformance`
 * (the byte-writer emits no ICC OutputIntent and does not embed its font,
 * so no PDF/A conformance level is actually met).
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
 * @spec openspec/changes/facturx-cii-conformance/specs/bookkeeping-einvoicing-ubl-peppol/spec.md#req-einv-002
 * @spec openspec/changes/facturx-cii-conformance/specs/bookkeeping-einvoicing-ubl-peppol/spec.md#req-einv-008
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\Shillinq\Service\InvoicePdfGenerator;
use PHPUnit\Framework\TestCase;

/**
 * Covers the pre-existing plain-PDF path (regression) and the hybrid embed
 * path (REQ-EINV-002 / REQ-EINV-008).
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
final class InvoicePdfGeneratorTest extends TestCase {
	/**
	 * The HTML rendering keeps its {filename, html, mimeType} shape for the
	 * readers of the text (sales-invoice-document task 2.2 moved it from
	 * generatePdf(), which now renders through docudesk).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-24-sales-invoice-document/tasks.md#task-2.2
	 */
	public function testTheHtmlPathKeepsItsShape(): void {
		$generator = new InvoicePdfGenerator();
		$result = $generator->generateHtml(
			invoice: ['invoiceNumber' => '2026-0042', 'grossAmount' => 1210.0],
			lines: [],
			creditor: ['legalName' => 'Shillinq Consultancy B.V.'],
			recipient: ['legalName' => 'Gemeente Zuidoost']
		);

		self::assertSame(['filename', 'html', 'mimeType'], array_keys($result));
		self::assertSame('invoice-2026-0042.html', $result['filename']);
		self::assertSame('text/html', $result['mimeType']);
		self::assertStringContainsString('Gemeente Zuidoost', $result['html']);

	}//end testTheHtmlPathKeepsItsShape()

	/**
	 * The creditor's own details land in the document, apart from the recipient's.
	 *
	 * @return void
	 */
	public function testTheCreditorDetailsAreRenderedFromTheCreditor(): void {
		$result = (new InvoicePdfGenerator())->generateHtml(
			invoice: ['invoiceNumber' => '2026-0043'],
			lines: [],
			creditor: ['legalName' => 'Shillinq Consultancy B.V.', 'iban' => 'NL91ABNA0417164300'],
			recipient: ['legalName' => 'Gemeente Zuidoost']
		);

		self::assertStringContainsString('Shillinq Consultancy B.V.', $result['html']);
		self::assertStringContainsString('NL91ABNA0417164300', $result['html']);

	}//end testTheCreditorDetailsAreRenderedFromTheCreditor()

	/**
	 * REQ-EINV-002 scenario 1: the hybrid export embeds the XML as
	 * AFRelationship=Alternative under the truthful `ubl-invoice.xml`
	 * filename — NOT the Factur-X/ZUGFeRD well-known `factur-x.xml` name,
	 * since the embedded payload is UBL, not UN/CEFACT CII.
	 *
	 * @return void
	 */
	public function testHybridExportEmbedsXmlAsAlternativeAssociatedFile(): void {
		$generator = new InvoicePdfGenerator();
		$ublXml = '<Invoice><cbc:ID>2026-0042</cbc:ID></Invoice>';

		$result = $generator->generateHybridPdf(
			invoice: ['invoiceNumber' => '2026-0042', 'grossAmount' => 1210.0, 'currency' => 'EUR'],
			lines: [],
			ublXml: $ublXml
		);

		self::assertSame(['filename', 'pdf', 'mimeType', 'embeddedXmlFilename'], array_keys($result));
		self::assertSame('application/pdf', $result['mimeType']);
		self::assertSame(InvoicePdfGenerator::HYBRID_XML_FILENAME, $result['embeddedXmlFilename']);
		self::assertSame('ubl-invoice.xml', $result['embeddedXmlFilename']);

		$pdf = $result['pdf'];
		self::assertStringStartsWith('%PDF-1.7', $pdf);
		self::assertStringContainsString('%%EOF', $pdf);
		self::assertStringContainsString('/AFRelationship /Alternative', $pdf);
		self::assertStringContainsString('/Type /EmbeddedFile', $pdf);
		// The embedded XML bytes are retrievable verbatim from the PDF stream.
		self::assertStringContainsString($ublXml, $pdf);
		// Neither the Factur-X/ZUGFeRD filename nor a false PDF/A
		// conformance claim is present (REQ-EINV-002 / REQ-EINV-008 —
		// this generator emits no ICC OutputIntent and does not embed its
		// font, so it does not meet any PDF/A conformance level).
		self::assertStringNotContainsString('factur-x.xml', $pdf);
		self::assertStringNotContainsString('pdfaid:part', $pdf);
		self::assertStringNotContainsString('pdfaid:conformance', $pdf);

	}//end testHybridExportEmbedsXmlAsAlternativeAssociatedFile()

	/**
	 * The written PDF structure is byte-accurate: the xref table's object
	 * offsets each point at a real "N 0 obj" marker (regression guard against
	 * off-by-one errors in the byte-writer).
	 *
	 * @return void
	 */
	public function testXrefOffsetsPointAtRealObjects(): void {
		$generator = new InvoicePdfGenerator();
		$result = $generator->generateHybridPdf(
			invoice: ['invoiceNumber' => '2026-0042', 'grossAmount' => 1210.0, 'currency' => 'EUR'],
			lines: [],
			ublXml: '<Invoice/>'
		);
		$pdf = $result['pdf'];

		$xrefPos = strpos($pdf, "\nxref\n");
		self::assertNotFalse($xrefPos);
		$tableStart = ($xrefPos + strlen("\nxref\n"));
		$lines = explode("\n", substr($pdf, $tableStart));
		// First line is "0 N" (subsection header); skip the free-object line.
		array_shift($lines);
		array_shift($lines);

		for ($i = 1; $i <= 8; $i++) {
			$entry = $lines[($i - 1)];
			self::assertMatchesRegularExpression('/^\d{10} \d{5} n $/', $entry);
			$offset = (int)substr($entry, 0, 10);
			self::assertSame(
				$i . ' 0 obj',
				substr($pdf, $offset, strlen($i . ' 0 obj')),
				"object $i xref offset does not point at its \"N 0 obj\" marker"
			);
		}

	}//end testXrefOffsetsPointAtRealObjects()

	/**
	 * The hybrid e-invoice PDF prints the ARInvoice's own lines on its page.
	 * EInvoiceService hands the generator `invoiceLines`; until now the page
	 * carried one summary line and the lines were never printed (REQ-EINV-009).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/arinvoice-lines-and-portal-amounts/specs/bookkeeping-einvoicing-ubl-peppol/spec.md#requirement-req-einv-009-the-hybrid-pdf-shall-print-the-arinvoices-own-lines
	 */
	public function testTheHybridPdfPrintsTheArInvoiceLines(): void {
		$result = (new InvoicePdfGenerator())->generateHybridPdf(
			invoice: ['invoiceNumber' => '2026-0042', 'grossAmount' => 242.0, 'currency' => 'EUR'],
			lines: [
				['lineId' => '1', 'itemName' => 'Consulting (senior)', 'quantity' => 2, 'netPrice' => 100.0, 'netAmount' => 200.0, 'vatRate' => 21],
				['lineId' => '2', 'itemName' => 'Travel', 'quantity' => 1, 'netPrice' => 42.5, 'netAmount' => 42.5, 'vatRate' => 0],
			],
			ublXml: '<Invoice/>'
		);

		self::assertStringContainsString('(1  Consulting \\(senior\\)  2 x 100,00 = 200,00 EUR  btw 21%)', $result['pdf']);
		self::assertStringContainsString('(2  Travel  1 x 42,50 = 42,50 EUR  btw 0%)', $result['pdf']);
		self::assertStringContainsString('Factuur 2026-0042 - EUR 242,00', $result['pdf']);
	}//end testTheHybridPdfPrintsTheArInvoiceLines()

	/**
	 * The HTML row reads an `invoiceLines` entry as well as a
	 * BillableInvoiceLine, and the BillableInvoiceLine row is unchanged
	 * (REQ-EINV-009).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/arinvoice-lines-and-portal-amounts/specs/bookkeeping-einvoicing-ubl-peppol/spec.md#requirement-req-einv-009-the-hybrid-pdf-shall-print-the-arinvoices-own-lines
	 */
	public function testTheHtmlRowReadsEitherLineShape(): void {
		$html = (new InvoicePdfGenerator())->generateHtml(
			invoice: ['invoiceNumber' => '2026-0042'],
			lines: [
				['lineId' => '1', 'itemName' => 'Consulting', 'quantity' => 2, 'netPrice' => 100.0, 'netAmount' => 200.0, 'vatRate' => 21],
				['lineNumber' => 3, 'description' => 'Advies', 'billableUnits' => 1.5, 'rateApplied' => ['rateCents' => 12000], 'costAmount' => 180.0, 'vatRate' => 9],
			]
		)['html'];

		self::assertStringContainsString(
			'<tr><td>1</td><td>Consulting</td><td class="num">2</td><td class="num">€ 100,00</td><td class="num">€ 200,00</td><td class="num">21%</td></tr>',
			$html
		);
		self::assertStringContainsString(
			'<tr><td>3</td><td>Advies</td><td class="num">1,5</td><td class="num">€ 120,00</td><td class="num">€ 180,00</td><td class="num">9%</td></tr>',
			$html
		);
	}//end testTheHtmlRowReadsEitherLineShape()

	/**
	 * Each VAT group of the summary breakdown prints one row with its rate,
	 * net, VAT and gross in Dutch number formatting.
	 *
	 * @return void
	 */
	public function testTheHtmlPrintsOneRowPerVatBreakdownGroup(): void {
		$html = (new InvoicePdfGenerator())->generateHtml(
			invoice: [
				'invoiceNumber' => '2026-0043',
				'summary' => [
					'breakdown' => [
						['rate' => 21, 'net' => 1000, 'vat' => 210, 'gross' => 1210],
						['rate' => 9, 'net' => 2500.5, 'vat' => 225.05, 'gross' => 2725.55],
					],
				],
			],
			lines: []
		)['html'];

		self::assertStringContainsString(
			'<tr><td>BTW 21%</td><td class="num">€ 1.000,00</td><td class="num">€ 210,00</td><td class="num">€ 1.210,00</td></tr>',
			$html
		);
		self::assertStringContainsString(
			'<tr><td>BTW 9%</td><td class="num">€ 2.500,50</td><td class="num">€ 225,05</td><td class="num">€ 2.725,55</td></tr>',
			$html
		);

	}//end testTheHtmlPrintsOneRowPerVatBreakdownGroup()
}//end class
