<?php

/**
 * VAT Directive tax-point, taxable-amount and rate checks
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Contributes the ARInvoice tax point (art. 63), obligation to invoice (art. 220),
 * taxable amount (arts. 73/78/79) and VAT rate (arts. 93/96/97/98) predicates of the
 * `vat` rule domain. Split out of VatChecks, which keeps the exemption and
 * reverse-charge predicates; the registry merges both providers.
 *
 * @category Standards
 * @package  OCA\Shillinq\Standards\Checks
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bookkeeping-rule-engine/spec.md
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters, Squiz.Commenting.InlineComment, Squiz.PHP.DisallowInlineIf
 */

declare(strict_types=1);

namespace OCA\Shillinq\Standards\Checks;

/**
 * Executable EU VAT Directive tax-point, taxable-amount and rate checks on ARInvoice.
 */
class VatChargeAndRateChecks implements CheckProvider {

	/**
	 * Per-object-type, per-rule predicates for the tax point, taxable amount and rate rules.
	 *
	 * @return array<string, array<string, callable>>
	 */
	public static function checks(): array {
		return ['ARInvoice' => self::arInvoiceChargeAndRateChecks()];

	}//end checks()

	/**
	 * No default seed rows: the ARInvoice VAT note defaults are VatChecks's.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function seedSpec(): array {
		return [];

	}//end seedSpec()

	/**
	 * The ARInvoice tax-point, invoicing, taxable-amount and rate predicates, keyed by rule id, in registry order.
	 *
	 * @return array<string, callable>
	 */
	private static function arInvoiceChargeAndRateChecks(): array {
		return [
			// --- Tax point (chargeable event) — VAT Directive art. 63. ---
			'vatdir-art63-tax-point-supply' => self::art63TaxPointSupply(...),

			// --- Obligation to invoice — VAT Directive art. 220. ---
			'vatdir-art220-obligation-to-invoice' => self::art220ObligationToInvoice(...),

			// --- Taxable amount — VAT Directive art. 73. ---
			'vatdir-art73-taxable-amount' => self::art73TaxableAmount(...),
			'vatdir-art78-taxable-amount-inclusions' => self::art78TaxableAmountInclusions(...),
			'vatdir-art79-taxable-amount-exclusions' => self::art79TaxableAmountExclusions(...),

			// --- VAT rate stated and within directive bounds. ---
			'vatdir-art93-rate-applicable' => self::art93RateApplicable(...),
			'vatdir-art96-standard-rate-single' => self::art96StandardRateSingle(...),
			'vatdir-art97-standard-rate-minimum' => self::art97StandardRateMinimum(...),
			'vatdir-art98-reduced-rates' => self::art98ReducedRates(...),
		];

	}//end arInvoiceChargeAndRateChecks()

	/**
	 * The supply date / value-added-tax point must be stated so the moment
	 * VAT became chargeable is recorded on the invoice.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function art63TaxPointSupply(array $o): bool {
		return (self::present($o, 'supplyDate')
			|| self::present($o, 'taxPointDate') || self::present($o, 'invoiceDate'));

	}//end art63TaxPointSupply()

	/**
	 * An invoice exists for the supply: it carries a number and an issue date.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function art220ObligationToInvoice(array $o): bool {
		return (self::present($o, 'invoiceNumber')
			&& self::present($o, 'invoiceDate'));

	}//end art220ObligationToInvoice()

	/**
	 * The consideration (net taxable amount) is stated and non-negative, and
	 * — when broken down per rate — reconciles to the sum of the breakdown.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function art73TaxableAmount(array $o): bool {
		return VatBreakdown::taxableAmountStated($o);

	}//end art73TaxableAmount()

	/**
	 * art. 78: the taxable base per category reconciles to the line net of
	 * that category (i.e. it already includes the line consideration); the
	 * sum of breakdown taxable amounts equals the document line net total.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function art78TaxableAmountInclusions(array $o): bool {
		return VatBreakdown::breakdownTaxableReconciles($o);

	}//end art78TaxableAmountInclusions()

	/**
	 * art. 79: document-level early-payment/discount reductions are modelled
	 * as allowances that REDUCE the base — the taxable base must equal line
	 * net minus document allowances plus document charges.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function art79TaxableAmountExclusions(array $o): bool {
		return VatBreakdown::baseNetOfAllowances($o);

	}//end art79TaxableAmountExclusions()

	/**
	 * art. 93: the applicable rate is stated on every rated breakdown group.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function art93RateApplicable(array $o): bool {
		return VatBreakdown::ratedGroupsHaveRate($o);

	}//end art93RateApplicable()

	/**
	 * art. 96: a single standard rate — at most one distinct positive standard
	 * rate across the Standard-rated ('S') breakdown groups of the invoice.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function art96StandardRateSingle(array $o): bool {
		return VatBreakdown::singleStandardRate($o);

	}//end art96StandardRateSingle()

	/**
	 * art. 97: the standard rate shall not be lower than 15 %.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function art97StandardRateMinimum(array $o): bool {
		return VatBreakdown::standardRateAtLeast($o, 15.0);

	}//end art97StandardRateMinimum()

	/**
	 * art. 98: a reduced rate (a positive rate below the 15 % standard floor)
	 * shall not be lower than 5 %.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function art98ReducedRates(array $o): bool {
		return VatBreakdown::reducedRateAtLeast($o, 5.0);

	}//end art98ReducedRates()

	/**
	 * A non-empty scalar value is present under $key.
	 *
	 * @param array<string, mixed> $o The object.
	 * @param string $key The field name.
	 *
	 * @return bool
	 */
	private static function present(array $o, string $key): bool {
		return array_key_exists($key, $o) === true && trim((string)$o[$key]) !== '';
	}//end present()
}//end class
