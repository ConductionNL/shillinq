<?php

/**
 * Invoice PDF Generator
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Renders a Dutch-compliant invoice document (Task 20, issue #111). Produces
 * HTML by default; downstream renderers (mPDF / wkhtmltopdf / browser print)
 * convert it to PDF. Keeping the renderer HTML-first avoids a hard mPDF
 * dependency in this build — the controller advertises the document with
 * Content-Type: application/pdf when a PDF binary is requested and the
 * environment provides a converter.
 *
 * REQ-EINV-002 (add-invoice-pdf-export-with-ubl-peppol-support) adds a hybrid
 * path: {@see generateHybridPdf()} embeds a NLCIUS UBL 2.1 XML document (see
 * {@see \OCA\Shillinq\Service\EInvoice\ArInvoiceUblMapper}) into a single,
 * self-contained PDF binary as an `AFRelationship=Alternative` embedded file
 * (ISO 32000-2's Associated-Files mechanism), written with a small
 * dependency-free PDF byte-writer (no new composer dependency — design.md's
 * Trade-offs section rejects a heavy PDF/A-3 toolchain as gold-plating: the
 * XML is the compliance artefact and is transmitted to the Peppol access
 * point independently of the PDF's fidelity). This artefact serves the
 * NL/Peppol UBL send path ONLY — it is explicitly NOT a Factur-X/ZUGFeRD
 * document (those mandate UN/CEFACT CII syntax; the embedded payload here
 * is UBL, see REQ-EINV-008) and it does NOT declare PDF/A-3 conformance in
 * its XMP metadata, because it does not meet PDF/A-3's hard requirements:
 * no ICC `OutputIntent` is emitted and the page's Helvetica font is a
 * standard-14 reference, not embedded (both are independently disqualifying
 * under ISO 19005-3). Asserting `pdfaid:conformance` without meeting them
 * would be a false machine-readable claim (facturx-cii-conformance fixed an
 * earlier version of this file that did exactly that — see git history).
 * sales-invoice-document REQ-SID-002 makes {@see generatePdf()} a docudesk
 * consumer: it returns the PDF docudesk renders from the `sales-invoice`
 * template, or refuses when docudesk is absent. The HTML of
 * {@see renderHtml()} stays for {@see generateHtml()}; the hybrid path keeps
 * its own byte writer (which prints no HTML) until docudesk can embed the XML.
 *
 * @category Service
 * @package  OCA\Shillinq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/invoice-from-time-and-expense/spec.md
 * @spec openspec/specs/bookkeeping-einvoicing-ubl-peppol/spec.md
 * @spec openspec/specs/bookkeeping-einvoicing-ubl-peppol/spec.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service;

use OCA\Shillinq\Kernel\Contracts\InvoicePdfGeneratorInterface;
use OCA\Shillinq\Reporting\DocudeskUnavailableException;
use OCA\Shillinq\Service\EInvoice\PdfA3Writer;
use OCA\Shillinq\Service\Sales\InvoiceDocument\InvoiceDocumentData;
use OCA\Shillinq\Service\Sales\InvoiceDocument\InvoiceDocumentParties;
use OCA\Shillinq\Service\Sales\InvoiceDocument\InvoiceDocumentLanguage;
use OCA\Shillinq\Service\Sales\InvoiceDocument\InvoiceDocumentRenderer;
use OCA\Shillinq\Service\Tax\ReverseChargeNotice;
use OCA\Shillinq\Service\Payment\PayLinkService;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use RuntimeException;

/**
 * Dutch-formatted invoice HTML / PDF builder.
 *
 * @spec openspec/specs/invoice-from-time-and-expense/spec.md
 * @spec openspec/specs/bookkeeping-einvoicing-ubl-peppol/spec.md
 *
 * @SuppressWarnings(PHPMD.ElseExpression) Pre-existing style debt (issue
 *     #506): early-return refactor deferred pending full behavioral
 *     verification of each branch.
 */
class InvoicePdfGenerator implements InvoicePdfGeneratorInterface {
	/**
	 * Embedded-filename for the NLCIUS UBL hybrid attachment. Deliberately
	 * NOT the Factur-X/ZUGFeRD well-known name (`factur-x.xml`) — the
	 * embedded payload is UBL, not UN/CEFACT CII, so naming it as if it
	 * were Factur-X/ZUGFeRD would make DE/FR e-invoicing software
	 * auto-detect and attempt to parse it as the wrong syntax
	 * (facturx-cii-conformance / REQ-EINV-008).
	 *
	 * @var string
	 */
	public const HYBRID_XML_FILENAME = 'ubl-invoice.xml';

	/**
	 * The file name Factur-X and ZUGFeRD readers look for: the CII XML of a
	 * PDF/A-3 invoice of the Factur-X profile.
	 *
	 * @var string
	 */
	public const FACTURX_XML_FILENAME = 'factur-x.xml';

	/**
	 * Page text left as UTF-8 (the hybrid's standard-14 font).
	 *
	 * @var string
	 */
	private const CHARSET_UTF8 = 'UTF-8';

	/**
	 * Page text encoded as Windows-1252 for the PDF/A writer's embedded font.
	 *
	 * @var string
	 */
	private const CHARSET_WINANSI = 'Windows-1252';

	/**
	 * The Factur-X XMP description (fx schema, EN 16931 conformance level)
	 * and the PDF/A extension schema that declares it, as Factur-X 1.0 asks.
	 *
	 * @var string
	 */
	private const FACTURX_XMP = '<rdf:Description rdf:about="" xmlns:fx="urn:factur-x:pdfa:CrossIndustryDocument:invoice:1p0#">'
		. '<fx:DocumentType>INVOICE</fx:DocumentType><fx:DocumentFileName>factur-x.xml</fx:DocumentFileName>'
		. '<fx:Version>1.0</fx:Version><fx:ConformanceLevel>EN 16931</fx:ConformanceLevel></rdf:Description>'
		. '<rdf:Description rdf:about="" xmlns:pdfaExtension="http://www.aiim.org/pdfa/ns/extension/"'
		. ' xmlns:pdfaSchema="http://www.aiim.org/pdfa/ns/schema#" xmlns:pdfaProperty="http://www.aiim.org/pdfa/ns/property#">'
		. '<pdfaExtension:schemas><rdf:Bag><rdf:li rdf:parseType="Resource">'
		. '<pdfaSchema:schema>Factur-X PDFA Extension Schema</pdfaSchema:schema>'
		. '<pdfaSchema:namespaceURI>urn:factur-x:pdfa:CrossIndustryDocument:invoice:1p0#</pdfaSchema:namespaceURI>'
		. '<pdfaSchema:prefix>fx</pdfaSchema:prefix><pdfaSchema:property><rdf:Seq>'
		. '<rdf:li rdf:parseType="Resource"><pdfaProperty:name>DocumentFileName</pdfaProperty:name>'
		. '<pdfaProperty:valueType>Text</pdfaProperty:valueType><pdfaProperty:category>external</pdfaProperty:category>'
		. '<pdfaProperty:description>The name of the embedded XML document</pdfaProperty:description></rdf:li>'
		. '<rdf:li rdf:parseType="Resource"><pdfaProperty:name>DocumentType</pdfaProperty:name>'
		. '<pdfaProperty:valueType>Text</pdfaProperty:valueType><pdfaProperty:category>external</pdfaProperty:category>'
		. '<pdfaProperty:description>The type of the hybrid document in capital letters, e.g. INVOICE or ORDER</pdfaProperty:description></rdf:li>'
		. '<rdf:li rdf:parseType="Resource"><pdfaProperty:name>Version</pdfaProperty:name>'
		. '<pdfaProperty:valueType>Text</pdfaProperty:valueType><pdfaProperty:category>external</pdfaProperty:category>'
		. '<pdfaProperty:description>The actual version of the standard applying to the embedded XML document</pdfaProperty:description></rdf:li>'
		. '<rdf:li rdf:parseType="Resource"><pdfaProperty:name>ConformanceLevel</pdfaProperty:name>'
		. '<pdfaProperty:valueType>Text</pdfaProperty:valueType><pdfaProperty:category>external</pdfaProperty:category>'
		. '<pdfaProperty:description>The conformance level of the embedded XML document</pdfaProperty:description></rdf:li>'
		. '</rdf:Seq></pdfaSchema:property></rdf:li></rdf:Bag></pdfaExtension:schemas></rdf:Description>';

	/**
	 * How many invoice lines fit under the summary on the one hybrid PDF page.
	 *
	 * @var integer
	 */
	private const HYBRID_PAGE_LINES = 45;

	/**
	 * The characters of the pay link printed per text line of the hybrid PDF
	 * page: 10 pt Helvetica fits about this many between the 56 pt margins.
	 *
	 * @var integer
	 */
	private const PAY_LINK_CHARS_PER_LINE = 80;

	/**
	 * Constructor.
	 *
	 * @param PayLinkService|null          $payLinks     Gives the pay link an open invoice prints; without it none is printed.
	 * @param InvoiceDocumentData|null     $documentData The template data of the invoice document.
	 * @param InvoiceDocumentRenderer|null $renderer     The docudesk hand-off; without it no PDF can be produced.
	 * @param InvoiceDocumentParties|null  $parties      Reads the creditor, recipient, layout and language a caller did not pass.
	 * @param PdfA3Writer|null             $pdfA3        Writes the PDF/A-3 Factur-X document; a default writer when absent.
	 */
	public function __construct(
		private readonly ?PayLinkService $payLinks = null,
		private readonly ?InvoiceDocumentData $documentData = null,
		private readonly ?InvoiceDocumentRenderer $renderer = null,
		private readonly ?InvoiceDocumentParties $parties = null,
		private readonly ?PdfA3Writer $pdfA3 = null,
	) {
	}//end __construct()

	/**
	 * Whether an invoice PDF can be rendered: docudesk is installed and resolves.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/archive/2026-11-24-sales-invoice-document/tasks.md#task-2.2
	 */
	public function documentsAvailable(): bool {
		return $this->documentData !== null && $this->renderer !== null && $this->renderer->available() === true;
	}//end documentsAvailable()

	/**
	 * Render the invoice PDF through docudesk (REQ-SID-002).
	 *
	 * The invoice, its lines and its parties are assembled into the
	 * `sales-invoice` template data (labels in the document language, amounts
	 * in the invoice currency, the scan-to-pay payloads) and docudesk renders
	 * the PDF. Without docudesk this refuses instead of serving HTML labelled
	 * as a PDF.
	 *
	 * @param array<string,mixed> $invoice BillableInvoice or ARInvoice record.
	 * @param array<int,array<string,mixed>> $lines Its lines.
	 * @param array<string,mixed> $context `creditor`, `recipient`, `layout` (the InvoiceLayout),
	 *                                     `language` (the administration's default) and `userId`;
	 *                                     the parties a caller leaves out are read for the invoice.
	 *
	 * @return array{filename:string,pdf:string,mimeType:string}
	 *
	 * @throws DocudeskUnavailableException When docudesk is not installed.
	 * @throws RuntimeException             When docudesk renders no PDF.
	 *
	 * @spec openspec/changes/archive/2026-11-24-sales-invoice-document/tasks.md#task-2.2
	 * @spec openspec/changes/archive/2026-11-24-sales-invoice-document/tasks.md#task-4.2
	 */
	public function generatePdf(array $invoice, array $lines, array $context = []): array {
		if ($this->documentData === null || $this->renderer === null) {
			throw new DocudeskUnavailableException(message: self::DOCUDESK_NEEDED);
		}

		$context += ($this->parties?->forInvoice(invoice: $invoice) ?? []);

		$data = $this->documentData->assemble(
			invoice: $invoice,
			lines: $lines,
			parties: [
				'creditor' => (array)($context['creditor'] ?? []),
				'recipient' => (array)($context['recipient'] ?? []),
				'layout' => (array)($context['layout'] ?? []),
			],
			fallback: (string)($context['language'] ?? InvoiceDocumentLanguage::DEFAULT_LANGUAGE)
		);

		return [
			'filename' => sprintf('invoice-%s.pdf', (string)($invoice['invoiceNumber'] ?? 'INVOICE')),
			'pdf' => $this->renderer->render(data: $data, userId: (string)($context['userId'] ?? '')),
			'mimeType' => 'application/pdf',
		];
	}//end generatePdf()

	/**
	 * The invoice as HTML, for a reader that wants the text rather than a
	 * file (the MCP tool) and as the body of the hybrid PDF.
	 *
	 * @param array<string,mixed> $invoice BillableInvoice record.
	 * @param array<int,array<string,mixed>> $lines BillableInvoiceLine records.
	 * @param array<string,mixed> $creditor Creditor (issuing party) details.
	 * @param array<string,mixed> $recipient Recipient details.
	 *
	 * @return array{filename:string,html:string,mimeType:string}
	 *
	 * @spec openspec/changes/archive/2026-11-24-sales-invoice-document/tasks.md#task-2.2
	 */
	public function generateHtml(
		array $invoice,
		array $lines,
		array $creditor = [],
		array $recipient = [],
	): array {
		$invoiceNumber = (string)($invoice['invoiceNumber'] ?? 'INVOICE');

		return [
			'filename' => sprintf('invoice-%s.html', $invoiceNumber),
			'html' => $this->renderHtml(invoice: $invoice, parts: ['lines' => $lines, 'creditor' => $creditor, 'recipient' => $recipient]),
			'mimeType' => 'text/html',
		];
	}//end generateHtml()

	/**
	 * Generate the hybrid PDF export: the same human-readable HTML/summary
	 * as {@see generateHtml()}, materialised as a real PDF binary with the
	 * NLCIUS UBL XML embedded as an `AFRelationship=Alternative` associated
	 * file (REQ-EINV-002). This is the NL/Peppol UBL artefact — it is
	 * explicitly NOT Factur-X/ZUGFeRD (CII) and does NOT declare PDF/A-3
	 * conformance (REQ-EINV-008; see the class docblock for why).
	 *
	 * @param array<string,mixed> $invoice ARInvoice record (or any invoice-shaped
	 *                                     array carrying invoiceNumber/grossAmount/
	 *                                     currency).
	 * @param array<int,array<string,mixed>> $lines Invoice lines, printed one per text line on
	 *                                              the PDF page under the summary (REQ-EINV-009).
	 *                                              The XML itself is supplied pre-rendered by
	 *                                              the caller.
	 * @param string $ublXml The NLCIUS UBL 2.1 XML document to embed
	 *                       (see {@see \OCA\Shillinq\Service\EInvoice\ArInvoiceUblMapper::toNlciusXml()}).
	 *
	 * @return array{filename:string,pdf:string,mimeType:string,embeddedXmlFilename:string}
	 *                                                                                      The `pdf` key carries the raw PDF binary (not base64).
	 *
	 * @spec openspec/specs/bookkeeping-einvoicing-ubl-peppol/spec.md
	 * @spec openspec/specs/bookkeeping-einvoicing-ubl-peppol/spec.md#requirement-req-einv-009-the-hybrid-pdf-shall-print-the-arinvoices-own-lines
	 */
	public function generateHybridPdf(
		array $invoice,
		array $lines,
		string $ublXml,
	): array {
		$invoiceNumber = (string)($invoice['invoiceNumber'] ?? 'INVOICE');
		$pdfBytes = $this->buildHybridPdfBytes(invoice: $invoice, lines: $lines, xmlContent: $ublXml);
		$filename = sprintf('invoice-%s-hybrid.pdf', $invoiceNumber);

		return [
			'filename' => $filename,
			'pdf' => $pdfBytes,
			'mimeType' => 'application/pdf',
			'embeddedXmlFilename' => self::HYBRID_XML_FILENAME,
		];

	}//end generateHybridPdf()

	/**
	 * Generate the invoice PDF of the Factur-X EN 16931 profile: the same page
	 * as {@see generateHybridPdf()}, written as PDF/A-3b with an sRGB output
	 * intent and an embedded font, the CII XML attached as `factur-x.xml`
	 * (`AFRelationship=Alternative`) and the pdfaid and Factur-X XMP blocks.
	 * Only for the CII profile: the UBL hybrid keeps making no PDF/A claim.
	 *
	 * @param array<string,mixed>            $invoice ARInvoice record (invoiceNumber, grossAmount, currency).
	 * @param array<int,array<string,mixed>> $lines   Invoice lines, printed under the summary.
	 * @param string                         $ciiXml  The Factur-X EN 16931 CII document
	 *                                                ({@see \OCA\Shillinq\Service\EInvoice\ArInvoiceCiiMapper::toFacturXXml()}).
	 * @param DateTimeInterface|null         $now     The creation moment; now when null.
	 *
	 * @return array{filename:string,pdf:string,mimeType:string,embeddedXmlFilename:string}
	 *
	 * @spec openspec/changes/facturx-pdfa3-invoice/specs/bookkeeping-einvoicing-ubl-peppol/spec.md#requirement-req-einv-011-the-invoice-pdf-of-the-cii-profile-shall-be-pdfa-3-factur-x
	 */
	public function generateFacturXPdf(array $invoice, array $lines, string $ciiXml, ?DateTimeInterface $now = null): array {
		$invoiceNumber = (string)($invoice['invoiceNumber'] ?? 'INVOICE');
		$currency = (string)($invoice['currency'] ?? 'EUR');
		$summary = sprintf('Factuur %s - %s %s', $invoiceNumber, $currency, number_format((float)($invoice['grossAmount'] ?? 0), 2, ',', '.'));
		$payLink = $this->payLinkPdf(invoice: $invoice, lineCount: count(array_slice($lines, 0, self::HYBRID_PAGE_LINES)), charset: self::CHARSET_WINANSI);
		$annotation = null;
		if ($payLink['annotation'] !== null) {
			// PDF/A: an annotation is printed with the page (flag 4, Print).
			$annotation = rtrim(substr($payLink['annotation'], 0, -2)) . ' /F 4 >>';
		}

		$pdf = $this->pdfA3Writer()->write(
			contentStream: 'BT /F1 14 Tf 56 770 Td (' . $this->pdfEscape(value: $summary, charset: self::CHARSET_WINANSI) . ') Tj ET'
				. $this->lineTextStream(lines: $lines, currency: $currency, charset: self::CHARSET_WINANSI)
				. $payLink['text'],
			annotation: $annotation,
			attachment: [
				'filename' => self::FACTURX_XML_FILENAME,
				'content' => $ciiXml,
				'mimeType' => 'text/xml',
				'description' => 'Factur-X EN 16931 invoice (UN/CEFACT CII)',
				'relationship' => 'Alternative',
			],
			meta: ['title' => $summary, 'xmp' => self::FACTURX_XMP, 'date' => ($now ?? new DateTimeImmutable('now', new DateTimeZone('UTC')))]
		);

		return [
			'filename' => sprintf('invoice-%s-factur-x.pdf', $invoiceNumber),
			'pdf' => $pdf,
			'mimeType' => 'application/pdf',
			'embeddedXmlFilename' => self::FACTURX_XML_FILENAME,
		];
	}//end generateFacturXPdf()

	/**
	 * The PDF/A-3 writer: the injected one, or a default one.
	 *
	 * @return PdfA3Writer
	 */
	private function pdfA3Writer(): PdfA3Writer {
		return $this->pdfA3 ?? new PdfA3Writer();
	}//end pdfA3Writer()

	/**
	 * Build a minimal, self-contained PDF binary with the NLCIUS UBL XML
	 * embedded as an Associated File (`/AFRelationship /Alternative`,
	 * ISO 32000-2 §14.13). Written by hand (no PDF library dependency — see
	 * the class docblock) using a fixed 9-object layout with a correct
	 * cross-reference table so the result is a structurally valid PDF any
	 * standard viewer/extractor can open. Deliberately does NOT assert
	 * `pdfaid:part`/`pdfaid:conformance` XMP metadata — this byte-writer
	 * emits no ICC `OutputIntent` and does not embed the Helvetica font it
	 * references, so it does not meet PDF/A-3 (or any PDF/A level)
	 * conformance; asserting one would be a false claim
	 * (facturx-cii-conformance / REQ-EINV-002).
	 *
	 * @param array<string,mixed> $invoice Invoice record (invoiceNumber / grossAmount / currency).
	 * @param array<int,array<string,mixed>> $lines The invoice lines, printed under the summary.
	 * @param string $xmlContent The UBL XML document to embed.
	 *
	 * @return string Raw PDF bytes.
	 */
	private function buildHybridPdfBytes(array $invoice, array $lines, string $xmlContent): string {
		$invoiceNumber = (string)($invoice['invoiceNumber'] ?? '');
		$currency = (string)($invoice['currency'] ?? 'EUR');
		$gross = (float)($invoice['grossAmount'] ?? 0);
		$summaryLine = sprintf('Factuur %s - %s %s', $invoiceNumber, $currency, number_format($gross, 2, ',', '.'));
		$now = gmdate('YmdHis') . '+00\'00\'';
		$xmlFilename = self::HYBRID_XML_FILENAME;

		$payLink = $this->payLinkPdf(invoice: $invoice, lineCount: count(array_slice($lines, 0, self::HYBRID_PAGE_LINES)));

		$contentStream = 'BT /F1 14 Tf 56 770 Td (' . $this->pdfEscape(value: $summaryLine) . ') Tj ET'
			. $this->lineTextStream(lines: $lines, currency: $currency)
			. $payLink['text'];

		// Only a dc:title entry — no pdfaid:part/pdfaid:conformance
		// assertion (see this method's docblock for why: no ICC
		// OutputIntent, no embedded font, so no PDF/A conformance level is
		// actually met).
		$xmp = '<?xpacket begin="" id="W5M0MpCehiHzreSzNTczkc9d"?>'
			. '<x:xmpmeta xmlns:x="adobe:ns:meta/">'
			. '<rdf:RDF xmlns:rdf="http://www.w3.org/1999/02/22-rdf-syntax-ns#">'
			. '<rdf:Description rdf:about="" xmlns:dc="http://purl.org/dc/elements/1.1/">'
			. '<dc:title><rdf:Alt><rdf:li xml:lang="x-default">' . htmlspecialchars($summaryLine, ENT_QUOTES) . '</rdf:li></rdf:Alt></dc:title>'
			. '</rdf:Description>'
			. '</rdf:RDF></x:xmpmeta><?xpacket end="w"?>';

		// Object numbering: 1 Catalog, 2 Pages, 3 Page, 4 Font, 5 Content
		// stream, 6 EmbeddedFile stream, 7 Filespec, 8 XMP Metadata stream.
		$objects = [];

		$objects[1] = '<< /Type /Catalog /Pages 2 0 R /Metadata 8 0 R'
			. ' /Names << /EmbeddedFiles << /Names [(' . $this->pdfEscape(value: $xmlFilename) . ') 7 0 R] >> >>'
			. ' /AF [7 0 R] >>';

		$objects[2] = '<< /Type /Pages /Kids [3 0 R] /Count 1 >>';

		$annots = '';
		if ($payLink['annotation'] !== null) {
			$annots = ' /Annots [9 0 R]';
		}

		$objects[3] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842]'
			. ' /Resources << /Font << /F1 4 0 R >> >> /Contents 5 0 R /AF [7 0 R]' . $annots . ' >>';

		$objects[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';

		$objects[5] = '<< /Length ' . strlen($contentStream) . " >>\nstream\n" . $contentStream . "\nendstream";

		$objects[6] = '<< /Type /EmbeddedFile /Subtype /application#2Fxml /Length ' . strlen($xmlContent)
			. ' /Params << /ModDate (D:' . $now . ") >> >>\nstream\n" . $xmlContent . "\nendstream";

		$objects[7] = '<< /Type /Filespec /F (' . $this->pdfEscape(value: $xmlFilename) . ')'
			. ' /UF (' . $this->pdfEscape(value: $xmlFilename) . ')'
			. ' /AFRelationship /Alternative'
			. ' /Desc (NLCIUS UBL 2.1 Invoice - urn:cen.eu:en16931:2017#compliant#urn:fdc:nen.nl:nlcius:v1.0)'
			. ' /EF << /F 6 0 R /UF 6 0 R >> >>';

		$objects[8] = '<< /Type /Metadata /Subtype /XML /Length ' . strlen($xmp) . ' >>' . "\nstream\n" . $xmp . "\nendstream";

		if ($payLink['annotation'] !== null) {
			$objects[9] = $payLink['annotation'];
		}

		return $this->assemblePdf(objects: $objects);
	}//end buildHybridPdfBytes()

	/**
	 * Serialise a set of PDF objects (indexed by object number starting at 1)
	 * into a complete PDF document with a correct cross-reference table and
	 * trailer.
	 *
	 * @param array<int,string> $objects Object bodies keyed by object number
	 *                                   (without the `N 0 obj` / `endobj` wrapper).
	 *
	 * @return string
	 */
	private function assemblePdf(array $objects): string {
		ksort($objects);
		$count = count($objects);

		$out = "%PDF-1.7\n%\xE2\xE3\xCF\xD3\n";
		$offsets = [0 => 0];

		foreach ($objects as $number => $body) {
			$offsets[$number] = strlen($out);
			$out .= $number . " 0 obj\n" . $body . "\nendobj\n";
		}

		$xrefOffset = strlen($out);
		$out .= "xref\n0 " . ($count + 1) . "\n";
		$out .= "0000000000 65535 f \n";
		for ($i = 1; $i <= $count; $i++) {
			$out .= sprintf("%010d 00000 n \n", $offsets[$i]);
		}

		$out .= "trailer\n<< /Size " . ($count + 1) . ' /Root 1 0 R /ID [<' . md5((string)$xrefOffset) . '> <' . md5($xrefOffset . '-2') . ">] >>\n";
		$out .= 'startxref' . "\n" . $xrefOffset . "\n%%EOF";

		return $out;
	}//end assemblePdf()

	/**
	 * One text line per invoice line for the hybrid PDF page, under the
	 * summary: number, description, quantity x price = amount, VAT rate.
	 * Amounts carry the currency code, not a symbol: the page font is
	 * WinAnsi-encoded Helvetica.
	 *
	 * @param array<int,array<string,mixed>> $lines The invoice lines.
	 * @param string $currency The invoice currency code.
	 * @param string $charset  CHARSET_WINANSI encodes the text for the embedded WinAnsi font; UTF-8 leaves it.
	 *
	 * @return string The content-stream text block, or '' without lines.
	 *
	 * @spec openspec/specs/bookkeeping-einvoicing-ubl-peppol/spec.md#requirement-req-einv-009-the-hybrid-pdf-shall-print-the-arinvoices-own-lines
	 */
	private function lineTextStream(array $lines, string $currency, string $charset = self::CHARSET_UTF8): string {
		$text = '';
		foreach (array_slice($lines, 0, self::HYBRID_PAGE_LINES) as $line) {
			$row = $this->normaliseLine(line: (array)$line);
			$printed = sprintf(
				'%d  %s  %s x %s = %s %s  btw %s%%',
				$row['number'],
				$row['description'],
				$this->fmt(value: $row['quantity']),
				$this->fmtMoney(value: $row['price']),
				$this->fmtMoney(value: $row['amount']),
				$currency,
				$this->fmt(value: $row['vatRate'])
			);
			$text .= ' T* (' . $this->pdfEscape(value: $printed, charset: $charset) . ') Tj';
		}

		if ($text === '') {
			return '';
		}

		return ' BT /F1 10 Tf 14 TL 56 746 Td' . $text . ' ET';
	}//end lineTextStream()

	/**
	 * The "Betaal online" block of the hybrid PDF page, under the invoice
	 * lines, and the link annotation that makes the URL clickable. Both are
	 * empty when the invoice gets no pay link (receivables-payment-links D4,
	 * D5), so a paid invoice or a dormant adapter prints nothing.
	 *
	 * @param array<string,mixed> $invoice   The invoice.
	 * @param int                 $lineCount The number of invoice lines printed above it.
	 * @param string              $charset   CHARSET_WINANSI encodes the text for the embedded WinAnsi font; UTF-8 leaves it.
	 *
	 * @return array{text: string, annotation: string|null}
	 *
	 * @spec openspec/changes/archive/2026-12-26-receivables-payment-links/tasks.md#task-3.2
	 */
	private function payLinkPdf(array $invoice, int $lineCount, string $charset = self::CHARSET_UTF8): array {
		$url = null;
		if ($this->payLinks !== null) {
			$url = $this->payLinks->forOpenInvoice(invoice: $invoice);
		}

		if ($url === null) {
			return ['text' => '', 'annotation' => null];
		}

		// The summary sits at 770 and the lines start at 746, 14 points apart;
		// the block starts one empty line below the last invoice line.
		$top = 746 - (14 * ($lineCount + 1));
		$text = ' BT /F1 10 Tf 12 TL 56 ' . $top . ' Td (Betaal online:) Tj';
		foreach (str_split($url, self::PAY_LINK_CHARS_PER_LINE) as $chunk) {
			$text .= ' T* (' . $this->pdfEscape(value: $chunk, charset: $charset) . ') Tj';
		}

		$text .= ' ET';

		$chunks = (int)ceil(strlen($url) / self::PAY_LINK_CHARS_PER_LINE);
		$bottom = $top - (12 * $chunks) - 3;
		$annotation = '<< /Type /Annot /Subtype /Link /Rect [56 ' . $bottom . ' 539 ' . ($top - 9) . ']'
			. ' /Border [0 0 0] /A << /S /URI /URI (' . $this->pdfEscape(value: $url) . ') >> >>';

		return ['text' => $text, 'annotation' => $annotation];
	}//end payLinkPdf()

	/**
	 * Read a line in either shape it arrives in: a BillableInvoiceLine
	 * (lineNumber, description, billableUnits, rateApplied.rateCents,
	 * costAmount) or an ARInvoice `invoiceLines` entry (lineId, itemName,
	 * quantity, netPrice, netAmount). The BillableInvoiceLine keys win, so a
	 * time-and-expense PDF renders exactly as before.
	 *
	 * @param array<string,mixed> $line The line.
	 *
	 * @return array{number:int,description:string,quantity:float,price:float,amount:float,vatRate:float}
	 *
	 * @spec openspec/specs/bookkeeping-einvoicing-ubl-peppol/spec.md#requirement-req-einv-009-the-hybrid-pdf-shall-print-the-arinvoices-own-lines
	 */
	private function normaliseLine(array $line): array {
		$price = (float)($line['netPrice'] ?? 0);
		if (isset($line['rateApplied']['rateCents']) === true) {
			$price = ((int)$line['rateApplied']['rateCents']) / 100;
		}

		return [
			'number' => (int)($line['lineNumber'] ?? ($line['lineId'] ?? 0)),
			'description' => (string)($line['description'] ?? ($line['itemName'] ?? '')),
			'quantity' => (float)($line['billableUnits'] ?? ($line['quantity'] ?? 0)),
			'price' => $price,
			'amount' => (float)($line['costAmount'] ?? ($line['netAmount'] ?? 0)),
			'vatRate' => (float)($line['vatRate'] ?? 21),
		];
	}//end normaliseLine()

	/**
	 * Escape a value for a PDF literal string `(...)` token (backslash,
	 * parentheses, and control characters).
	 *
	 * @param string $value   Raw value.
	 * @param string $charset CHARSET_WINANSI encodes the UTF-8 value for the embedded WinAnsi font first.
	 *
	 * @return string
	 */
	private function pdfEscape(string $value, string $charset = self::CHARSET_UTF8): string {
		if ($charset === self::CHARSET_WINANSI) {
			$value = $this->pdfA3Writer()->encodeText(text: $value);
		}

		$escaped = str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $value);

		return (string)preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $escaped);
	}//end pdfEscape()

	/**
	 * The invoice HTML document; placeholders are filled by renderHtml().
	 */
	private const HTML_TEMPLATE = '<!doctype html><html lang="nl"><head><meta charset="utf-8">'
		. '<title>Factuur %s</title>'
		. '<style>body{font-family:Helvetica,Arial,sans-serif;color:#222;font-size:11pt;margin:24px;}'
		. 'h1{font-size:20pt;margin:0 0 12px;}'
		. 'table{border-collapse:collapse;width:100%%;margin:12px 0;}'
		. 'th,td{padding:6px 8px;border-bottom:1px solid #ddd;text-align:left;vertical-align:top;}'
		. 'th{background:#f4f4f4;}'
		. '.num{text-align:right;}'
		. '.totals{margin-top:24px;}'
		. '.party{display:inline-block;width:48%%;vertical-align:top;}'
		. '.footer{margin-top:32px;color:#666;font-size:9pt;}'
		. '</style></head><body>'
		. '<h1>Factuur %s</h1>'
		. '<div class="party"><strong>%s</strong><br>%s<br>BTW: %s<br>IBAN: %s</div>'
		. '<div class="party"><strong>Klant:</strong> %s<br>BTW: %s</div>'
		. '<p>Factuurdatum: %s &nbsp; Vervaldatum: %s</p>'
		. '<table><thead><tr><th>#</th><th>Omschrijving</th><th class="num">Aantal</th>'
		. '<th class="num">Tarief</th><th class="num">Bedrag</th><th class="num">BTW</th></tr></thead>'
		. '<tbody>%s</tbody></table>'
		. '<table class="totals"><thead><tr><th>BTW-tarief</th><th class="num">Netto</th>'
		. '<th class="num">BTW</th><th class="num">Bruto</th></tr></thead><tbody>%s</tbody></table>'
		. '<p><strong>Totaal netto:</strong> € %s &nbsp; '
		. '<strong>BTW:</strong> € %s &nbsp; '
		. '<strong>Te betalen:</strong> € %s</p>'
		. '<p>Betalingscondities: %s</p>'
		. '%s'
		. '<p>%s</p>'
		. '%s'
		. '<div class="footer">Gegenereerd op %s — Shillinq invoice-from-time-and-expense</div>'
		. '</body></html>';

	/**
	 * Build the HTML document with header, line table, totals, payment terms, footer.
	 *
	 * @param array<string,mixed> $invoice Invoice.
	 * @param array{lines:array,creditor:array,recipient:array} $parts The lines, creditor and recipient.
	 *
	 * @return string
	 */
	private function renderHtml(array $invoice, array $parts): string {
		$lines = $parts['lines'];
		$creditor = $parts['creditor'];
		$recipient = $parts['recipient'];
		$rows = $this->lineRowsHtml(lines: $lines);
		$breakdown = $this->breakdownRowsHtml(summary: ($invoice['summary'] ?? []));

		return sprintf(
			self::HTML_TEMPLATE,
			htmlspecialchars((string)($invoice['invoiceNumber'] ?? ''), ENT_QUOTES),
			htmlspecialchars((string)($invoice['invoiceNumber'] ?? ''), ENT_QUOTES),
			htmlspecialchars((string)($creditor['legalName'] ?? 'Shillinq Operator'), ENT_QUOTES),
			htmlspecialchars((string)($creditor['address'] ?? ''), ENT_QUOTES),
			htmlspecialchars((string)($creditor['vatID'] ?? ''), ENT_QUOTES),
			htmlspecialchars((string)($creditor['iban'] ?? ''), ENT_QUOTES),
			htmlspecialchars((string)($recipient['legalName'] ?? ($invoice['customerId'] ?? '')), ENT_QUOTES),
			htmlspecialchars((string)($recipient['vatId'] ?? ($recipient['vatID'] ?? '')), ENT_QUOTES),
			htmlspecialchars((string)($invoice['invoiceDate'] ?? ''), ENT_QUOTES),
			htmlspecialchars((string)($invoice['dueDate'] ?? ''), ENT_QUOTES),
			$rows,
			$breakdown,
			$this->fmtMoney(value: (float)($invoice['netAmount'] ?? 0)),
			$this->fmtMoney(value: (float)($invoice['vatAmount'] ?? 0)),
			$this->fmtMoney(value: (float)($invoice['grossAmount'] ?? 0)),
			htmlspecialchars((string)($invoice['paymentTerms'] ?? 'net 30'), ENT_QUOTES),
			$this->payLinkHtml(invoice: $invoice),
			htmlspecialchars((string)($invoice['notes'] ?? ''), ENT_QUOTES),
			$this->reverseChargeHtml(invoice: $invoice, recipient: $recipient),
			date('Y-m-d H:i')
		);

	}//end renderHtml()

	/**
	 * The invoice line table rows.
	 *
	 * @param array<int,mixed> $lines Raw invoice lines.
	 *
	 * @return string The `<tr>` rows.
	 */
	private function lineRowsHtml(array $lines): string {
		$rows = '';
		foreach ($lines as $line) {
			$row = $this->normaliseLine(line: $line);
			$rows .= sprintf(
				'<tr><td>%d</td><td>%s</td><td class="num">%s</td><td class="num">€ %s</td><td class="num">€ %s</td><td class="num">%s%%</td></tr>',
				$row['number'],
				htmlspecialchars($row['description'], ENT_QUOTES),
				$this->fmt(value: $row['quantity']),
				$this->fmtMoney(value: $row['price']),
				$this->fmtMoney(value: $row['amount']),
				$this->fmt(value: $row['vatRate'])
			);
		}

		return $rows;

	}//end lineRowsHtml()

	/**
	 * The VAT breakdown table rows.
	 *
	 * @param array<string,mixed> $summary Invoice summary.
	 *
	 * @return string The `<tr>` rows.
	 */
	private function breakdownRowsHtml(array $summary): string {
		$breakdown = '';
		foreach (($summary['breakdown'] ?? []) as $group) {
			$breakdown .= sprintf(
				'<tr><td>BTW %s%%</td><td class="num">€ %s</td><td class="num">€ %s</td><td class="num">€ %s</td></tr>',
				$this->fmt(value: (float)$group['rate']),
				$this->fmtMoney(value: (float)$group['net']),
				$this->fmtMoney(value: (float)$group['vat']),
				$this->fmtMoney(value: (float)$group['gross'])
			);
		}

		return $breakdown;

	}//end breakdownRowsHtml()

	/**
	 * The reverse-charge notice with the buyer's VAT number, or '' when no
	 * line is reverse-charged (tax-icp-and-reverse-charge REQ-ICR-001).
	 *
	 * @param array<string,mixed> $invoice   Invoice.
	 * @param array<string,mixed> $recipient Recipient.
	 *
	 * @return string The paragraph, or ''.
	 *
	 * @spec openspec/changes/archive/2026-11-24-tax-icp-and-reverse-charge/tasks.md#1-reverse-charge-on-the-invoice
	 */
	private function reverseChargeHtml(array $invoice, array $recipient): string {
		$notice = (new ReverseChargeNotice())->forInvoice(invoice: $invoice, customer: $recipient);
		if ($notice === null) {
			return '';
		}

		return sprintf(
			'<p class="reverse-charge"><strong>%s</strong> &nbsp; BTW-nummer afnemer: %s</p>',
			htmlspecialchars($notice['noticeNl'], ENT_QUOTES),
			htmlspecialchars($notice['buyerVatNumber'], ENT_QUOTES)
		);

	}//end reverseChargeHtml()

	/**
	 * The "Betaal online" paragraph under the totals, or '' when the invoice
	 * gets no pay link (receivables-payment-links D4, D5).
	 *
	 * @param array<string,mixed> $invoice Invoice.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/archive/2026-12-26-receivables-payment-links/tasks.md#task-3.2
	 */
	private function payLinkHtml(array $invoice): string {
		$url = null;
		if ($this->payLinks !== null) {
			$url = $this->payLinks->forOpenInvoice(invoice: $invoice);
		}

		if ($url === null) {
			return '';
		}

		$escaped = htmlspecialchars($url, ENT_QUOTES);
		return '<p class="pay-link"><strong>Betaal online:</strong> <a href="' . $escaped . '">' . $escaped . '</a></p>';
	}//end payLinkHtml()

	/**
	 * Format a 2-decimal float with Dutch locale.
	 *
	 * @param float $value Value.
	 *
	 * @return string
	 */
	private function fmtMoney(float $value): string {
		return number_format($value, 2, ',', '.');
	}//end fmtMoney()

	/**
	 * Format a number with up to 2 decimals.
	 *
	 * @param float $value Value.
	 *
	 * @return string
	 */
	private function fmt(float $value): string {
		$s = number_format($value, 2, ',', '');
		return rtrim(rtrim($s, '0'), ',');
	}//end fmt()
}//end class
