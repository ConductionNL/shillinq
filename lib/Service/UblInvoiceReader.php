<?php

/**
 * UBL Invoice Reader.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Reads a UBL 2.1 (Peppol BIS) Invoice document into the header, the
 * monetary totals in integer cents and the lines that supplier invoice
 * intake needs.
 *
 * @category Service
 * @package  OCA\Shillinq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-09-29-purchasing-supplier-invoice-intake/tasks.md#task-1.1
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service;

use OCA\Shillinq\Support\Cents;
use RuntimeException;
use SimpleXMLElement;

/**
 * Parses a UBL invoice document.
 *
 * @spec openspec/changes/archive/2026-09-29-purchasing-supplier-invoice-intake/tasks.md#task-1.1
 */
class UblInvoiceReader {
	/**
	 * The UBL namespaces XPath lookups use, by prefix.
	 *
	 * @var array<string,string>
	 */
	private const UBL_NAMESPACES = [
		'inv' => 'urn:oasis:names:specification:ubl:schema:xsd:Invoice-2',
		'cbc' => 'urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2',
		'cac' => 'urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2',
	];

	/**
	 * Parse a UBL Invoice XML document into the structured field shape used
	 * by both ingestion paths.
	 *
	 * The parser is deliberately minimal — Peppol BIS Invoice / UBL 2.1 is
	 * a large standard but our matching engine only needs the header
	 * identifiers, dates, monetary totals and the line items. Anything
	 * else (extensions, allowances, delivery party detail) is ignored at
	 * this slice; later slices may project additional fields into
	 * dedicated registers.
	 *
	 * Monetary fields in UBL are decimal amounts in the invoice currency;
	 * we convert each via {@see toCents()} (half-up rounding) so the
	 * SupplierInvoice schema's integer-cent invariant holds.
	 *
	 * @param string $ublXml UBL Invoice XML document.
	 *
	 * @return array<string,mixed> Parsed header + lines.
	 *
	 * @throws \RuntimeException When the document is not valid XML or the
	 *                           mandatory InvoiceNumber field is absent.
	 *
	 * @spec openspec/changes/archive/2026-09-29-purchasing-supplier-invoice-intake/tasks.md#task-1.1
	 */
	public function parse(string $ublXml): array {
		$xml = $this->loadUblXml(ublXml: $ublXml);
		$invoiceNumber = $this->requireUblInvoiceNumber(xml: $xml);

		return [
			'invoiceNumber' => $invoiceNumber,
			'supplierId' => $this->ublSupplierId(xml: $xml),
			'invoiceDate' => trim($this->xpathFirst(xml: $xml, paths: ['//cbc:IssueDate'])),
			'dueDate' => trim($this->xpathFirst(xml: $xml, paths: ['//cbc:DueDate'])),
			'currency' => $this->ublCurrency(xml: $xml),
		] + $this->ublTotals(xml: $xml)
			+ $this->ublPayment(xml: $xml)
			+ $this->ublSupplierRegistration(xml: $xml)
			+ ['lines' => $this->ublLines(xml: $xml)];

	}//end parse()

	/**
	 * Parse a UBL document and register the UBL Invoice, CBC and CAC namespaces.
	 *
	 * Libxml ≥ 2.9 disables external-entity loading by default (PHP 8);
	 * simplexml_load_string is XXE-safe in our supported runtime
	 * ([[nc-security-defaults]]).
	 *
	 * @param string $ublXml UBL Invoice XML document.
	 *
	 * @return SimpleXMLElement
	 *
	 * @throws \RuntimeException When the document is empty or not valid XML.
	 */
	private function loadUblXml(string $ublXml): SimpleXMLElement {
		if (trim($ublXml) === '') {
			throw new RuntimeException('UBL Invoice XML is empty');
		}

		$xml = simplexml_load_string($ublXml);
		if ($xml === false) {
			throw new RuntimeException('UBL Invoice XML is malformed');
		}

		$this->registerUblNamespaces(element: $xml, prefixes: ['inv', 'cbc', 'cac']);
		return $xml;

	}//end loadUblXml()

	/**
	 * Register the canonical UBL namespaces the element's document declares, so
	 * XPath lookups work regardless of the source document's prefix conventions.
	 *
	 * @param SimpleXMLElement  $element  The element to search from.
	 * @param array<int,string> $prefixes The prefixes to register, from UBL_NAMESPACES.
	 *
	 * @return void
	 */
	private function registerUblNamespaces(SimpleXMLElement $element, array $prefixes): void {
		$namespaces = $element->getNamespaces(true);
		foreach ($prefixes as $prefix) {
			$uri = self::UBL_NAMESPACES[$prefix];
			if (in_array($uri, $namespaces, true) === true) {
				$element->registerXPathNamespace($prefix, $uri);
			}
		}

	}//end registerUblNamespaces()

	/**
	 * The invoice number (cbc:ID), which a UBL bill must carry.
	 *
	 * @param SimpleXMLElement $xml The UBL document.
	 *
	 * @return string
	 *
	 * @throws \RuntimeException When the invoice number is absent.
	 */
	private function requireUblInvoiceNumber(SimpleXMLElement $xml): string {
		$invoiceNumber = trim($this->xpathFirst(xml: $xml, paths: ['//cbc:ID', '/inv:Invoice/cbc:ID']));
		if ($invoiceNumber === '') {
			throw new RuntimeException('UBL Invoice is missing InvoiceNumber (cbc:ID)');
		}

		return $invoiceNumber;

	}//end requireUblInvoiceNumber()

	/**
	 * The supplier's party identification, else its endpoint id.
	 *
	 * @param SimpleXMLElement $xml The UBL document.
	 *
	 * @return string
	 */
	private function ublSupplierId(SimpleXMLElement $xml): string {
		return trim(
			$this->xpathFirst(
				xml: $xml,
				paths: [
					'//cac:AccountingSupplierParty/cac:Party/cac:PartyIdentification/cbc:ID',
					'//cac:AccountingSupplierParty/cac:Party/cbc:EndpointID',
				]
			)
		);

	}//end ublSupplierId()

	/**
	 * The document currency, EUR when absent.
	 *
	 * @param SimpleXMLElement $xml The UBL document.
	 *
	 * @return string
	 */
	private function ublCurrency(SimpleXMLElement $xml): string {
		$currency = trim($this->xpathFirst(xml: $xml, paths: ['//cbc:DocumentCurrencyCode']));
		if ($currency === '') {
			return 'EUR';
		}

		return $currency;

	}//end ublCurrency()

	/**
	 * The document totals in cents: excluding VAT, VAT, and payable.
	 *
	 * @param SimpleXMLElement $xml The UBL document.
	 *
	 * @return array{totalExclVat:int,totalVat:int,totalInclVat:int}
	 */
	private function ublTotals(SimpleXMLElement $xml): array {
		$totalExclVat = $this->xpathFirstFloat(xml: $xml, paths: ['//cac:LegalMonetaryTotal/cbc:LineExtensionAmount']);
		$totalInclVat = $this->xpathFirstFloat(xml: $xml, paths: ['//cac:LegalMonetaryTotal/cbc:PayableAmount']);
		$totalVat = $this->xpathFirstFloat(xml: $xml, paths: ['//cac:TaxTotal/cbc:TaxAmount']);

		return [
			'totalExclVat' => Cents::fromEuros(amount: $totalExclVat),
			'totalVat' => Cents::fromEuros(amount: $totalVat),
			'totalInclVat' => Cents::fromEuros(amount: $totalInclVat),
		];

	}//end ublTotals()

	/**
	 * The payment reference and the payee IBAN (spaces removed, upper-cased).
	 *
	 * @param SimpleXMLElement $xml The UBL document.
	 *
	 * @return array{paymentReference:string,payeeIban:string}
	 */
	private function ublPayment(SimpleXMLElement $xml): array {
		$iban = $this->xpathFirst(xml: $xml, paths: ['//cac:PaymentMeans/cac:PayeeFinancialAccount/cbc:ID']);

		return [
			'paymentReference' => trim($this->xpathFirst(xml: $xml, paths: ['//cac:PaymentMeans/cbc:PaymentID'])),
			'payeeIban' => strtoupper((string)preg_replace('/\s+/', '', $iban)),
		];

	}//end ublPayment()

	/**
	 * The supplier's KvK number and VAT number.
	 *
	 * @param SimpleXMLElement $xml The UBL document.
	 *
	 * @return array{supplierKvk:string,supplierVatNumber:string}
	 */
	private function ublSupplierRegistration(SimpleXMLElement $xml): array {
		$kvkPaths = [
			'//cac:AccountingSupplierParty/cac:Party/cac:PartyLegalEntity/cbc:CompanyID',
			'//cac:AccountingSupplierParty/cac:Party/cbc:EndpointID[@schemeID="0106"]',
			'//cac:AccountingSupplierParty/cac:Party/cac:PartyIdentification/cbc:ID[@schemeID="0106"]',
		];

		return [
			'supplierKvk' => trim($this->xpathFirst(xml: $xml, paths: $kvkPaths)),
			'supplierVatNumber' => trim(
				$this->xpathFirst(xml: $xml, paths: ['//cac:AccountingSupplierParty/cac:Party/cac:PartyTaxScheme/cbc:CompanyID'])
			),
		];

	}//end ublSupplierRegistration()

	/**
	 * The parsed cac:InvoiceLine elements, numbered from 1.
	 *
	 * @param SimpleXMLElement $xml The UBL document.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function ublLines(SimpleXMLElement $xml): array {
		$lines = [];
		$nodes = $xml->xpath('//cac:InvoiceLine');
		if (is_array($nodes) === true) {
			$lineNumber = 0;
			foreach ($nodes as $node) {
				$lineNumber++;
				$lines[] = $this->parseUblInvoiceLine(node: $node, lineNumber: $lineNumber);
			}
		}

		return $lines;

	}//end ublLines()

	/**
	 * Parse a single cac:InvoiceLine element into the embedded line shape.
	 *
	 * @param SimpleXMLElement $node The InvoiceLine node.
	 * @param int $lineNumber Position in the document (1-based).
	 *
	 * @return array<string,mixed>
	 */
	private function parseUblInvoiceLine(SimpleXMLElement $node, int $lineNumber): array {
		// Re-register namespaces on the line node so XPath works against the
		// element scope (some SimpleXML implementations require this).
		$this->registerUblNamespaces(element: $node, prefixes: ['cbc', 'cac']);

		$description = $this->xpathFirst(xml: $node, paths: ['cac:Item/cbc:Description', 'cac:Item/cbc:Name']);
		$productCode = $this->xpathFirst(xml: $node, paths: ['cac:Item/cac:SellersItemIdentification/cbc:ID']);
		$unitPrice = $this->xpathFirstFloat(xml: $node, paths: ['cac:Price/cbc:PriceAmount']);
		$lineExtension = $this->xpathFirstFloat(xml: $node, paths: ['cbc:LineExtensionAmount']);

		return [
			'lineNumber' => $this->ublLineNumber(node: $node, position: $lineNumber),
			'productCode' => trim($productCode),
			'description' => trim($description),
			'quantity' => $this->xpathFirstFloat(xml: $node, paths: ['cbc:InvoicedQuantity']),
			'unitPrice' => Cents::fromEuros(amount: $unitPrice),
			'lineExtension' => Cents::fromEuros(amount: $lineExtension),
			'vatRate' => $this->ublLineVatRate(node: $node),
		];

	}//end parseUblInvoiceLine()

	/**
	 * The line's own numeric cbc:ID, else its position in the document.
	 *
	 * @param SimpleXMLElement $node     The InvoiceLine node.
	 * @param int              $position Position in the document (1-based).
	 *
	 * @return int
	 */
	private function ublLineNumber(SimpleXMLElement $node, int $position): int {
		$idNode = $node->xpath('cbc:ID');
		$rawLineId = '';
		if (is_array($idNode) === true && isset($idNode[0]) === true) {
			$rawLineId = trim((string)$idNode[0]);
		}

		if ($rawLineId !== '' && ctype_digit($rawLineId) === true) {
			return (int)$rawLineId;
		}

		return $position;

	}//end ublLineNumber()

	/**
	 * The line's VAT rate as a fraction (0.21): UBL Percent is expressed in
	 * whole percent (21.0), the rest of the app uses the fraction.
	 *
	 * @param SimpleXMLElement $node The InvoiceLine node.
	 *
	 * @return float
	 */
	private function ublLineVatRate(SimpleXMLElement $node): float {
		$vatRate = $this->xpathFirstFloat(
			xml: $node,
			paths: ['cac:Item/cac:ClassifiedTaxCategory/cbc:Percent', 'cac:TaxTotal/cac:TaxSubtotal/cac:TaxCategory/cbc:Percent']
		);
		if ($vatRate > 0.0) {
			return ($vatRate / 100.0);
		}

		return 0.0;

	}//end ublLineVatRate()

	/**
	 * Run a sequence of xpath candidates and return the first non-empty
	 * string match (or '' when nothing matches).
	 *
	 * @param SimpleXMLElement $xml Root element to search.
	 * @param array<int,string> $paths Candidate xpath expressions, in priority.
	 *
	 * @return string
	 */
	private function xpathFirst(SimpleXMLElement $xml, array $paths): string {
		foreach ($paths as $path) {
			$nodes = $xml->xpath($path);
			if (is_array($nodes) === true && isset($nodes[0]) === true) {
				$value = trim((string)$nodes[0]);
				if ($value !== '') {
					return $value;
				}
			}
		}

		return '';
	}//end xpathFirst()

	/**
	 * Convenience wrapper around xpathFirst() that converts the matched
	 * text to a float (or 0.0 when no match).
	 *
	 * @param SimpleXMLElement $xml Root element.
	 * @param array<int,string> $paths Candidate xpath expressions.
	 *
	 * @return float
	 */
	private function xpathFirstFloat(SimpleXMLElement $xml, array $paths): float {
		$value = $this->xpathFirst(xml: $xml, paths: $paths);
		if ($value === '') {
			return 0.0;
		}

		return (float)$value;
	}//end xpathFirstFloat()
}//end class
