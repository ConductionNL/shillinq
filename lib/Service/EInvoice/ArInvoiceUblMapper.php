<?php

/**
 * NLCIUS UBL 2.1 Invoice Mapper
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Pure transformation of a persisted `ARInvoice` (plus its EN 16931 seller/buyer
 * identifiers and `invoiceLines`/`vatBreakdown` groups already carried on the
 * schema — see add-shillinq-invoice-lines.json) into a UBL 2.1 `Invoice` XML
 * document restricted to the NLCIUS customisation (REQ-EINV-001). Mirrors the
 * existing {@see \OCA\Shillinq\Service\PurchaseOrder\PeppolBisOrderMapper}
 * structure and reuses the CBC/CAC vocabulary already parsed by
 * {@see \OCA\Shillinq\Service\SupplierInvoiceService::parseUblInvoice()} so the
 * outbound and inbound UBL surfaces stay symmetric.
 *
 * The mapper is deliberately I/O-free: it consumes the ARInvoice record (with
 * euro-float monetary fields, as persisted by this app — never integer cents)
 * and returns an XML string. It never touches OpenRegister or the transmission
 * port directly.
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
 * @spec openspec/specs/bookkeeping-einvoicing-ubl-peppol/spec.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service\EInvoice;

use OCA\Shillinq\Service\Tax\ReverseChargeNotice;
use RuntimeException;

/**
 * Stateless ARInvoice -> UBL 2.1 / NLCIUS Invoice document mapper.
 *
 * @spec openspec/specs/bookkeeping-einvoicing-ubl-peppol/spec.md
 */
final class ArInvoiceUblMapper {
	/**
	 * NLCIUS customisation identifier (EN 16931 compliant, NEN NLCIUS v1.0).
	 *
	 * @var string
	 */
	public const CUSTOMIZATION_ID = 'urn:cen.eu:en16931:2017#compliant#urn:fdc:nen.nl:nlcius:v1.0';

	/**
	 * Peppol BIS Billing 3.0 profile identifier.
	 *
	 * @var string
	 */
	public const PROFILE_ID = 'urn:fdc:peppol.eu:2017:poacc:billing:01:1.0';

	/**
	 * Lifecycle state an ARInvoice must be in before it may be rendered for
	 * transmission (REQ-EINV-001 scenario 2).
	 *
	 * @var string
	 */
	public const REQUIRED_LIFECYCLE_STATE = 'issued';

	/**
	 * Constructor.
	 *
	 * @param XmlText                    $xml        Escapes text and formats numbers.
	 * @param PrecedingInvoiceReferences $references Reads the preceding invoices (BG-3).
	 */
	public function __construct(
		private readonly XmlText $xml=new XmlText(),
		private readonly PrecedingInvoiceReferences $references=new PrecedingInvoiceReferences(),
	) {
	}//end __construct()

	/**
	 * Map a persisted ARInvoice into a NLCIUS-restricted UBL 2.1 Invoice XML string.
	 *
	 * @param array<string,mixed> $arInvoice The persisted ARInvoice record (EN 16931
	 *                                       seller/buyer fields + invoiceLines +
	 *                                       vatBreakdown from add-shillinq-invoice-lines.json).
	 *
	 * @return string The UBL 2.1 Invoice XML document.
	 *
	 * @throws RuntimeException When the invoice is not in the required `issued`
	 *                          lifecycle state — no XML is produced (REQ-EINV-001).
	 *
	 * @spec openspec/specs/bookkeeping-einvoicing-ubl-peppol/spec.md
	 * @spec openspec/specs/bookkeeping-einvoicing-ubl-peppol/spec.md (REQ-EINV-010)
	 */
	public function toNlciusXml(array $arInvoice): string {
		$lifecycleState = (string)($arInvoice['lifecycleState'] ?? '');
		if ($lifecycleState !== self::REQUIRED_LIFECYCLE_STATE) {
			throw new RuntimeException(
				'ARInvoice must be in lifecycleState "' . self::REQUIRED_LIFECYCLE_STATE . '" to render a NLCIUS document (got "' . $lifecycleState . '")'
			);
		}

		$currency = (string)($arInvoice['currency'] ?? 'EUR');

		return $this->documentHead(arInvoice: $arInvoice, currency: $currency)
			. $this->partiesAndTerms(arInvoice: $arInvoice)
			. $this->taxTotal(arInvoice: $arInvoice, currency: $currency, vatAmount: (float)($arInvoice['vatAmount'] ?? 0))
			. $this->monetaryTotalAndLines(arInvoice: $arInvoice, currency: $currency)
			. '</Invoice>';
	}//end toNlciusXml()

	/**
	 * The billing references, supplier, customer and payment terms.
	 *
	 * @param array<string,mixed> $arInvoice The persisted ARInvoice record.
	 *
	 * @return string
	 */
	private function partiesAndTerms(array $arInvoice): string {
		$xml = $this->billingReferences(arInvoice: $arInvoice);
		$xml .= $this->supplierParty(arInvoice: $arInvoice);
		$xml .= $this->customerParty(arInvoice: $arInvoice);

		$paymentTerms = trim((string)($arInvoice['paymentTerms'] ?? ''));
		if ($paymentTerms !== '') {
			$xml .= '<cac:PaymentTerms>' . $this->xml->element(name: 'cbc:Note', value: $paymentTerms) . '</cac:PaymentTerms>';
		}

		return $xml;
	}//end partiesAndTerms()

	/**
	 * The XML declaration, root element and header elements up to the BT-10 buyer reference.
	 *
	 * @param array<string,mixed> $arInvoice The persisted ARInvoice record.
	 * @param string              $currency  Document currency code.
	 *
	 * @return string
	 */
	private function documentHead(array $arInvoice, string $currency): string {
		$xml = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n";
		$xml .= '<Invoice xmlns="urn:oasis:names:specification:ubl:schema:xsd:Invoice-2"'
			. ' xmlns:cac="urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2"'
			. ' xmlns:cbc="urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2">';

		$xml .= $this->xml->element(name: 'cbc:CustomizationID', value: self::CUSTOMIZATION_ID);
		$xml .= $this->xml->element(name: 'cbc:ProfileID', value: self::PROFILE_ID);
		$xml .= $this->xml->element(name: 'cbc:ID', value: (string)($arInvoice['invoiceNumber'] ?? ''));
		$xml .= $this->xml->element(name: 'cbc:IssueDate', value: (string)($arInvoice['invoiceDate'] ?? ''));
		$xml .= $this->xml->element(name: 'cbc:DueDate', value: (string)($arInvoice['dueDate'] ?? ''));
		$xml .= $this->xml->element(
			name: 'cbc:InvoiceTypeCode',
			value: (string)($arInvoice['invoiceTypeCode'] ?? '380')
		);
		// BT-22 Invoice note: a reverse-charged invoice says so, in UBL order
		// before the currency (tax-icp-and-reverse-charge REQ-ICR-001).
		$reverseCharge = (new ReverseChargeNotice())->forInvoice(invoice: $arInvoice);
		if ($reverseCharge !== null) {
			$xml .= $this->xml->element(name: 'cbc:Note', value: $reverseCharge['noticeNl']);
		}

		$xml .= $this->xml->element(name: 'cbc:DocumentCurrencyCode', value: $currency);

		// BT-10 Buyer reference: the reference the customer gave the invoice,
		// in UBL order after the currency. No reference, no element (REQ-EINV-010).
		$buyerReference = trim((string)($arInvoice['customerReference'] ?? ''));
		if ($buyerReference !== '') {
			$xml .= $this->xml->element(name: 'cbc:BuyerReference', value: $buyerReference);
		}

		return $xml;
	}//end documentHead()

	/**
	 * The legal monetary total followed by the rendered invoice lines.
	 *
	 * @param array<string,mixed> $arInvoice The persisted ARInvoice record.
	 * @param string              $currency  Document currency code.
	 *
	 * @return string
	 */
	private function monetaryTotalAndLines(array $arInvoice, string $currency): string {
		$netAmount = (float)($arInvoice['netAmount'] ?? 0);
		$grossAmount = (float)($arInvoice['grossAmount'] ?? 0);
		$xml = '';
		$xml .= '<cac:LegalMonetaryTotal>';
		$xml .= $this->amount(name: 'cbc:LineExtensionAmount', value: $netAmount, currency: $currency);
		$xml .= $this->amount(name: 'cbc:TaxExclusiveAmount', value: $netAmount, currency: $currency);
		$xml .= $this->amount(name: 'cbc:TaxInclusiveAmount', value: $grossAmount, currency: $currency);
		$xml .= $this->amount(name: 'cbc:PayableAmount', value: $grossAmount, currency: $currency);
		$xml .= '</cac:LegalMonetaryTotal>';

		$lines = (array)($arInvoice['invoiceLines'] ?? []);
		$index = 0;
		foreach ($lines as $line) {
			if (is_array($line) === false) {
				continue;
			}

			$index++;
			$xml .= $this->renderLine(line: $line, currency: $currency, fallbackLineNumber: $index);
		}

		return $xml;
	}//end monetaryTotalAndLines()

	/**
	 * Render one cac:BillingReference per preceding invoice (BG-3): on a final
	 * invoice, each down-payment invoice it deducts (sales-down-payments
	 * REQ-SDP-006). In UBL order they follow BuyerReference and precede the seller.
	 *
	 * @param array<string,mixed> $arInvoice The ARInvoice record.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/bookkeeping-accounts-receivable-core/spec.md
	 */
	private function billingReferences(array $arInvoice): string {
		$xml = '';
		foreach ($this->references->forInvoice(arInvoice: $arInvoice) as $reference) {
			$xml .= '<cac:BillingReference><cac:InvoiceDocumentReference>';
			$xml .= $this->xml->element(name: 'cbc:ID', value: $reference['number']);
			if ($reference['issueDate'] !== '') {
				$xml .= $this->xml->element(name: 'cbc:IssueDate', value: $reference['issueDate']);
			}

			$xml .= '</cac:InvoiceDocumentReference></cac:BillingReference>';
		}

		return $xml;
	}//end billingReferences()

	/**
	 * Render the AccountingSupplierParty (seller) block.
	 *
	 * @param array<string,mixed> $arInvoice The ARInvoice record.
	 *
	 * @return string
	 */
	private function supplierParty(array $arInvoice): string {
		$name = (string)($arInvoice['sellerName'] ?? '');
		$identifier = (string)($arInvoice['sellerIdentifier'] ?? '');
		$vatId = (string)($arInvoice['sellerVatId'] ?? '');
		$taxRegId = (string)($arInvoice['sellerTaxRegId'] ?? '');
		$address = (string)($arInvoice['sellerAddress'] ?? '');
		$countryCode = (string)($arInvoice['sellerCountryCode'] ?? 'NL');

		$xml = '<cac:AccountingSupplierParty><cac:Party>';
		if ($identifier !== '') {
			$xml .= $this->xml->element(name: 'cbc:EndpointID', value: $identifier);
		}

		$xml .= '<cac:PartyName>' . $this->xml->element(name: 'cbc:Name', value: $name) . '</cac:PartyName>';
		if ($address !== '') {
			$xml .= '<cac:PostalAddress>'
				. $this->xml->element(name: 'cbc:StreetName', value: $address)
				. '<cac:Country>' . $this->xml->element(name: 'cbc:IdentificationCode', value: $countryCode) . '</cac:Country>'
				. '</cac:PostalAddress>';
		}

		if ($vatId !== '') {
			$xml .= '<cac:PartyTaxScheme>'
				. $this->xml->element(name: 'cbc:CompanyID', value: $vatId)
				. '<cac:TaxScheme>' . $this->xml->element(name: 'cbc:ID', value: 'VAT') . '</cac:TaxScheme>'
				. '</cac:PartyTaxScheme>';
		}

		$xml .= '<cac:PartyLegalEntity>' . $this->xml->element(name: 'cbc:RegistrationName', value: $name);
		if ($taxRegId !== '') {
			$xml .= $this->xml->element(name: 'cbc:CompanyID', value: $taxRegId);
		}

		$xml .= '</cac:PartyLegalEntity>';
		$xml .= '</cac:Party></cac:AccountingSupplierParty>';

		return $xml;
	}//end supplierParty()

	/**
	 * Render the AccountingCustomerParty (debtor/buyer) block.
	 *
	 * @param array<string,mixed> $arInvoice The ARInvoice record.
	 *
	 * @return string
	 */
	private function customerParty(array $arInvoice): string {
		$customerId = (string)($arInvoice['customerId'] ?? '');
		$vatId = (string)($arInvoice['buyerVatId'] ?? '');
		$legalRegId = (string)($arInvoice['buyerLegalRegId'] ?? '');
		$address = (string)($arInvoice['buyerAddress'] ?? '');
		$participant = (string)($arInvoice['buyerPeppolParticipantId'] ?? '');

		$xml = '<cac:AccountingCustomerParty><cac:Party>';
		$endpointId = $participant;
		if ($endpointId === '') {
			$endpointId = $customerId;
		}

		if ($endpointId !== '') {
			$xml .= $this->xml->element(name: 'cbc:EndpointID', value: $endpointId);
		}

		$xml .= '<cac:PartyName>' . $this->xml->element(name: 'cbc:Name', value: $customerId) . '</cac:PartyName>';
		if ($address !== '') {
			$xml .= '<cac:PostalAddress>' . $this->xml->element(name: 'cbc:StreetName', value: $address) . '</cac:PostalAddress>';
		}

		if ($vatId !== '') {
			$xml .= '<cac:PartyTaxScheme>'
				. $this->xml->element(name: 'cbc:CompanyID', value: $vatId)
				. '<cac:TaxScheme>' . $this->xml->element(name: 'cbc:ID', value: 'VAT') . '</cac:TaxScheme>'
				. '</cac:PartyTaxScheme>';
		}

		if ($legalRegId !== '') {
			$xml .= '<cac:PartyLegalEntity>' . $this->xml->element(name: 'cbc:CompanyID', value: $legalRegId) . '</cac:PartyLegalEntity>';
		}

		$xml .= '</cac:Party></cac:AccountingCustomerParty>';

		return $xml;
	}//end customerParty()

	/**
	 * Render the cac:TaxTotal block from vatAmount + the vatBreakdown groups.
	 *
	 * @param array<string,mixed> $arInvoice The ARInvoice record.
	 * @param string $currency ISO 4217 currency code.
	 * @param float $vatAmount Total VAT amount.
	 *
	 * @return string
	 */
	private function taxTotal(array $arInvoice, string $currency, float $vatAmount): string {
		$xml = '<cac:TaxTotal>';
		$xml .= $this->amount(name: 'cbc:TaxAmount', value: $vatAmount, currency: $currency);

		$breakdown = (array)($arInvoice['vatBreakdown'] ?? []);
		foreach ($breakdown as $group) {
			if (is_array($group) === false) {
				continue;
			}

			$category = (string)($group['category'] ?? 'S');
			$taxableAmount = (float)($group['taxableAmount'] ?? 0);
			$taxAmount = (float)($group['taxAmount'] ?? 0);
			$rate = $group['rate'] ?? null;

			$xml .= '<cac:TaxSubtotal>';
			$xml .= $this->amount(name: 'cbc:TaxableAmount', value: $taxableAmount, currency: $currency);
			$xml .= $this->amount(name: 'cbc:TaxAmount', value: $taxAmount, currency: $currency);
			$xml .= '<cac:TaxCategory>';
			$xml .= $this->xml->element(name: 'cbc:ID', value: $category);
			if ($rate !== null) {
				$xml .= $this->xml->element(name: 'cbc:Percent', value: $this->xml->number(value: (float)$rate));
			}

			// A reverse-charge group names its exemption reason (EN 16931
			// BR-IC-10, BR-AE-10; tax-icp-and-reverse-charge REQ-ICR-001).
			$exemption = (ReverseChargeNotice::CATEGORIES[strtoupper($category)] ?? null);
			if ($exemption !== null) {
				$xml .= $this->xml->element(name: 'cbc:TaxExemptionReasonCode', value: $exemption['code']);
				$xml .= $this->xml->element(name: 'cbc:TaxExemptionReason', value: $exemption['reason']);
			}

			$xml .= '<cac:TaxScheme>' . $this->xml->element(name: 'cbc:ID', value: 'VAT') . '</cac:TaxScheme>';
			$xml .= '</cac:TaxCategory>';
			$xml .= '</cac:TaxSubtotal>';
		}//end foreach

		$xml .= '</cac:TaxTotal>';

		return $xml;
	}//end taxTotal()

	/**
	 * Render one cac:InvoiceLine from an `invoiceLines[]` entry.
	 *
	 * @param array<string,mixed> $line One EN 16931 invoice line
	 *                                  (add-shillinq-invoice-lines.json shape).
	 * @param string $currency ISO 4217 currency code.
	 * @param int $fallbackLineNumber Position in the document (1-based),
	 *                                used when the line carries no lineId.
	 *
	 * @return string
	 */
	private function renderLine(array $line, string $currency, int $fallbackLineNumber): string {
		$lineId = trim((string)($line['lineId'] ?? ''));
		if ($lineId === '') {
			$lineId = (string)$fallbackLineNumber;
		}

		$quantity = (float)($line['quantity'] ?? 0);
		$unitCode = (string)($line['unitCode'] ?? 'EA');
		$netAmount = (float)($line['netAmount'] ?? 0);
		$itemName = (string)($line['itemName'] ?? '');
		$netPrice = (float)($line['netPrice'] ?? 0);
		$vatCat = (string)($line['vatCategory'] ?? 'S');
		$vatRate = $line['vatRate'] ?? null;

		$xml = '<cac:InvoiceLine>';
		$xml .= $this->xml->element(name: 'cbc:ID', value: $lineId);
		$xml .= '<cbc:InvoicedQuantity unitCode="' . $this->xml->attr(value: $unitCode) . '">'
			. $this->xml->number(value: $quantity)
			. '</cbc:InvoicedQuantity>';
		$xml .= $this->amount(name: 'cbc:LineExtensionAmount', value: $netAmount, currency: $currency);

		$xml .= '<cac:Item>';
		$xml .= $this->xml->element(name: 'cbc:Name', value: $itemName);
		$xml .= $this->sellersItemIdentification(line: $line);
		$xml .= '<cac:ClassifiedTaxCategory>';
		$xml .= $this->xml->element(name: 'cbc:ID', value: $vatCat);
		if ($vatRate !== null) {
			$xml .= $this->xml->element(name: 'cbc:Percent', value: $this->xml->number(value: ((float)$vatRate * 100)));
		}

		$xml .= '<cac:TaxScheme>' . $this->xml->element(name: 'cbc:ID', value: 'VAT') . '</cac:TaxScheme>';
		$xml .= '</cac:ClassifiedTaxCategory>';
		$xml .= '</cac:Item>';

		$xml .= '<cac:Price>' . $this->amount(name: 'cbc:PriceAmount', value: $netPrice, currency: $currency) . '</cac:Price>';
		$xml .= '</cac:InvoiceLine>';

		return $xml;
	}//end renderLine()

	/**
	 * The line's cac:SellersItemIdentification (BT-155), or nothing when the
	 * line carries no item code. It sits after cbc:Name, as UBL 2.1 orders it.
	 *
	 * @param array<string,mixed> $line One `invoiceLines[]` entry.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/archive/2026-11-30-invoice-line-product-variant/specs/shillinq-invoice-quick-draft/spec.md#requirement-req-iqd-010-a-quick-draft-line-can-be-picked-from-the-product-master-with-its-variant
	 */
	private function sellersItemIdentification(array $line): string {
		$code = trim((string)($line['sellersItemId'] ?? ''));
		if ($code === '') {
			return '';
		}

		return '<cac:SellersItemIdentification>' . $this->xml->element(name: 'cbc:ID', value: $code) . '</cac:SellersItemIdentification>';
	}//end sellersItemIdentification()

	/**
	 * Render a currency-qualified monetary element.
	 *
	 * @param string $name Qualified element name (e.g. cbc:PayableAmount).
	 * @param float $value Amount.
	 * @param string $currency ISO 4217 currency code.
	 *
	 * @return string
	 */
	private function amount(string $name, float $value, string $currency): string {
		return '<' . $name . ' currencyID="' . $this->xml->attr(value: $currency) . '">' . $this->xml->money(amount: $value) . '</' . $name . '>';
	}//end amount()
}//end class
