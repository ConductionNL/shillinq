<?php

/**
 * UblInvoiceReaderTest — parsing a UBL invoice document.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\Shillinq\Service\UblInvoiceReader;
use OCA\Shillinq\Support\Cents;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Covers OCA\Shillinq\Service\UblInvoiceReader.
 */
#[CoversClass(UblInvoiceReader::class)]
#[UsesClass(Cents::class)]
final class UblInvoiceReaderTest extends TestCase {

	/**
	 * A full document is parsed into header, cent totals, payment, registration and lines.
	 *
	 * @return void
	 */
	public function testParsesHeaderTotalsPaymentAndLines(): void {
		$xml = <<<'XML'
		<?xml version="1.0" encoding="UTF-8"?>
		<Invoice xmlns="urn:oasis:names:specification:ubl:schema:xsd:Invoice-2"
		xmlns:cbc="urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2"
		xmlns:cac="urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2">
		<cbc:ID> INV-42 </cbc:ID>
		<cbc:IssueDate>2026-03-01</cbc:IssueDate>
		<cbc:DueDate>2026-03-31</cbc:DueDate>
		<cbc:DocumentCurrencyCode>USD</cbc:DocumentCurrencyCode>
		<cac:AccountingSupplierParty><cac:Party>
		<cbc:EndpointID schemeID="0106">12345678</cbc:EndpointID>
		<cac:PartyIdentification><cbc:ID>SUP-1</cbc:ID></cac:PartyIdentification>
		<cac:PartyTaxScheme><cbc:CompanyID>NL001B01</cbc:CompanyID></cac:PartyTaxScheme>
		</cac:Party></cac:AccountingSupplierParty>
		<cac:PaymentMeans><cbc:PaymentID>REF-9</cbc:PaymentID>
		<cac:PayeeFinancialAccount><cbc:ID>nl91 abna 0417 1643 00</cbc:ID></cac:PayeeFinancialAccount></cac:PaymentMeans>
		<cac:TaxTotal><cbc:TaxAmount currencyID="USD">21.00</cbc:TaxAmount></cac:TaxTotal>
		<cac:LegalMonetaryTotal><cbc:LineExtensionAmount currencyID="USD">100.005</cbc:LineExtensionAmount>
		<cbc:PayableAmount currencyID="USD">121.00</cbc:PayableAmount></cac:LegalMonetaryTotal>
		<cac:InvoiceLine><cbc:ID>7</cbc:ID><cbc:InvoicedQuantity>2</cbc:InvoicedQuantity><cbc:LineExtensionAmount>100.00</cbc:LineExtensionAmount>
		<cac:Item><cbc:Description> Widget </cbc:Description><cbc:Name>W</cbc:Name>
		<cac:SellersItemIdentification><cbc:ID>P-1</cbc:ID></cac:SellersItemIdentification>
		<cac:ClassifiedTaxCategory><cbc:Percent>21</cbc:Percent></cac:ClassifiedTaxCategory></cac:Item>
		<cac:Price><cbc:PriceAmount>50.00</cbc:PriceAmount></cac:Price></cac:InvoiceLine>
		<cac:InvoiceLine><cbc:ID>A</cbc:ID><cac:Item><cbc:Name>Service</cbc:Name></cac:Item></cac:InvoiceLine>
		</Invoice>
		XML;

		$parsed = (new UblInvoiceReader())->parse(ublXml: $xml);

		self::assertSame(expected: 'INV-42', actual: $parsed['invoiceNumber']);
		self::assertSame(expected: 'SUP-1', actual: $parsed['supplierId']);
		self::assertSame(expected: '2026-03-01', actual: $parsed['invoiceDate']);
		self::assertSame(expected: '2026-03-31', actual: $parsed['dueDate']);
		self::assertSame(expected: 'USD', actual: $parsed['currency']);
		self::assertSame(expected: 10001, actual: $parsed['totalExclVat']);
		self::assertSame(expected: 2100, actual: $parsed['totalVat']);
		self::assertSame(expected: 12100, actual: $parsed['totalInclVat']);
		self::assertSame(expected: 'REF-9', actual: $parsed['paymentReference']);
		self::assertSame(expected: 'NL91ABNA0417164300', actual: $parsed['payeeIban']);
		self::assertSame(expected: '12345678', actual: $parsed['supplierKvk']);
		self::assertSame(expected: 'NL001B01', actual: $parsed['supplierVatNumber']);
		self::assertCount(expectedCount: 2, haystack: $parsed['lines']);
		self::assertSame(
			expected: [
				'lineNumber' => 7, 'productCode' => 'P-1', 'description' => 'Widget', 'quantity' => 2.0,
				'unitPrice' => 5000, 'lineExtension' => 10000, 'vatRate' => 0.21,
			],
			actual: $parsed['lines'][0]
		);
		self::assertSame(
			expected: [
				'lineNumber' => 2, 'productCode' => '', 'description' => 'Service', 'quantity' => 0.0,
				'unitPrice' => 0, 'lineExtension' => 0, 'vatRate' => 0.0,
			],
			actual: $parsed['lines'][1]
		);
	}//end testParsesHeaderTotalsPaymentAndLines()

	/**
	 * A minimal document falls back to the endpoint id, EUR, zero totals and no lines.
	 *
	 * @return void
	 */
	public function testMinimalDocumentFallsBack(): void {
		$xml = <<<'XML'
		<?xml version="1.0" encoding="UTF-8"?>
		<Invoice xmlns="urn:oasis:names:specification:ubl:schema:xsd:Invoice-2"
		xmlns:cbc="urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2"
		xmlns:cac="urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2">
		<cbc:ID>INV-1</cbc:ID>
		<cac:AccountingSupplierParty><cac:Party><cbc:EndpointID>EP-1</cbc:EndpointID>
		<cac:PartyLegalEntity><cbc:CompanyID>87654321</cbc:CompanyID></cac:PartyLegalEntity></cac:Party></cac:AccountingSupplierParty>
		</Invoice>
		XML;

		$parsed = (new UblInvoiceReader())->parse(ublXml: $xml);

		self::assertSame(expected: 'INV-1', actual: $parsed['invoiceNumber']);
		self::assertSame(expected: 'EP-1', actual: $parsed['supplierId']);
		self::assertSame(expected: '', actual: $parsed['invoiceDate']);
		self::assertSame(expected: 'EUR', actual: $parsed['currency']);
		self::assertSame(expected: 0, actual: $parsed['totalInclVat']);
		self::assertSame(expected: '', actual: $parsed['payeeIban']);
		self::assertSame(expected: '87654321', actual: $parsed['supplierKvk']);
		self::assertSame(expected: '', actual: $parsed['supplierVatNumber']);
		self::assertSame(expected: [], actual: $parsed['lines']);
	}//end testMinimalDocumentFallsBack()

	/**
	 * An empty document throws.
	 *
	 * @return void
	 */
	public function testEmptyDocumentIsRefused(): void {
		$this->expectException(exception: RuntimeException::class);
		$this->expectExceptionMessage(message: 'UBL Invoice XML is empty');

		(new UblInvoiceReader())->parse(ublXml: "  \n");
	}//end testEmptyDocumentIsRefused()

	/**
	 * Malformed XML throws.
	 *
	 * @return void
	 */
	public function testMalformedDocumentIsRefused(): void {
		$this->expectException(exception: RuntimeException::class);
		$this->expectExceptionMessage(message: 'UBL Invoice XML is malformed');

		$previous = libxml_use_internal_errors(true);
		try {
			(new UblInvoiceReader())->parse(ublXml: '<Invoice><unclosed>');
		} finally {
			libxml_clear_errors();
			libxml_use_internal_errors($previous);
		}
	}//end testMalformedDocumentIsRefused()

	/**
	 * A document without cbc:ID throws.
	 *
	 * @return void
	 */
	public function testMissingInvoiceNumberIsRefused(): void {
		$this->expectException(exception: RuntimeException::class);
		$this->expectExceptionMessage(message: 'UBL Invoice is missing InvoiceNumber (cbc:ID)');

		(new UblInvoiceReader())->parse(
			ublXml: '<Invoice xmlns="urn:oasis:names:specification:ubl:schema:xsd:Invoice-2"'
				. ' xmlns:cbc="urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2">'
				. '<cbc:IssueDate>2026-01-01</cbc:IssueDate></Invoice>'
		);
	}//end testMissingInvoiceNumberIsRefused()
}//end class
