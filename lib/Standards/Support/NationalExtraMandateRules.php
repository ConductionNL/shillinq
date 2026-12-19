<?php

/**
 * Shillinq national extra-tail e-invoicing and SAF-T rules.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Standards
 * @package  OCA\Shillinq\Standards\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bookkeeping-rule-engine/spec.md
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters, Generic.Files.LineLength, Squiz.Commenting.InlineComment
 */

declare(strict_types=1);

namespace OCA\Shillinq\Standards\Support;


/**
 * The e-invoicing mandate and SAF-T export predicates of NationalExtraTailChecks. Uses the host class's private static field helpers through self::.
 *
 * @spec openspec/specs/bookkeeping-rule-engine/spec.md
 */
trait NationalExtraMandateRules {
	/**
	 * Italy: FatturaPA XML transmitted through the Sistema di Interscambio.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function itEinvoiceSdiB2b(array $o): bool {
		return self::mandateOk($o, 'FatturaPA', 'SdI');

	}//end itEinvoiceSdiB2b()

	/**
	 * Spain VERI*FACTU: tamper-evident, chained invoice records.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function esVerifactuCertifiedSoftware(array $o): bool {
		return self::mandateOk($o, 'VERIFACTU', 'AEAT')
			&& self::isTrue($o, 'chainedRecords');

	}//end esVerifactuCertifiedSoftware()

	/**
	 * Spain Basque Country / Navarre: signed, chained TicketBAI records.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function esTicketbaiBasque(array $o): bool {
		return self::mandateOk($o, 'TicketBAI', 'regional')
			&& self::isTrue($o, 'chainedRecords');

	}//end esTicketbaiBasque()

	/**
	 * Spain SII: near-real-time VAT ledger submission to the AEAT.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function esSiiRealTimeVat(array $o): bool {
		return self::mandateOk($o, 'SII', 'AEAT')
			&& self::isTrue($o, 'realTime');

	}//end esSiiRealTimeVat()

	/**
	 * Belgium: structured Peppol e-invoices for B2B from 2026-01-01.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function beEinvoiceB2bPeppol(array $o): bool {
		return self::mandateOk($o, 'Peppol-BIS', 'Peppol')
			&& self::mandateLiveBy($o, '2026-01-01');

	}//end beEinvoiceB2bPeppol()

	/**
	 * Portugal: certified billing software, e-Fatura reporting with ATCUD/QR.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function ptSaftPtBilling(array $o): bool {
		return self::mandateOk($o, 'SAF-T-PT', 'e-Fatura')
			&& self::isTrue($o, 'qrCode') && self::isTrue($o, 'atcud');

	}//end ptSaftPtBilling()

	/**
	 * Romania: B2B invoices via RO e-Factura.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function roEfacturaB2b(array $o): bool {
		return self::mandateOk($o, 'RO-CIUS', 'e-Factura');

	}//end roEfacturaB2b()

	/**
	 * Hungary RTIR: real-time invoice-data reporting via Online Számla.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function huRtirOnlineSzamla(array $o): bool {
		return self::mandateOk($o, 'NAV-XML', 'OnlineSzamla')
			&& self::isTrue($o, 'realTime');

	}//end huRtirOnlineSzamla()

	/**
	 * Greece myDATA: revenue/expense records transmitted to the AADE.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function grMydataLedgers(array $o): bool {
		return self::mandateOk($o, 'myDATA', 'AADE');

	}//end grMydataLedgers()

	/**
	 * Lithuania i.SAF: issued/received invoice registers to the tax authority.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function ltIsafVatInvoices(array $o): bool {
		return self::mandateOk($o, 'i.SAF', 'VMI');

	}//end ltIsafVatInvoices()

	/**
	 * France: receive from 2026-09-01; large/intermediate also issue from then.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function frEinvoiceB2b2026(array $o): bool {
		return self::mandateOk($o, 'Factur-X', 'PPF')
			&& self::mandateLiveBy($o, '2026-09-01');

	}//end frEinvoiceB2b2026()

	/**
	 * Poland KSeF: structured B2B invoices via the national system.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function plKsefB2b(array $o): bool {
		return self::mandateOk($o, 'FA(2)', 'KSeF');

	}//end plKsefB2b()

	/**
	 * Germany: structured EN 16931 e-invoices; receive from 2025-01-01.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function deEinvoiceB2b2025(array $o): bool {
		return self::mandateOk($o, 'XRechnung', 'EN16931')
			&& self::mandateLiveBy($o, '2025-01-01');

	}//end deEinvoiceB2b2025()

	/**
	 * Portugal accounting SAF-T (PT) — postponed but the system must be capable.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function ptSaftPtAccounting(array $o): bool {
		return self::saftOk($o, 'PT', 'accounting');

	}//end ptSaftPtAccounting()

	/**
	 * Romania SAF-T via Declaratia D406 (GL, AR/AP, fixed assets, inventory).
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function roSaftD406(array $o): bool {
		return self::saftOk($o, 'RO', 'd406')
			&& self::saftCovers($o, ['general-ledger', 'accounts-receivable', 'accounts-payable', 'fixed-assets', 'inventory']);

	}//end roSaftD406()

	/**
	 * Lithuania i.SAF-T accounting file on request.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function ltIsaftAccounting(array $o): bool {
		return self::saftOk($o, 'LT', 'i.SAF-T');

	}//end ltIsaftAccounting()

	/**
	 * Norway SAF-T Financial on request.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function noSaftFinancial(array $o): bool {
		return self::saftOk($o, 'NO', 'financial');

	}//end noSaftFinancial()

	/**
	 * Austria SAF-T export on demand during an audit.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function atSaftOnDemand(array $o): bool {
		return self::saftOk($o, 'AT', 'saft')
			&& self::isTrue($o, 'onDemand');

	}//end atSaftOnDemand()

	/**
	 * Luxembourg FAIA (Fichier d'Audit Informatisé AED).
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function luSaftFec(array $o): bool {
		return self::saftOk($o, 'LU', 'FAIA');

	}//end luSaftFec()

	/**
	 * France FEC produced at the start of a tax audit.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function frFecOnDemand(array $o): bool {
		return self::saftOk($o, 'FR', 'FEC')
			&& self::isTrue($o, 'onDemand');

	}//end frFecOnDemand()

	/**
	 * Poland JPK (JPK_VAT and other JPK files) periodically or on demand.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function plJpkSaft(array $o): bool {
		return self::saftOk($o, 'PL', 'JPK');

	}//end plJpkSaft()

	/**
	 * Denmark SAF-T export under the digital bookkeeping requirements.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function dkSaftOnDemand(array $o): bool {
		return self::saftOk($o, 'DK', 'saft')
			&& self::isTrue($o, 'onDemand');

	}//end dkSaftOnDemand()

	/**
	 * Bulgaria SAF-T phased from 2026.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function bgSaft2026(array $o): bool {
		return self::saftOk($o, 'BG', 'saft');

	}//end bgSaft2026()
}
