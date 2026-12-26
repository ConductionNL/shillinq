<?php

/**
 * Shillinq invoice upload text
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Reads an uploaded bill before it becomes a SupplierInvoice: which format
 * the file is (UBL, CSV or PDF), the rows of the documented CSV, and an
 * amount in euro cents.
 *
 * @category Support
 * @package  OCA\Shillinq\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/shillinq-bill-import-modal/spec.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\Support;

use OCA\Shillinq\Service\Extraction\ExtractionPrefillService;

/**
 * Format detection, CSV rows and cents for the "Import bill" upload.
 *
 * @spec openspec/specs/shillinq-bill-import-modal/spec.md
 */
final class InvoiceUploadText {
	/**
	 * The extraction status of an import that still awaits review.
	 */
	public const PENDING_REVIEW = ExtractionPrefillService::STATUS_PENDING_REVIEW;

	/**
	 * Infer the import format from a file name extension, falling back to a
	 * content sniff (a leading `<` implies XML/UBL).
	 *
	 * @param string $fileName File name (may be empty).
	 * @param string $contents Raw contents (for the sniff fallback).
	 *
	 * @return string One of ubl|csv|pdf|'' (unknown).
	 *
	 * @spec openspec/specs/shillinq-bill-import-modal/spec.md
	 */
	public static function format(string $fileName, string $contents): string {
		$byExtension = match (strtolower((string)pathinfo($fileName, PATHINFO_EXTENSION))) {
			'xml', 'ubl' => 'ubl',
			'csv' => 'csv',
			'pdf' => 'pdf',
			default => '',
		};
		if ($byExtension !== '') {
			return $byExtension;
		}

		return self::sniff(contents: $contents);
	}//end format()

	/**
	 * The format a file's contents suggest: `%PDF` → pdf, a leading `<` → ubl, a comma → csv.
	 *
	 * @param string $contents Raw contents.
	 *
	 * @return string One of ubl|csv|pdf|'' (unknown).
	 */
	private static function sniff(string $contents): string {
		$trimmed = ltrim($contents);
		if (str_starts_with($trimmed, '%PDF') === true) {
			return 'pdf';
		}

		if (str_starts_with($trimmed, '<') === true) {
			return 'ubl';
		}

		if ($trimmed !== '' && str_contains($trimmed, ',') === true) {
			return 'csv';
		}

		return '';
	}//end sniff()

	/**
	 * Parse the documented CSV (header
	 * supplier,invoiceNumber,invoiceDate,amount,vatAmount) into a list of
	 * associative rows keyed by header column.
	 *
	 * @param string $csv Raw CSV text.
	 *
	 * @return array<int,array<string,string>>
	 *
	 * @spec openspec/specs/shillinq-bill-import-modal/spec.md
	 */
	public static function csvRows(string $csv): array {
		$lines = preg_split('/\r\n|\r|\n/', trim($csv));
		if (is_array($lines) === false || count($lines) < 2) {
			return [];
		}

		$header = array_map(static fn ($h): string => trim((string)$h), str_getcsv((string)array_shift($lines), escape: '\\'));
		$rows = [];
		foreach ($lines as $line) {
			if (trim((string)$line) !== '') {
				$rows[] = self::csvRow(header: $header, line: (string)$line);
			}
		}

		return $rows;
	}//end csvRows()

	/**
	 * One data line keyed by the header; blank header columns are dropped, missing cells are ''.
	 *
	 * @param array<int,string> $header The trimmed header columns.
	 * @param string            $line   The data line.
	 *
	 * @return array<string,string>
	 */
	private static function csvRow(array $header, string $line): array {
		$cells = str_getcsv($line, escape: '\\');
		$row = [];
		foreach ($header as $index => $key) {
			if ($key !== '') {
				$row[$key] = trim((string)($cells[$index] ?? ''));
			}
		}

		return $row;
	}//end csvRow()

	/**
	 * Convert a decimal amount string to integer euro cents (half-up).
	 *
	 * @param mixed $value Raw amount (string/number/null).
	 *
	 * @return int|null Cents, or null when no usable value.
	 *
	 * @spec openspec/specs/shillinq-bill-import-modal/spec.md
	 */
	public static function cents(mixed $value): ?int {
		if ($value === null || $value === '') {
			return null;
		}

		$normalised = str_replace(',', '.', (string)$value);
		if (is_numeric($normalised) === false) {
			return null;
		}

		return Cents::fromEuros(amount: (float)$normalised);
	}//end cents()
}//end class
