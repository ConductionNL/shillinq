<?php

/**
 * PDF/A-3b writer for a one-page document with one associated file
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Writes a PDF that meets PDF/A-3b (ISO 19005-3) by hand, without a PDF
 * library: an sRGB ICC output intent, the one font it prints with embedded as
 * a TrueType program, XMP metadata that declares pdfaid part 3 conformance B,
 * a trailer ID, and one embedded file tied to the document as an associated
 * file. The resources come from resources/pdfa/, built by
 * scripts/einvoice/build-pdfa-resources.py. The caller writes the page's
 * content stream with font /F1 and Windows-1252 encoded strings
 * ({@see self::encodeText()}).
 *
 * @category Service
 * @package  OCA\Shillinq\Service\EInvoice
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/facturx-pdfa3-invoice/specs/bookkeeping-einvoicing-ubl-peppol/spec.md#requirement-req-einv-011-the-invoice-pdf-of-the-cii-profile-shall-be-pdfa-3-factur-x
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service\EInvoice;

use RuntimeException;

/**
 * Writes one-page PDF/A-3b documents with an associated file.
 *
 * @spec openspec/changes/facturx-pdfa3-invoice/specs/bookkeeping-einvoicing-ubl-peppol/spec.md#requirement-req-einv-011-the-invoice-pdf-of-the-cii-profile-shall-be-pdfa-3-factur-x
 */
final class PdfA3Writer {
	/**
	 * The file names of the embedded resources, under the resource directory.
	 *
	 * @var array{icc:string,font:string,metrics:string}
	 */
	private const RESOURCES = [
		'icc' => 'sRGB.icc',
		'font' => 'DejaVuSans-WinAnsi.ttf',
		'metrics' => 'DejaVuSans-WinAnsi.json',
	];

	/**
	 * The subset tag in front of the font name (ISO 32000 9.6.4: a subset
	 * font's name starts with six capitals and a plus sign).
	 *
	 * @var string
	 */
	private const SUBSET_TAG = 'SHLNQA+';

	/**
	 * Constructor.
	 *
	 * @param string|null $resourceDir Where the ICC profile and the font live; the app's resources/pdfa by default.
	 */
	public function __construct(
		private readonly ?string $resourceDir = null,
	) {
	}//end __construct()

	/**
	 * Encode UTF-8 text for a string the page prints with /F1: Windows-1252,
	 * with a character that code page lacks written as '?', so every byte
	 * maps to a glyph the embedded font carries.
	 *
	 * @param string $text UTF-8 text.
	 *
	 * @return string Windows-1252 bytes.
	 *
	 * @spec openspec/changes/facturx-pdfa3-invoice/specs/bookkeeping-einvoicing-ubl-peppol/spec.md#requirement-req-einv-011-the-invoice-pdf-of-the-cii-profile-shall-be-pdfa-3-factur-x
	 */
	public function encodeText(string $text): string {
		$encoded = mb_convert_encoding($text, 'Windows-1252', 'UTF-8');

		return str_replace(["\x81", "\x8D", "\x8F", "\x90", "\x9D"], '?', $encoded);
	}//end encodeText()

	/**
	 * Write the document.
	 *
	 * @param string              $contentStream The page's content stream; it prints with font /F1.
	 * @param string|null         $annotation    One annotation dictionary for the page, or null.
	 * @param array{filename:string,content:string,mimeType:string,description:string,relationship:string} $attachment The associated file.
	 * @param array{title:string,xmp:string,date:\DateTimeInterface} $meta The title, extra XMP descriptions and the creation moment.
	 *
	 * @return string The PDF bytes.
	 *
	 * @throws RuntimeException When a resource is missing.
	 *
	 * @spec openspec/changes/facturx-pdfa3-invoice/specs/bookkeeping-einvoicing-ubl-peppol/spec.md#requirement-req-einv-011-the-invoice-pdf-of-the-cii-profile-shall-be-pdfa-3-factur-x
	 */
	public function write(string $contentStream, ?string $annotation, array $attachment, array $meta): string {
		$icc = $this->readResource(name: self::RESOURCES['icc']);
		$font = $this->readResource(name: self::RESOURCES['font']);
		$metrics = json_decode($this->readResource(name: self::RESOURCES['metrics']), true, 8, JSON_THROW_ON_ERROR);
		$pdfDate = 'D:' . $meta['date']->format('YmdHis') . "+00'00'";
		$xmp = $this->xmp(title: $meta['title'], date: $meta['date'], extra: $meta['xmp']);
		$name = $this->pdfName(value: $attachment['filename']);

		// 1 Catalog, 2 Pages, 3 Page, 4 Font, 5 FontDescriptor, 6 FontFile2,
		// 7 Content, 8 ICC profile, 9 OutputIntent, 10 EmbeddedFile,
		// 11 Filespec, 12 Metadata, 13 the annotation when there is one.
		$objects = [];
		$objects[1] = '<< /Type /Catalog /Pages 2 0 R /Metadata 12 0 R /OutputIntents [9 0 R]'
			. ' /Names << /EmbeddedFiles << /Names [' . $name . ' 11 0 R] >> >> /AF [11 0 R] >>';
		$objects[2] = '<< /Type /Pages /Kids [3 0 R] /Count 1 >>';
		$annots = '';
		if ($annotation !== null) {
			$objects[13] = $annotation;
			$annots = ' /Annots [13 0 R]';
		}

		$objects[3] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842]'
			. ' /Resources << /Font << /F1 4 0 R >> >> /Contents 7 0 R' . $annots . ' >>';
		$objects[4] = '<< /Type /Font /Subtype /TrueType /BaseFont /' . self::SUBSET_TAG . $metrics['fontName']
			. ' /FirstChar ' . (int)$metrics['firstChar'] . ' /LastChar ' . (int)$metrics['lastChar']
			. ' /Widths [' . implode(' ', array_map('intval', $metrics['widths'])) . ']'
			. ' /Encoding /WinAnsiEncoding /FontDescriptor 5 0 R >>';
		$objects[5] = '<< /Type /FontDescriptor /FontName /' . self::SUBSET_TAG . $metrics['fontName'] . ' /Flags 32'
			. ' /FontBBox [' . implode(' ', array_map('intval', $metrics['bbox'])) . ']'
			. ' /ItalicAngle ' . (int)$metrics['italicAngle'] . ' /Ascent ' . (int)$metrics['ascent']
			. ' /Descent ' . (int)$metrics['descent'] . ' /CapHeight ' . (int)$metrics['capHeight']
			. ' /StemV ' . (int)$metrics['stemV'] . ' /FontFile2 6 0 R >>';
		$objects[6] = self::stream(dictionary: '/Length1 ' . strlen($font), data: $font);
		$objects[7] = self::stream(dictionary: '', data: $contentStream);
		$objects[8] = self::stream(dictionary: '/N 3', data: $icc);
		$objects[9] = '<< /Type /OutputIntent /S /GTS_PDFA1 /OutputConditionIdentifier (sRGB)'
			. ' /Info (sRGB IEC61966-2.1) /DestOutputProfile 8 0 R >>';
		$objects[10] = self::stream(
			dictionary: '/Type /EmbeddedFile /Subtype /' . str_replace('/', '#2F', $attachment['mimeType'])
				. ' /Params << /ModDate (' . $pdfDate . ') /Size ' . strlen($attachment['content']) . ' >>',
			data: $attachment['content']
		);
		$objects[11] = '<< /Type /Filespec /F ' . $name . ' /UF ' . $name
			. ' /AFRelationship /' . $attachment['relationship']
			. ' /Desc ' . self::pdfString(value: $attachment['description'])
			. ' /EF << /F 10 0 R /UF 10 0 R >> >>';
		$objects[12] = self::stream(dictionary: '/Type /Metadata /Subtype /XML', data: $xmp);

		return $this->assemble(objects: $objects);
	}//end write()

	/**
	 * The XMP packet: title, dates, producer, pdfaid part 3 conformance B,
	 * and the caller's extra rdf:Description elements.
	 *
	 * @param string             $title The document title.
	 * @param \DateTimeInterface $date  The creation moment.
	 * @param string             $extra Extra rdf:Description elements.
	 *
	 * @return string
	 */
	private function xmp(string $title, \DateTimeInterface $date, string $extra): string {
		$iso = $date->format('Y-m-d\TH:i:s') . '+00:00';

		return '<?xpacket begin="' . "\u{FEFF}" . '" id="W5M0MpCehiHzreSzNTczkc9d"?>'
			. '<x:xmpmeta xmlns:x="adobe:ns:meta/"><rdf:RDF xmlns:rdf="http://www.w3.org/1999/02/22-rdf-syntax-ns#">'
			. '<rdf:Description rdf:about="" xmlns:dc="http://purl.org/dc/elements/1.1/">'
			. '<dc:title><rdf:Alt><rdf:li xml:lang="x-default">' . htmlspecialchars($title, ENT_XML1 | ENT_QUOTES) . '</rdf:li></rdf:Alt></dc:title>'
			. '</rdf:Description>'
			. '<rdf:Description rdf:about="" xmlns:xmp="http://ns.adobe.com/xap/1.0/">'
			. '<xmp:CreateDate>' . $iso . '</xmp:CreateDate><xmp:ModifyDate>' . $iso . '</xmp:ModifyDate>'
			. '</rdf:Description>'
			. '<rdf:Description rdf:about="" xmlns:pdf="http://ns.adobe.com/pdf/1.3/"><pdf:Producer>Shillinq</pdf:Producer></rdf:Description>'
			. '<rdf:Description rdf:about="" xmlns:pdfaid="http://www.aiim.org/pdfa/ns/id/">'
			. '<pdfaid:part>3</pdfaid:part><pdfaid:conformance>B</pdfaid:conformance></rdf:Description>'
			. $extra
			. '</rdf:RDF></x:xmpmeta><?xpacket end="w"?>';
	}//end xmp()

	/**
	 * Serialise numbered objects into a PDF with a cross-reference table and
	 * a trailer that carries the ID PDF/A asks for.
	 *
	 * @param array<int,string> $objects Object bodies by object number, 1 upwards.
	 *
	 * @return string
	 */
	private function assemble(array $objects): string {
		ksort($objects);
		$out = "%PDF-1.7\n%\xE2\xE3\xCF\xD3\n";
		$offsets = [];
		foreach ($objects as $number => $body) {
			$offsets[$number] = strlen($out);
			$out .= $number . " 0 obj\n" . $body . "\nendobj\n";
		}

		$size = max(array_keys($objects)) + 1;
		$xref = strlen($out);
		$out .= "xref\n0 " . $size . "\n0000000000 65535 f \n";
		for ($i = 1; $i < $size; $i++) {
			$out .= sprintf("%010d 00000 n \n", ($offsets[$i] ?? 0));
		}

		$id = md5($out);
		$out .= "trailer\n<< /Size " . $size . ' /Root 1 0 R /ID [<' . $id . '> <' . $id . ">] >>\n";

		return $out . "startxref\n" . $xref . "\n%%EOF\n";
	}//end assemble()

	/**
	 * A stream object with its exact length.
	 *
	 * @param string $dictionary Extra dictionary entries.
	 * @param string $data       The stream bytes.
	 *
	 * @return string
	 */
	private static function stream(string $dictionary, string $data): string {
		return '<< ' . ltrim($dictionary . ' /Length ' . strlen($data)) . " >>\nstream\n" . $data . "\nendstream";
	}//end stream()

	/**
	 * A PDF literal string: backslash and parentheses escaped, control characters dropped.
	 *
	 * @param string $value The text, as bytes.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/facturx-pdfa3-invoice/specs/bookkeeping-einvoicing-ubl-peppol/spec.md#requirement-req-einv-011-the-invoice-pdf-of-the-cii-profile-shall-be-pdfa-3-factur-x
	 */
	public static function pdfString(string $value): string {
		$escaped = str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $value);

		return '(' . (string)preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $escaped) . ')';
	}//end pdfString()

	/**
	 * A file name as a PDF string.
	 *
	 * @param string $value The file name.
	 *
	 * @return string
	 */
	private function pdfName(string $value): string {
		return self::pdfString(value: $this->encodeText(text: $value));
	}//end pdfName()

	/**
	 * Read one resource file of the resource directory.
	 *
	 * @param string $name The file name under the resource directory.
	 *
	 * @return string
	 *
	 * @throws RuntimeException When the file is missing.
	 *
	 * @spec openspec/changes/facturx-pdfa3-invoice/specs/bookkeeping-einvoicing-ubl-peppol/spec.md#requirement-req-einv-011-the-invoice-pdf-of-the-cii-profile-shall-be-pdfa-3-factur-x
	 */
	public function readResource(string $name): string {
		$dir = $this->resourceDir ?? dirname(__DIR__, 3) . '/resources/pdfa';
		$path = $dir . '/' . $name;
		$bytes = false;
		if (is_file($path) === true && is_readable($path) === true) {
			$bytes = file_get_contents($path);
		}

		if ($bytes === false) {
			throw new RuntimeException('PDF/A resource missing: ' . $name);
		}

		return $bytes;
	}//end readResource()
}//end class
