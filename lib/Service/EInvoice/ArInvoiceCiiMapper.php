<?php

/**
 * Factur-X EN 16931 UN/CEFACT CII Invoice Mapper
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Pure transformation of a persisted `ARInvoice` into a UN/CEFACT Cross
 * Industry Invoice (CII D16B) restricted to the Factur-X / ZUGFeRD EN 16931
 * profile (REQ-EINV-008). It reads the same record as
 * {@see \OCA\Shillinq\Service\EInvoice\ArInvoiceUblMapper}, so both syntaxes
 * say the same things about one invoice; only the XML vocabulary differs.
 *
 * The mapper is I/O-free: it takes the ARInvoice record (euro-float amounts,
 * as this app persists them) and returns an XML string.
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
 * @spec openspec/changes/facturx-cii-invoice-output/specs/bookkeeping-einvoicing-ubl-peppol/spec.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service\EInvoice;

use OCA\Shillinq\Service\Tax\ReverseChargeNotice;
use RuntimeException;

/**
 * Stateless ARInvoice -> CII / Factur-X EN 16931 document mapper.
 *
 * @spec openspec/changes/facturx-cii-invoice-output/specs/bookkeeping-einvoicing-ubl-peppol/spec.md
 */
final class ArInvoiceCiiMapper {
	/**
	 * Guideline identifier (BT-24) of the Factur-X / ZUGFeRD EN 16931 profile.
	 *
	 * @var string
	 */
	public const GUIDELINE_ID = 'urn:cen.eu:en16931:2017';

	/**
	 * Map a persisted ARInvoice into a Factur-X EN 16931 CII XML string.
	 *
	 * @param array<string,mixed> $arInvoice The persisted ARInvoice record.
	 *
	 * @return string The CII CrossIndustryInvoice document.
	 *
	 * @throws RuntimeException When the invoice is not issued: no XML is produced.
	 *
	 * @spec openspec/changes/facturx-cii-invoice-output/specs/bookkeeping-einvoicing-ubl-peppol/spec.md
	 */
	public function toFacturXXml(array $arInvoice): string {
		$lifecycleState = (string) ($arInvoice['lifecycleState'] ?? '');
		if ($lifecycleState !== ArInvoiceUblMapper::REQUIRED_LIFECYCLE_STATE) {
			throw new RuntimeException(
				'ARInvoice must be in lifecycleState "' . ArInvoiceUblMapper::REQUIRED_LIFECYCLE_STATE
				. '" to render a CII document (got "' . $lifecycleState . '")'
			);
		}

		$currency = (string) ($arInvoice['currency'] ?? 'EUR');

		return $this->documentHead(arInvoice: $arInvoice)
			. '<rsm:SupplyChainTradeTransaction>'
			. $this->lines(arInvoice: $arInvoice)
			. $this->agreement(arInvoice: $arInvoice)
			. $this->delivery(arInvoice: $arInvoice)
			. $this->settlement(arInvoice: $arInvoice, currency: $currency)
			. '</rsm:SupplyChainTradeTransaction>'
			. '</rsm:CrossIndustryInvoice>';
	}//end toFacturXXml()

	/**
	 * The XML declaration, root element, document context and exchanged document.
	 *
	 * @param array<string,mixed> $arInvoice The persisted ARInvoice record.
	 *
	 * @return string
	 */
	private function documentHead(array $arInvoice): string {
		$xml = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n";
		$xml .= '<rsm:CrossIndustryInvoice'
			. ' xmlns:rsm="urn:un:unece:uncefact:data:standard:CrossIndustryInvoice:100"'
			. ' xmlns:qdt="urn:un:unece:uncefact:data:standard:QualifiedDataType:100"'
			. ' xmlns:ram="urn:un:unece:uncefact:data:standard:ReusableAggregateBusinessInformationEntity:100"'
			. ' xmlns:udt="urn:un:unece:uncefact:data:standard:UnqualifiedDataType:100">';

		$xml .= '<rsm:ExchangedDocumentContext><ram:GuidelineSpecifiedDocumentContextParameter>'
			. $this->element(name: 'ram:ID', value: self::GUIDELINE_ID)
			. '</ram:GuidelineSpecifiedDocumentContextParameter></rsm:ExchangedDocumentContext>';

		$xml .= '<rsm:ExchangedDocument>';
		$xml .= $this->element(name: 'ram:ID', value: (string) ($arInvoice['invoiceNumber'] ?? ''));
		$xml .= $this->element(name: 'ram:TypeCode', value: (string) ($arInvoice['invoiceTypeCode'] ?? '380'));
		$xml .= '<ram:IssueDateTime>' . $this->date(prefix: 'udt', value: (string) ($arInvoice['invoiceDate'] ?? '')) . '</ram:IssueDateTime>';

		// BT-22: a reverse-charged invoice says so (tax-icp-and-reverse-charge REQ-ICR-001).
		$reverseCharge = (new ReverseChargeNotice())->forInvoice(invoice: $arInvoice);
		if ($reverseCharge !== null) {
			$xml .= '<ram:IncludedNote>' . $this->element(name: 'ram:Content', value: $reverseCharge['noticeNl']) . '</ram:IncludedNote>';
		}

		$xml .= '</rsm:ExchangedDocument>';

		return $xml;
	}//end documentHead()

	/**
	 * One IncludedSupplyChainTradeLineItem per `invoiceLines[]` entry.
	 *
	 * @param array<string,mixed> $arInvoice The persisted ARInvoice record.
	 *
	 * @return string
	 */
	private function lines(array $arInvoice): string {
		$xml   = '';
		$index = 0;
		foreach ((array) ($arInvoice['invoiceLines'] ?? []) as $line) {
			if (is_array($line) === false) {
				continue;
			}

			$index++;
			$xml .= $this->renderLine(line: $line, fallbackLineNumber: $index);
		}

		return $xml;
	}//end lines()

	/**
	 * Render one trade line item. A line's `vatRate` is a fraction (0.21), as in
	 * the UBL mapper; CII writes it as a percentage.
	 *
	 * @param array<string,mixed> $line               One invoice line.
	 * @param int                 $fallbackLineNumber Position (1-based) used when the line has no lineId.
	 *
	 * @return string
	 */
	private function renderLine(array $line, int $fallbackLineNumber): string {
		$lineId = trim((string) ($line['lineId'] ?? ''));
		if ($lineId === '') {
			$lineId = (string) $fallbackLineNumber;
		}

		$xml  = '<ram:IncludedSupplyChainTradeLineItem>';
		$xml .= '<ram:AssociatedDocumentLineDocument>' . $this->element(name: 'ram:LineID', value: $lineId) . '</ram:AssociatedDocumentLineDocument>';

		$xml .= '<ram:SpecifiedTradeProduct>';
		$itemCode = trim((string) ($line['sellersItemId'] ?? ''));
		if ($itemCode !== '') {
			$xml .= $this->element(name: 'ram:SellerAssignedID', value: $itemCode);
		}

		$xml .= $this->element(name: 'ram:Name', value: (string) ($line['itemName'] ?? ''));
		$xml .= '</ram:SpecifiedTradeProduct>';

		$xml .= '<ram:SpecifiedLineTradeAgreement><ram:NetPriceProductTradePrice>'
			. $this->element(name: 'ram:ChargeAmount', value: $this->money(amount: (float) ($line['netPrice'] ?? 0)))
			. '</ram:NetPriceProductTradePrice></ram:SpecifiedLineTradeAgreement>';

		$xml .= '<ram:SpecifiedLineTradeDelivery><ram:BilledQuantity unitCode="' . $this->attr(value: (string) ($line['unitCode'] ?? 'EA')) . '">'
			. $this->number(value: (float) ($line['quantity'] ?? 0))
			. '</ram:BilledQuantity></ram:SpecifiedLineTradeDelivery>';

		$vatRate = $line['vatRate'] ?? null;
		$xml    .= '<ram:SpecifiedLineTradeSettlement><ram:ApplicableTradeTax>';
		$xml    .= $this->element(name: 'ram:TypeCode', value: 'VAT');
		$xml    .= $this->element(name: 'ram:CategoryCode', value: (string) ($line['vatCategory'] ?? 'S'));
		if ($vatRate !== null) {
			$xml .= $this->element(name: 'ram:RateApplicablePercent', value: $this->number(value: ((float) $vatRate * 100)));
		}

		$xml .= '</ram:ApplicableTradeTax>';
		$xml .= '<ram:SpecifiedTradeSettlementLineMonetarySummation>'
			. $this->element(name: 'ram:LineTotalAmount', value: $this->money(amount: (float) ($line['netAmount'] ?? 0)))
			. '</ram:SpecifiedTradeSettlementLineMonetarySummation>';
		$xml .= '</ram:SpecifiedLineTradeSettlement>';
		$xml .= '</ram:IncludedSupplyChainTradeLineItem>';

		return $xml;
	}//end renderLine()

	/**
	 * The header trade agreement: buyer reference (BT-10), seller and buyer.
	 *
	 * @param array<string,mixed> $arInvoice The persisted ARInvoice record.
	 *
	 * @return string
	 */
	private function agreement(array $arInvoice): string {
		$xml = '<ram:ApplicableHeaderTradeAgreement>';

		$buyerReference = trim((string) ($arInvoice['customerReference'] ?? ''));
		if ($buyerReference !== '') {
			$xml .= $this->element(name: 'ram:BuyerReference', value: $buyerReference);
		}

		$sellerCountry = (string) ($arInvoice['sellerCountryCode'] ?? 'NL');
		$xml          .= $this->party(
			tag: 'ram:SellerTradeParty',
			name: (string) ($arInvoice['sellerName'] ?? ''),
			legalId: (string) ($arInvoice['sellerTaxRegId'] ?? ''),
			address: (string) ($arInvoice['sellerAddress'] ?? ''),
			country: $sellerCountry,
			vatId: (string) ($arInvoice['sellerVatId'] ?? ''),
			endpoint: $this->endpoint(
				address: (string) ($arInvoice['sellerElectronicAddress'] ?? ''),
				scheme: (string) ($arInvoice['sellerElectronicAddressScheme'] ?? '')
			),
		);

		$buyerName = trim((string) ($arInvoice['buyerName'] ?? ''));
		if ($buyerName === '') {
			$buyerName = (string) ($arInvoice['customerId'] ?? '');
		}

		$xml .= $this->party(
			tag: 'ram:BuyerTradeParty',
			name: $buyerName,
			legalId: (string) ($arInvoice['buyerLegalRegId'] ?? ''),
			address: (string) ($arInvoice['buyerAddress'] ?? ''),
			country: $this->buyerCountry(arInvoice: $arInvoice, sellerCountry: $sellerCountry),
			vatId: (string) ($arInvoice['buyerVatId'] ?? ''),
			endpoint: $this->buyerEndpoint(arInvoice: $arInvoice),
		);

		return $xml . '</ram:ApplicableHeaderTradeAgreement>';
	}//end agreement()

	/**
	 * The buyer's country (BT-55): its own code, else the prefix of its VAT id,
	 * else the seller's country.
	 *
	 * @param array<string,mixed> $arInvoice     The persisted ARInvoice record.
	 * @param string              $sellerCountry The seller's country code.
	 *
	 * @return string
	 */
	private function buyerCountry(array $arInvoice, string $sellerCountry): string {
		$code = strtoupper(trim((string) ($arInvoice['buyerCountryCode'] ?? '')));
		if ($code !== '') {
			return $code;
		}

		$prefix = strtoupper(substr(trim((string) ($arInvoice['buyerVatId'] ?? '')), 0, 2));
		if (preg_match('/^[A-Z]{2}$/', $prefix) === 1) {
			return $prefix;
		}

		return $sellerCountry;
	}//end buyerCountry()

	/**
	 * The buyer's electronic address (BT-49) as `<scheme>:<id>`: its own
	 * address and scheme, else its Peppol participant id, which has that shape.
	 *
	 * @param array<string,mixed> $arInvoice The persisted ARInvoice record.
	 *
	 * @return string
	 */
	private function buyerEndpoint(array $arInvoice): string {
		$own = $this->endpoint(
			address: (string) ($arInvoice['buyerElectronicAddress'] ?? ''),
			scheme: (string) ($arInvoice['buyerElectronicAddressScheme'] ?? '')
		);
		if ($own !== '') {
			return $own;
		}

		return trim((string) ($arInvoice['buyerPeppolParticipantId'] ?? ''));
	}//end buyerEndpoint()

	/**
	 * An electronic address as `<scheme>:<id>`, or '' when either part is missing.
	 *
	 * @param string $address The address.
	 * @param string $scheme  The EAS scheme code.
	 *
	 * @return string
	 */
	private function endpoint(string $address, string $scheme): string {
		$address = trim($address);
		$scheme  = trim($scheme);
		if ($address === '' || $scheme === '') {
			return '';
		}

		return $scheme . ':' . $address;
	}//end endpoint()

	/**
	 * The header trade delivery: the deliver-to party (BG-15) and the actual
	 * delivery date (BT-72). An intra-community supply needs both (BR-IC-11,
	 * BR-IC-12). The element itself is mandatory, so it may be empty.
	 *
	 * @param array<string,mixed> $arInvoice The persisted ARInvoice record.
	 *
	 * @return string
	 */
	private function delivery(array $arInvoice): string {
		$xml     = '';
		$address = trim((string) ($arInvoice['deliverToAddress'] ?? ''));
		$country = strtoupper(trim((string) ($arInvoice['deliverToCountryCode'] ?? '')));
		if ($country !== '') {
			$xml .= '<ram:ShipToTradeParty><ram:PostalTradeAddress>';
			if ($address !== '') {
				$xml .= $this->element(name: 'ram:LineOne', value: $address);
			}

			$xml .= $this->element(name: 'ram:CountryID', value: $country) . '</ram:PostalTradeAddress></ram:ShipToTradeParty>';
		}

		$deliveryDate = trim((string) ($arInvoice['actualDeliveryDate'] ?? ''));
		if ($deliveryDate !== '') {
			$xml .= '<ram:ActualDeliverySupplyChainEvent><ram:OccurrenceDateTime>'
				. $this->date(prefix: 'udt', value: $deliveryDate)
				. '</ram:OccurrenceDateTime></ram:ActualDeliverySupplyChainEvent>';
		}

		if ($xml === '') {
			return '<ram:ApplicableHeaderTradeDelivery/>';
		}

		return '<ram:ApplicableHeaderTradeDelivery>' . $xml . '</ram:ApplicableHeaderTradeDelivery>';
	}//end delivery()

	/**
	 * Render a seller or buyer trade party in CII element order.
	 *
	 * @param string $tag      The party element (ram:SellerTradeParty or ram:BuyerTradeParty).
	 * @param string $name     The party name.
	 * @param string $legalId  The legal registration id, or ''.
	 * @param string $address  The address line, or ''.
	 * @param string $country  The ISO 3166 country code.
	 * @param string $vatId    The VAT id, or ''.
	 * @param string $endpoint A Peppol participant id `<scheme>:<id>`, or ''.
	 *
	 * @return string
	 */
	private function party(string $tag, string $name, string $legalId, string $address, string $country, string $vatId, string $endpoint=''): string {
		$xml = '<' . $tag . '>' . $this->element(name: 'ram:Name', value: $name);
		if ($legalId !== '') {
			$xml .= '<ram:SpecifiedLegalOrganization>' . $this->element(name: 'ram:ID', value: $legalId) . '</ram:SpecifiedLegalOrganization>';
		}

		$xml .= '<ram:PostalTradeAddress>';
		if ($address !== '') {
			$xml .= $this->element(name: 'ram:LineOne', value: $address);
		}

		$xml .= $this->element(name: 'ram:CountryID', value: $country) . '</ram:PostalTradeAddress>';

		// BT-49: an electronic address always names its scheme (BR-63).
		$parts = explode(':', $endpoint, 2);
		if (count($parts) === 2 && $parts[0] !== '' && $parts[1] !== '') {
			$xml .= '<ram:URIUniversalCommunication><ram:URIID schemeID="' . $this->attr(value: $parts[0]) . '">'
				. $this->escape(value: $parts[1]) . '</ram:URIID></ram:URIUniversalCommunication>';
		}

		if ($vatId !== '') {
			$xml .= '<ram:SpecifiedTaxRegistration><ram:ID schemeID="VA">' . $this->escape(value: $vatId) . '</ram:ID></ram:SpecifiedTaxRegistration>';
		}

		return $xml . '</' . $tag . '>';
	}//end party()

	/**
	 * The header trade settlement: currency, VAT breakdown, payment terms,
	 * totals and the preceding invoices (BG-3).
	 *
	 * @param array<string,mixed> $arInvoice The persisted ARInvoice record.
	 * @param string              $currency  Document currency code.
	 *
	 * @return string
	 */
	private function settlement(array $arInvoice, string $currency): string {
		$xml  = '<ram:ApplicableHeaderTradeSettlement>';
		$xml .= $this->element(name: 'ram:InvoiceCurrencyCode', value: $currency);
		$xml .= $this->paymentMeans(arInvoice: $arInvoice);
		$xml .= $this->taxBreakdown(arInvoice: $arInvoice);
		$xml .= $this->invoicingPeriod(arInvoice: $arInvoice);
		$xml .= $this->paymentTerms(arInvoice: $arInvoice);

		$netAmount   = (float) ($arInvoice['netAmount'] ?? 0);
		$grossAmount = (float) ($arInvoice['grossAmount'] ?? 0);
		$xml        .= '<ram:SpecifiedTradeSettlementHeaderMonetarySummation>'
			. $this->element(name: 'ram:LineTotalAmount', value: $this->money(amount: $netAmount))
			. $this->element(name: 'ram:TaxBasisTotalAmount', value: $this->money(amount: $netAmount))
			. '<ram:TaxTotalAmount currencyID="' . $this->attr(value: $currency) . '">'
			. $this->money(amount: (float) ($arInvoice['vatAmount'] ?? 0)) . '</ram:TaxTotalAmount>'
			. $this->element(name: 'ram:GrandTotalAmount', value: $this->money(amount: $grossAmount))
			. $this->element(name: 'ram:DuePayableAmount', value: $this->money(amount: $grossAmount))
			. '</ram:SpecifiedTradeSettlementHeaderMonetarySummation>';

		$xml .= $this->precedingInvoices(arInvoice: $arInvoice);

		return $xml . '</ram:ApplicableHeaderTradeSettlement>';
	}//end settlement()

	/**
	 * One header ApplicableTradeTax per `vatBreakdown` group. A group's `rate`
	 * is already a percentage, as in the UBL mapper.
	 *
	 * @param array<string,mixed> $arInvoice The persisted ARInvoice record.
	 *
	 * @return string
	 */
	private function taxBreakdown(array $arInvoice): string {
		$xml = '';
		foreach ((array) ($arInvoice['vatBreakdown'] ?? []) as $group) {
			if (is_array($group) === false) {
				continue;
			}

			$category  = (string) ($group['category'] ?? 'S');
			$exemption = (ReverseChargeNotice::CATEGORIES[strtoupper($category)] ?? null);
			$rate      = $group['rate'] ?? null;

			$xml .= '<ram:ApplicableTradeTax>';
			$xml .= $this->element(name: 'ram:CalculatedAmount', value: $this->money(amount: (float) ($group['taxAmount'] ?? 0)));
			$xml .= $this->element(name: 'ram:TypeCode', value: 'VAT');
			if ($exemption !== null) {
				$xml .= $this->element(name: 'ram:ExemptionReason', value: $exemption['reason']);
			}

			$xml .= $this->element(name: 'ram:BasisAmount', value: $this->money(amount: (float) ($group['taxableAmount'] ?? 0)));
			$xml .= $this->element(name: 'ram:CategoryCode', value: $category);
			if ($exemption !== null) {
				$xml .= $this->element(name: 'ram:ExemptionReasonCode', value: $exemption['code']);
			}

			if ($rate !== null) {
				$xml .= $this->element(name: 'ram:RateApplicablePercent', value: $this->number(value: (float) $rate));
			}

			$xml .= '</ram:ApplicableTradeTax>';
		}//end foreach

		return $xml;
	}//end taxBreakdown()

	/**
	 * The payment means (BG-16): its type code (BT-81) and the account to pay
	 * into (BT-84, BT-85), or nothing when the invoice names no type code.
	 *
	 * @param array<string,mixed> $arInvoice The persisted ARInvoice record.
	 *
	 * @return string
	 */
	private function paymentMeans(array $arInvoice): string {
		$typeCode = trim((string) ($arInvoice['paymentMeansTypeCode'] ?? ''));
		if ($typeCode === '') {
			return '';
		}

		$xml     = '<ram:SpecifiedTradeSettlementPaymentMeans>' . $this->element(name: 'ram:TypeCode', value: $typeCode);
		$account = trim((string) ($arInvoice['paymentAccountId'] ?? ''));
		if ($account !== '') {
			$xml  .= '<ram:PayeePartyCreditorFinancialAccount>' . $this->element(name: 'ram:IBANID', value: $account);
			$name  = trim((string) ($arInvoice['paymentAccountName'] ?? ''));
			if ($name !== '') {
				$xml .= $this->element(name: 'ram:AccountName', value: $name);
			}

			$xml .= '</ram:PayeePartyCreditorFinancialAccount>';
		}

		return $xml . '</ram:SpecifiedTradeSettlementPaymentMeans>';
	}//end paymentMeans()

	/**
	 * The invoicing period (BG-14), or nothing when it has neither a start nor an end.
	 *
	 * @param array<string,mixed> $arInvoice The persisted ARInvoice record.
	 *
	 * @return string
	 */
	private function invoicingPeriod(array $arInvoice): string {
		$start = trim((string) ($arInvoice['invoicingPeriodStart'] ?? ''));
		$end   = trim((string) ($arInvoice['invoicingPeriodEnd'] ?? ''));
		if ($start === '' && $end === '') {
			return '';
		}

		$xml = '<ram:BillingSpecifiedPeriod>';
		if ($start !== '') {
			$xml .= '<ram:StartDateTime>' . $this->date(prefix: 'udt', value: $start) . '</ram:StartDateTime>';
		}

		if ($end !== '') {
			$xml .= '<ram:EndDateTime>' . $this->date(prefix: 'udt', value: $end) . '</ram:EndDateTime>';
		}

		return $xml . '</ram:BillingSpecifiedPeriod>';
	}//end invoicingPeriod()

	/**
	 * The payment terms (BT-20) and due date (BT-9), or nothing when neither is set.
	 *
	 * @param array<string,mixed> $arInvoice The persisted ARInvoice record.
	 *
	 * @return string
	 */
	private function paymentTerms(array $arInvoice): string {
		$terms   = trim((string) ($arInvoice['paymentTerms'] ?? ''));
		$dueDate = trim((string) ($arInvoice['dueDate'] ?? ''));
		if ($terms === '' && $dueDate === '') {
			return '';
		}

		$xml = '<ram:SpecifiedTradePaymentTerms>';
		if ($terms !== '') {
			$xml .= $this->element(name: 'ram:Description', value: $terms);
		}

		if ($dueDate !== '') {
			$xml .= '<ram:DueDateDateTime>' . $this->date(prefix: 'udt', value: $dueDate) . '</ram:DueDateDateTime>';
		}

		return $xml . '</ram:SpecifiedTradePaymentTerms>';
	}//end paymentTerms()

	/**
	 * One InvoiceReferencedDocument per preceding invoice (BG-3), for example
	 * the down-payment invoices a final invoice deducts (REQ-SDP-006).
	 *
	 * @param array<string,mixed> $arInvoice The persisted ARInvoice record.
	 *
	 * @return string
	 */
	private function precedingInvoices(array $arInvoice): string {
		$xml = '';
		foreach ((array) ($arInvoice['precedingInvoiceReferences'] ?? []) as $reference) {
			if (is_array($reference) === false) {
				continue;
			}

			$number = trim((string) ($reference['reference'] ?? ''));
			if ($number === '') {
				continue;
			}

			$xml      .= '<ram:InvoiceReferencedDocument>' . $this->element(name: 'ram:IssuerAssignedID', value: $number);
			$issueDate = trim((string) ($reference['issueDate'] ?? ''));
			if ($issueDate !== '') {
				$xml .= '<ram:FormattedIssueDateTime>' . $this->date(prefix: 'qdt', value: $issueDate) . '</ram:FormattedIssueDateTime>';
			}

			$xml .= '</ram:InvoiceReferencedDocument>';
		}

		return $xml;
	}//end precedingInvoices()

	/**
	 * A CII date (format 102, YYYYMMDD) from an ISO date such as 2026-06-10.
	 *
	 * @param string $prefix The data-type namespace prefix (udt or qdt).
	 * @param string $value  The ISO date.
	 *
	 * @return string
	 */
	private function date(string $prefix, string $value): string {
		$compact = str_replace('-', '', substr(trim($value), 0, 10));

		return '<' . $prefix . ':DateTimeString format="102">' . $this->escape(value: $compact) . '</' . $prefix . ':DateTimeString>';
	}//end date()

	/**
	 * Render a single text element with XML escaping.
	 *
	 * @param string $name  Qualified element name.
	 * @param string $value Text content.
	 *
	 * @return string
	 */
	private function element(string $name, string $value): string {
		return '<' . $name . '>' . $this->escape(value: $value) . '</' . $name . '>';
	}//end element()

	/**
	 * Escape a value for an XML attribute.
	 *
	 * @param string $value Raw value.
	 *
	 * @return string
	 */
	private function attr(string $value): string {
		return htmlspecialchars($value, ENT_QUOTES | ENT_XML1, 'UTF-8');
	}//end attr()

	/**
	 * Escape a value for an XML text node.
	 *
	 * @param string $value Raw value.
	 *
	 * @return string
	 */
	private function escape(string $value): string {
		return htmlspecialchars($value, ENT_NOQUOTES | ENT_XML1, 'UTF-8');
	}//end escape()

	/**
	 * A money amount with two fraction digits.
	 *
	 * @param float $amount Amount in the invoice currency.
	 *
	 * @return string
	 */
	private function money(float $amount): string {
		return number_format($amount, 2, '.', '');
	}//end money()

	/**
	 * A decimal with up to four fraction digits, trailing zeros trimmed.
	 *
	 * @param float $value Numeric value.
	 *
	 * @return string
	 */
	private function number(float $value): string {
		$formatted = rtrim(rtrim(number_format($value, 4, '.', ''), '0'), '.');
		if ($formatted === '' || $formatted === '-') {
			return '0';
		}

		return $formatted;
	}//end number()
}//end class
