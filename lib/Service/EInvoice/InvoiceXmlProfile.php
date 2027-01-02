<?php

/**
 * Invoice XML profile
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Picks the syntax of an invoice's XML file from one app setting,
 * `einvoice_xml_profile`: NLCIUS UBL (the default, for NL and Peppol) or
 * Factur-X EN 16931 CII (for partners in Germany and France who require
 * Factur-X or ZUGFeRD). Peppol transmission always sends UBL: Peppol BIS
 * Billing 3.0 is a UBL format, so the setting does not reach it.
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

use OCA\Shillinq\Kernel\AppIdentity;
use OCA\Shillinq\Service\InvoicePdfGenerator;
use OCP\IAppConfig;

/**
 * Renders an issued invoice in the XML syntax the profile setting names.
 *
 * @spec openspec/changes/facturx-cii-invoice-output/specs/bookkeeping-einvoicing-ubl-peppol/spec.md
 */
final class InvoiceXmlProfile {
	/**
	 * The app setting that holds the profile.
	 *
	 * @var string
	 */
	public const SETTING = 'einvoice_xml_profile';

	/**
	 * NLCIUS UBL 2.1, the default.
	 *
	 * @var string
	 */
	public const NLCIUS_UBL = 'nlcius-ubl';

	/**
	 * Factur-X / ZUGFeRD EN 16931, UN/CEFACT CII syntax.
	 *
	 * @var string
	 */
	public const FACTURX_CII = 'facturx-en16931-cii';

	/**
	 * Constructor.
	 *
	 * @param ArInvoiceUblMapper $ublMapper Renders NLCIUS UBL.
	 * @param ArInvoiceCiiMapper $ciiMapper Renders Factur-X CII.
	 * @param IAppConfig|null    $appConfig Holds the setting; without it the profile is UBL.
	 */
	public function __construct(
		private readonly ArInvoiceUblMapper $ublMapper,
		private readonly ArInvoiceCiiMapper $ciiMapper,
		private readonly ?IAppConfig $appConfig=null,
	) {
	}//end __construct()

	/**
	 * The configured profile. Any value other than the CII profile, an empty
	 * one included, is UBL, so a typo never switches an administration away
	 * from the format its partners already read.
	 *
	 * @return string One of the profile constants.
	 *
	 * @spec openspec/changes/facturx-cii-invoice-output/specs/bookkeeping-einvoicing-ubl-peppol/spec.md
	 */
	public function profile(): string {
		if ($this->appConfig === null) {
			return self::NLCIUS_UBL;
		}

		$value = trim($this->appConfig->getValueString(AppIdentity::APP_ID, self::SETTING, self::NLCIUS_UBL));
		if ($value === self::FACTURX_CII) {
			return self::FACTURX_CII;
		}

		return self::NLCIUS_UBL;
	}//end profile()

	/**
	 * Render an issued invoice in the configured syntax.
	 *
	 * @param array<string,mixed> $arInvoice The ARInvoice, in lifecycleState issued.
	 *
	 * @return string The XML document.
	 *
	 * @throws \RuntimeException When the invoice is not issued.
	 *
	 * @spec openspec/changes/facturx-cii-invoice-output/specs/bookkeeping-einvoicing-ubl-peppol/spec.md
	 */
	public function render(array $arInvoice): string {
		if ($this->profile() === self::FACTURX_CII) {
			return $this->ciiMapper->toFacturXXml(arInvoice: $arInvoice);
		}

		return $this->ublMapper->toNlciusXml(arInvoice: $arInvoice);
	}//end render()

	/**
	 * The invoice PDF of the configured profile: PDF/A-3 Factur-X with the
	 * CII attached as factur-x.xml for the CII profile, else the hybrid PDF
	 * with the NLCIUS UBL attached as ubl-invoice.xml and no PDF/A claim.
	 *
	 * @param array<string,mixed> $arInvoice The ARInvoice, in lifecycleState issued.
	 * @param InvoicePdfGenerator $generator Writes the PDF.
	 *
	 * @return array{filename:string,pdf:string,mimeType:string,embeddedXmlFilename:string}
	 *
	 * @throws \RuntimeException When the invoice is not issued.
	 *
	 * @spec openspec/changes/facturx-pdfa3-invoice/specs/bookkeeping-einvoicing-ubl-peppol/spec.md#requirement-req-einv-011-the-invoice-pdf-of-the-cii-profile-shall-be-pdfa-3-factur-x
	 */
	public function invoicePdf(array $arInvoice, InvoicePdfGenerator $generator): array {
		$lines = (array)($arInvoice['invoiceLines'] ?? []);
		if ($this->profile() === self::FACTURX_CII) {
			return $generator->generateFacturXPdf(
				invoice: $arInvoice,
				lines: $lines,
				ciiXml: $this->ciiMapper->toFacturXXml(arInvoice: $arInvoice)
			);
		}

		return $generator->generateHybridPdf(
			invoice: $arInvoice,
			lines: $lines,
			ublXml: $this->ublMapper->toNlciusXml(arInvoice: $arInvoice)
		);
	}//end invoicePdf()
}//end class
