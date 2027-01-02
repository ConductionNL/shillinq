<?php

/**
 * Unit tests for the PDF/A-3 Factur-X invoice PDF of the CII profile
 * (facturx-pdfa3-invoice, REQ-EINV-011).
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use DateTimeImmutable;
use DateTimeZone;
use OCA\Shillinq\Service\EInvoice\PdfA3Writer;
use OCA\Shillinq\Service\InvoicePdfGenerator;
use OCA\Shillinq\Service\Payment\PayLinkService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The Factur-X PDF is PDF/A-3b with the CII XML attached as factur-x.xml,
 * and the conformance fixture is this generator's own output.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
#[CoversClass(InvoicePdfGenerator::class)]
#[CoversClass(PdfA3Writer::class)]
final class InvoicePdfFacturXTest extends TestCase {
	/**
	 * The conformance fixture veraPDF checks in the E-invoicing conformance job.
	 *
	 * @var string
	 */
	public const FIXTURE = __DIR__ . '/../../fixtures/einvoice/pdf/valid-shillinq-facturx.pdf';

	/**
	 * The CII document the fixture embeds.
	 *
	 * @var string
	 */
	private const CII = __DIR__ . '/../../fixtures/einvoice/cii/valid-shillinq-domestic.xml';

	/**
	 * The PDF the fixture was written from.
	 *
	 * @param InvoicePdfGenerator|null $generator The generator; a plain one when null.
	 *
	 * @return array{filename:string,pdf:string,mimeType:string,embeddedXmlFilename:string}
	 */
	public static function fixturePdf(?InvoicePdfGenerator $generator = null): array {
		return ($generator ?? new InvoicePdfGenerator())->generateFacturXPdf(
			invoice: ['invoiceNumber' => 'F-2026-0001', 'grossAmount' => 1210.5, 'currency' => 'EUR'],
			lines: [['lineId' => 1, 'itemName' => 'Advies – café Zoë (€)', 'quantity' => 2, 'netPrice' => 500, 'netAmount' => 1000, 'vatRate' => 21]],
			ciiXml: (string)file_get_contents(self::CII),
			now: new DateTimeImmutable('2026-12-31 12:00:00', new DateTimeZone('UTC'))
		);
	}//end fixturePdf()

	/**
	 * The fixture the conformance job passes through veraPDF is byte for byte
	 * what the generator writes, so a green job is evidence about this code.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/facturx-pdfa3-invoice/specs/bookkeeping-einvoicing-ubl-peppol/spec.md#requirement-req-einv-011-the-invoice-pdf-of-the-cii-profile-shall-be-pdfa-3-factur-x
	 */
	public function testTheOutputIsTheConformanceFixture(): void {
		self::assertSame((string)file_get_contents(self::FIXTURE), self::fixturePdf()['pdf']);
	}//end testTheOutputIsTheConformanceFixture()

	/**
	 * The PDF attaches the CII XML as factur-x.xml, declares PDF/A-3b and
	 * Factur-X EN 16931, embeds its font and carries an ICC output intent.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/facturx-pdfa3-invoice/specs/bookkeeping-einvoicing-ubl-peppol/spec.md#requirement-req-einv-011-the-invoice-pdf-of-the-cii-profile-shall-be-pdfa-3-factur-x
	 */
	public function testThePdfIsPdfA3WithTheCiiAttachedAsFacturX(): void {
		$result = self::fixturePdf();
		$pdf = $result['pdf'];
		$cii = (string)file_get_contents(self::CII);

		self::assertSame('invoice-F-2026-0001-factur-x.pdf', $result['filename']);
		self::assertSame('application/pdf', $result['mimeType']);
		self::assertSame('factur-x.xml', $result['embeddedXmlFilename']);
		self::assertStringContainsString('/F (factur-x.xml) /UF (factur-x.xml) /AFRelationship /Alternative', $pdf);
		self::assertStringContainsString('/Subtype /text#2Fxml', $pdf);
		self::assertStringContainsString("stream\n" . $cii . "\nendstream", $pdf);
		self::assertStringContainsString('<pdfaid:part>3</pdfaid:part><pdfaid:conformance>B</pdfaid:conformance>', $pdf);
		self::assertStringContainsString('<fx:ConformanceLevel>EN 16931</fx:ConformanceLevel>', $pdf);
		self::assertStringContainsString('<pdfaSchema:prefix>fx</pdfaSchema:prefix>', $pdf);
		self::assertStringContainsString('/Type /OutputIntent /S /GTS_PDFA1', $pdf);
		self::assertStringContainsString('/FontFile2 6 0 R', $pdf);
		self::assertStringNotContainsString('ubl-invoice.xml', $pdf);
		self::assertStringNotContainsString('/BaseFont /Helvetica', $pdf);
	}//end testThePdfIsPdfA3WithTheCiiAttachedAsFacturX()

	/**
	 * The page text is written in Windows-1252 for the embedded font, so an
	 * accented word and the euro sign print as the glyphs the font carries.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/facturx-pdfa3-invoice/specs/bookkeeping-einvoicing-ubl-peppol/spec.md#requirement-req-einv-011-the-invoice-pdf-of-the-cii-profile-shall-be-pdfa-3-factur-x
	 */
	public function testThePageTextIsWindows1252(): void {
		$pdf = self::fixturePdf()['pdf'];

		self::assertStringContainsString("Advies \x96 caf\xE9 Zo\xEB \\(\x80\\)", $pdf);
		self::assertStringNotContainsString('café', $pdf);
	}//end testThePageTextIsWindows1252()

	/**
	 * An open invoice's pay link is printed and its link annotation carries
	 * the Print flag PDF/A asks of every annotation.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/facturx-pdfa3-invoice/specs/bookkeeping-einvoicing-ubl-peppol/spec.md#requirement-req-einv-011-the-invoice-pdf-of-the-cii-profile-shall-be-pdfa-3-factur-x
	 */
	public function testThePayLinkAnnotationIsPrinted(): void {
		$payLinks = $this->createStub(PayLinkService::class);
		$payLinks->method('forOpenInvoice')->willReturn('https://pay.example/F-2026-0001');

		$pdf = self::fixturePdf(generator: new InvoicePdfGenerator(payLinks: $payLinks))['pdf'];

		self::assertStringContainsString('(https://pay.example/F-2026-0001) Tj', $pdf);
		self::assertMatchesRegularExpression('#/Subtype /Link .*/URI \(https://pay\.example/F-2026-0001\) >> /F 4 >>#', $pdf);
		self::assertStringContainsString('/Annots [13 0 R]', $pdf);
	}//end testThePayLinkAnnotationIsPrinted()

	/**
	 * The UBL hybrid of the default profile still makes no PDF/A claim.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/facturx-pdfa3-invoice/specs/bookkeeping-einvoicing-ubl-peppol/spec.md#requirement-req-einv-011-the-invoice-pdf-of-the-cii-profile-shall-be-pdfa-3-factur-x
	 */
	public function testTheUblHybridMakesNoPdfaClaim(): void {
		$pdf = (new InvoicePdfGenerator())->generateHybridPdf(
			invoice: ['invoiceNumber' => 'F-2026-0001', 'grossAmount' => 1210.5, 'currency' => 'EUR'],
			lines: [],
			ublXml: '<Invoice/>'
		)['pdf'];

		self::assertStringContainsString('ubl-invoice.xml', $pdf);
		self::assertStringNotContainsString('pdfaid', $pdf);
		self::assertStringNotContainsString('factur-x.xml', $pdf);
	}//end testTheUblHybridMakesNoPdfaClaim()
}//end class
