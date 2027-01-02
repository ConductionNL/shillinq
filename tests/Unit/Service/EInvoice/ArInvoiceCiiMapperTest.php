<?php

/**
 * Unit tests for ArInvoiceCiiMapper (REQ-EINV-008).
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service\EInvoice
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/facturx-cii-invoice-output/specs/bookkeeping-einvoicing-ubl-peppol/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service\EInvoice;

use OCA\Shillinq\Service\EInvoice\ArInvoiceCiiMapper;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use SimpleXMLElement;

/**
 * The CII mapper writes the invoice fields into Factur-X EN 16931 CII, and its
 * output is byte for byte the fixtures the conformance job validates.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
final class ArInvoiceCiiMapperTest extends TestCase {
	private const RAM = 'urn:un:unece:uncefact:data:standard:ReusableAggregateBusinessInformationEntity:100';

	/**
	 * An invoice from the unit fixtures directory.
	 *
	 * @param string $name File name without extension.
	 *
	 * @return array<string,mixed>
	 */
	private function invoice(string $name): array {
		$json = file_get_contents(__DIR__ . '/fixtures/' . $name . '.json');
		self::assertIsString($json);
		$invoice = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
		self::assertIsArray($invoice);

		return $invoice;
	}//end invoice()

	/**
	 * Parse the mapper's output with the CII namespaces registered.
	 *
	 * @param string $xml The document.
	 *
	 * @return SimpleXMLElement
	 */
	private function parse(string $xml): SimpleXMLElement {
		$doc = new SimpleXMLElement($xml);
		$doc->registerXPathNamespace('rsm', 'urn:un:unece:uncefact:data:standard:CrossIndustryInvoice:100');
		$doc->registerXPathNamespace('ram', self::RAM);
		$doc->registerXPathNamespace('udt', 'urn:un:unece:uncefact:data:standard:UnqualifiedDataType:100');
		$doc->registerXPathNamespace('qdt', 'urn:un:unece:uncefact:data:standard:QualifiedDataType:100');

		return $doc;
	}//end parse()

	/**
	 * The text of the single node an XPath finds.
	 *
	 * @param SimpleXMLElement $doc   The document.
	 * @param string           $xpath The path.
	 *
	 * @return string
	 */
	private function text(SimpleXMLElement $doc, string $xpath): string {
		$nodes = $doc->xpath($xpath);
		self::assertIsArray($nodes);
		self::assertCount(1, $nodes, 'expected one node at ' . $xpath);

		return (string) $nodes[0];
	}//end text()

	/**
	 * The mapper's output equals the fixtures the E-invoicing conformance job
	 * checks against EN 16931, so that job validates what shillinq produces.
	 * The files end in a newline, as the editor config asks; the output does not.
	 *
	 * @return void
	 */
	public function testTheOutputIsTheConformanceFixture(): void {
		$mapper   = new ArInvoiceCiiMapper();
		$fixtures = __DIR__ . '/../../../fixtures/einvoice/cii/';

		self::assertSame(
			rtrim((string) file_get_contents($fixtures . 'valid-shillinq-domestic.xml'), "\n"),
			$mapper->toFacturXXml(arInvoice: $this->invoice(name: 'cii-domestic-invoice'))
		);
		self::assertSame(
			rtrim((string) file_get_contents($fixtures . 'valid-shillinq-intra-community.xml'), "\n"),
			$mapper->toFacturXXml(arInvoice: $this->invoice(name: 'cii-intra-community-invoice'))
		);
	}//end testTheOutputIsTheConformanceFixture()

	/**
	 * The header, parties and totals land on their CII elements.
	 *
	 * @return void
	 */
	public function testTheInvoiceFieldsMapToCii(): void {
		$doc = $this->parse(xml: (new ArInvoiceCiiMapper())->toFacturXXml(arInvoice: $this->invoice(name: 'cii-domestic-invoice')));

		$guideline = '//rsm:ExchangedDocumentContext/ram:GuidelineSpecifiedDocumentContextParameter/ram:ID';
		self::assertSame('urn:cen.eu:en16931:2017', $this->text(doc: $doc, xpath: $guideline));
		self::assertSame('2026-0042', $this->text(doc: $doc, xpath: '//rsm:ExchangedDocument/ram:ID'));
		self::assertSame('380', $this->text(doc: $doc, xpath: '//rsm:ExchangedDocument/ram:TypeCode'));
		self::assertSame('20260610', $this->text(doc: $doc, xpath: '//ram:IssueDateTime/udt:DateTimeString'));
		self::assertSame('PO-7781', $this->text(doc: $doc, xpath: '//ram:ApplicableHeaderTradeAgreement/ram:BuyerReference'));

		self::assertSame('Shillinq Consultancy B.V.', $this->text(doc: $doc, xpath: '//ram:SellerTradeParty/ram:Name'));
		self::assertSame('NL809876543B01', $this->text(doc: $doc, xpath: '//ram:SellerTradeParty/ram:SpecifiedTaxRegistration/ram:ID[@schemeID="VA"]'));
		self::assertSame('12340099', $this->text(doc: $doc, xpath: '//ram:SellerTradeParty/ram:SpecifiedLegalOrganization/ram:ID'));
		self::assertSame('NL', $this->text(doc: $doc, xpath: '//ram:SellerTradeParty/ram:PostalTradeAddress/ram:CountryID'));

		self::assertSame('Stadtwerke Köln GmbH', $this->text(doc: $doc, xpath: '//ram:BuyerTradeParty/ram:Name'));
		self::assertSame('DE', $this->text(doc: $doc, xpath: '//ram:BuyerTradeParty/ram:PostalTradeAddress/ram:CountryID'));
		self::assertSame('DE123456789', $this->text(doc: $doc, xpath: '//ram:BuyerTradeParty/ram:URIUniversalCommunication/ram:URIID[@schemeID="9930"]'));

		self::assertSame('EUR', $this->text(doc: $doc, xpath: '//ram:InvoiceCurrencyCode'));
		self::assertSame('210.00', $this->text(doc: $doc, xpath: '//ram:ApplicableHeaderTradeSettlement/ram:ApplicableTradeTax/ram:CalculatedAmount'));
		self::assertSame('1000.00', $this->text(doc: $doc, xpath: '//ram:ApplicableHeaderTradeSettlement/ram:ApplicableTradeTax/ram:BasisAmount'));
		self::assertSame('21', $this->text(doc: $doc, xpath: '//ram:ApplicableHeaderTradeSettlement/ram:ApplicableTradeTax/ram:RateApplicablePercent'));
		self::assertSame('net 30', $this->text(doc: $doc, xpath: '//ram:SpecifiedTradePaymentTerms/ram:Description'));
		self::assertSame('20260710', $this->text(doc: $doc, xpath: '//ram:SpecifiedTradePaymentTerms/ram:DueDateDateTime/udt:DateTimeString'));
		self::assertSame('1000.00', $this->text(doc: $doc, xpath: '//ram:SpecifiedTradeSettlementHeaderMonetarySummation/ram:TaxBasisTotalAmount'));
		$totals = '//ram:SpecifiedTradeSettlementHeaderMonetarySummation/';
		self::assertSame('210.00', $this->text(doc: $doc, xpath: $totals . 'ram:TaxTotalAmount[@currencyID="EUR"]'));
		self::assertSame('1210.00', $this->text(doc: $doc, xpath: '//ram:SpecifiedTradeSettlementHeaderMonetarySummation/ram:DuePayableAmount'));
	}//end testTheInvoiceFieldsMapToCii()

	/**
	 * Each invoice line becomes a trade line item; its VAT fraction becomes a percentage.
	 *
	 * @return void
	 */
	public function testTheLinesMapToTradeLineItems(): void {
		$doc   = $this->parse(xml: (new ArInvoiceCiiMapper())->toFacturXXml(arInvoice: $this->invoice(name: 'cii-domestic-invoice')));
		$items = $doc->xpath('//ram:IncludedSupplyChainTradeLineItem');
		self::assertIsArray($items);
		self::assertCount(2, $items);

		$first = '//ram:IncludedSupplyChainTradeLineItem[1]';
		self::assertSame('1', $this->text(doc: $doc, xpath: $first . '/ram:AssociatedDocumentLineDocument/ram:LineID'));
		self::assertSame('CONS-H', $this->text(doc: $doc, xpath: $first . '/ram:SpecifiedTradeProduct/ram:SellerAssignedID'));
		self::assertSame('Consultancy hours', $this->text(doc: $doc, xpath: $first . '/ram:SpecifiedTradeProduct/ram:Name'));
		self::assertSame('300.00', $this->text(doc: $doc, xpath: $first . '//ram:NetPriceProductTradePrice/ram:ChargeAmount'));
		self::assertSame('2', $this->text(doc: $doc, xpath: $first . '//ram:BilledQuantity[@unitCode="HUR"]'));
		self::assertSame('S', $this->text(doc: $doc, xpath: $first . '//ram:ApplicableTradeTax/ram:CategoryCode'));
		self::assertSame('21', $this->text(doc: $doc, xpath: $first . '//ram:ApplicableTradeTax/ram:RateApplicablePercent'));
		self::assertSame('600.00', $this->text(doc: $doc, xpath: $first . '//ram:LineTotalAmount'));

		// A line without an item code writes no SellerAssignedID.
		self::assertSame([], $doc->xpath('//ram:IncludedSupplyChainTradeLineItem[2]/ram:SpecifiedTradeProduct/ram:SellerAssignedID'));
	}//end testTheLinesMapToTradeLineItems()

	/**
	 * An intra-community supply carries its exemption, delivery, payment means,
	 * invoicing period, reverse-charge note and preceding invoice.
	 *
	 * @return void
	 */
	public function testAnIntraCommunitySupplyCarriesWhatEn16931Asks(): void {
		$doc = $this->parse(xml: (new ArInvoiceCiiMapper())->toFacturXXml(arInvoice: $this->invoice(name: 'cii-intra-community-invoice')));

		self::assertSame('Btw verlegd', $this->text(doc: $doc, xpath: '//rsm:ExchangedDocument/ram:IncludedNote/ram:Content'));
		self::assertSame('K', $this->text(doc: $doc, xpath: '//ram:ApplicableHeaderTradeSettlement/ram:ApplicableTradeTax/ram:CategoryCode'));
		$tax = '//ram:ApplicableHeaderTradeSettlement/ram:ApplicableTradeTax/';
		self::assertSame('VATEX-EU-IC', $this->text(doc: $doc, xpath: $tax . 'ram:ExemptionReasonCode'));
		self::assertSame('Intra-Community supply', $this->text(doc: $doc, xpath: $tax . 'ram:ExemptionReason'));
		self::assertSame('DE', $this->text(doc: $doc, xpath: '//ram:ShipToTradeParty/ram:PostalTradeAddress/ram:CountryID'));
		self::assertSame('20260605', $this->text(doc: $doc, xpath: '//ram:ActualDeliverySupplyChainEvent/ram:OccurrenceDateTime/udt:DateTimeString'));
		self::assertSame('58', $this->text(doc: $doc, xpath: '//ram:SpecifiedTradeSettlementPaymentMeans/ram:TypeCode'));
		self::assertSame('NL91ABNA0417164300', $this->text(doc: $doc, xpath: '//ram:PayeePartyCreditorFinancialAccount/ram:IBANID'));
		self::assertSame('20260501', $this->text(doc: $doc, xpath: '//ram:BillingSpecifiedPeriod/ram:StartDateTime/udt:DateTimeString'));
		self::assertSame('20260531', $this->text(doc: $doc, xpath: '//ram:BillingSpecifiedPeriod/ram:EndDateTime/udt:DateTimeString'));
		$sellerUri = '//ram:SellerTradeParty/ram:URIUniversalCommunication/ram:URIID[@schemeID="9944"]';
		self::assertSame('NL809876543B01', $this->text(doc: $doc, xpath: $sellerUri));
		self::assertSame('2026-0030', $this->text(doc: $doc, xpath: '//ram:InvoiceReferencedDocument/ram:IssuerAssignedID'));
		self::assertSame('20260501', $this->text(doc: $doc, xpath: '//ram:InvoiceReferencedDocument/ram:FormattedIssueDateTime/qdt:DateTimeString'));
	}//end testAnIntraCommunitySupplyCarriesWhatEn16931Asks()

	/**
	 * Without a buyer name, country, delivery or payment details the mapper
	 * falls back: the customer id names the buyer, the seller's country is the
	 * buyer's, and the mandatory delivery element is written empty.
	 *
	 * @return void
	 */
	public function testAMinimalInvoiceFallsBack(): void {
		$invoice = [
			'invoiceNumber' => 'M-1',
			'customerId' => 'DEB-9',
			'lifecycleState' => 'issued',
			'sellerCountryCode' => 'BE',
			'invoiceLines' => ['not a line', ['itemName' => 'Thing', 'quantity' => 1, 'netPrice' => 5, 'netAmount' => 5]],
		];
		$xml = (new ArInvoiceCiiMapper())->toFacturXXml(arInvoice: $invoice);
		$doc = $this->parse(xml: $xml);

		self::assertSame('DEB-9', $this->text(doc: $doc, xpath: '//ram:BuyerTradeParty/ram:Name'));
		self::assertSame('BE', $this->text(doc: $doc, xpath: '//ram:BuyerTradeParty/ram:PostalTradeAddress/ram:CountryID'));
		self::assertSame('1', $this->text(doc: $doc, xpath: '//ram:AssociatedDocumentLineDocument/ram:LineID'));
		self::assertStringContainsString('<ram:ApplicableHeaderTradeDelivery/>', $xml);
		self::assertSame([], $doc->xpath('//ram:SpecifiedTradePaymentTerms'));
		self::assertSame([], $doc->xpath('//ram:SpecifiedTradeSettlementPaymentMeans'));
		self::assertSame([], $doc->xpath('//ram:URIUniversalCommunication'));
		self::assertSame([], $doc->xpath('//ram:BuyerReference'));
	}//end testAMinimalInvoiceFallsBack()

	/**
	 * A buyer without a country code gets the prefix of its VAT id.
	 *
	 * @return void
	 */
	public function testTheBuyerCountryComesFromItsVatId(): void {
		$invoice = ['lifecycleState' => 'issued', 'sellerCountryCode' => 'NL', 'buyerVatId' => 'fr12345678901'];
		$doc     = $this->parse(xml: (new ArInvoiceCiiMapper())->toFacturXXml(arInvoice: $invoice));

		self::assertSame('FR', $this->text(doc: $doc, xpath: '//ram:BuyerTradeParty/ram:PostalTradeAddress/ram:CountryID'));
	}//end testTheBuyerCountryComesFromItsVatId()

	/**
	 * Markup in a field is escaped, so the document stays well-formed.
	 *
	 * @return void
	 */
	public function testSpecialCharactersAreEscaped(): void {
		$invoice = ['lifecycleState' => 'issued', 'sellerName' => 'Smith & Sons <B.V.>'];
		$xml     = (new ArInvoiceCiiMapper())->toFacturXXml(arInvoice: $invoice);

		self::assertStringContainsString('<ram:Name>Smith &amp; Sons &lt;B.V.&gt;</ram:Name>', $xml);
		self::assertSame('Smith & Sons <B.V.>', $this->text(doc: $this->parse(xml: $xml), xpath: '//ram:SellerTradeParty/ram:Name'));
	}//end testSpecialCharactersAreEscaped()

	/**
	 * A draft invoice produces no document.
	 *
	 * @return void
	 */
	public function testADraftInvoiceRefusesToRender(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('lifecycleState "issued"');

		(new ArInvoiceCiiMapper())->toFacturXXml(arInvoice: ['lifecycleState' => 'draft']);
	}//end testADraftInvoiceRefusesToRender()
}//end class
