<?php

/**
 * Unit tests for InvoiceUploadText: the upload's format, CSV rows and cents.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/shillinq-bill-import-modal/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Support;

use OCA\Shillinq\Support\Cents;
use OCA\Shillinq\Support\InvoiceUploadText;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Pure functions, no collaborators.
 */
#[CoversClass(InvoiceUploadText::class)]
#[UsesClass(Cents::class)]
final class InvoiceUploadTextTest extends TestCase {
	/**
	 * The extension decides; without one the contents do.
	 *
	 * @return void
	 */
	public function testFormatByExtensionThenContents(): void {
		$this->assertSame('ubl', InvoiceUploadText::format(fileName: 'bill.XML', contents: '%PDF-1.7'));
		$this->assertSame('csv', InvoiceUploadText::format(fileName: 'bill.csv', contents: ''));
		$this->assertSame('pdf', InvoiceUploadText::format(fileName: '', contents: "  %PDF-1.7\n"));
		$this->assertSame('ubl', InvoiceUploadText::format(fileName: 'bill', contents: '<Invoice/>'));
		$this->assertSame('csv', InvoiceUploadText::format(fileName: 'bill.txt', contents: 'a,b'));
		$this->assertSame('', InvoiceUploadText::format(fileName: '', contents: 'plain text'));
	}//end testFormatByExtensionThenContents()

	/**
	 * Rows are keyed by the trimmed header; blank lines, blank header columns and missing cells are handled.
	 *
	 * @return void
	 */
	public function testCsvRows(): void {
		$csv = "supplier, invoiceNumber ,,amount\r\nAcme,INV-1,x,12.50\n\nBeta,INV-2\n";

		$this->assertSame(
			[
				['supplier' => 'Acme', 'invoiceNumber' => 'INV-1', 'amount' => '12.50'],
				['supplier' => 'Beta', 'invoiceNumber' => 'INV-2', 'amount' => ''],
			],
			InvoiceUploadText::csvRows(csv: $csv)
		);
		$this->assertSame([], InvoiceUploadText::csvRows(csv: "supplier,amount\n"));
	}//end testCsvRows()

	/**
	 * Amounts become cents; a decimal comma is accepted, junk and blanks are null.
	 *
	 * @return void
	 */
	public function testCents(): void {
		$this->assertSame(1250, InvoiceUploadText::cents(value: '12.50'));
		$this->assertSame(1250, InvoiceUploadText::cents(value: '12,50'));
		$this->assertSame(300, InvoiceUploadText::cents(value: 3));
		$this->assertNull(InvoiceUploadText::cents(value: ''));
		$this->assertNull(InvoiceUploadText::cents(value: null));
		$this->assertNull(InvoiceUploadText::cents(value: 'twelve'));
	}//end testCents()
}//end class
