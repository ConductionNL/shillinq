<?php

/**
 * InvoicingExtraRules2 (rule predicates).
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
 * phpcs:disable CustomSniffs.Functions.NamedParameters, Generic.Files.LineLength
 */

declare(strict_types=1);

namespace OCA\Shillinq\Standards\Support;


/**
 * EN 16931 business rules (payment, party, delivery and breakdown rules) of InvoicingExtraChecks. The predicates here call the host class's private static field helpers through self::.
 *
 * @spec openspec/specs/bookkeeping-rule-engine/spec.md
 */
trait InvoicingExtraRules2 {
	/**
	 * Rule en16931-br-dec-16 holds.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function en16931BrDec16(array $o): bool {
		return self::maxDecimals($o['paidAmount'] ?? null, 2);

	}//end en16931BrDec16()

	/**
	 * Rule en16931-br-dec-17 holds.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function en16931BrDec17(array $o): bool {
		return self::maxDecimals($o['roundingAmount'] ?? null, 2);

	}//end en16931BrDec17()

	/**
	 * Rule en16931-br-dec-15 holds.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function en16931BrDec15(array $o): bool {
		return self::maxDecimals($o['taxAmountAccountingCurrency'] ?? null, 2);

	}//end en16931BrDec15()

	/**
	 * BR-CO-16: amount due = total with VAT - paid + rounding (checked only when stated).
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function en16931BrCo16(array $o): bool {
		return (self::present($o, 'amountDue') === false
			|| self::centsEqual(
			(float)$o['amountDue'],
			(((float)($o['grossAmount'] ?? 0)) - ((float)($o['paidAmount'] ?? 0)) + ((float)($o['roundingAmount'] ?? 0)))
			));

	}//end en16931BrCo16()

	/**
	 * BR-53: if a VAT accounting currency code is present, the VAT amount in that currency must be stated.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function en16931Br53(array $o): bool {
		return (self::present($o, 'taxCurrencyCode') === false
			|| self::numericPresent($o, 'taxAmountAccountingCurrency'));

	}//end en16931Br53()

	/**
	 * A payment means type code is required once any payment-instruction field is given.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function en16931Br49(array $o): bool {
		return (self::hasPaymentInstruction($o) === false
			|| self::present($o, 'paymentMeansTypeCode'));

	}//end en16931Br49()

	/**
	 * Rule en16931-br-cl-16 holds.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function en16931BrCl16(array $o): bool {
		return (self::present($o, 'paymentMeansTypeCode') === false
			|| in_array((string)$o['paymentMeansTypeCode'], self::PAYMENT_MEANS_CODES, true));

	}//end en16931BrCl16()

	/**
	 * Rule en16931-br-50 holds.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function en16931Br50(array $o): bool {
		return self::creditTransferAccountPresent($o);

	}//end en16931Br50()

	/**
	 * Rule en16931-br-61 holds.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function en16931Br61(array $o): bool {
		return self::creditTransferAccountPresent($o);

	}//end en16931Br61()

	/**
	 * Rule en16931-br-62 holds.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function en16931Br62(array $o): bool {
		return self::endpointSchemePresent($o, 'sellerElectronicAddress', 'sellerElectronicAddressScheme');

	}//end en16931Br62()

	/**
	 * Rule en16931-br-63 holds.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function en16931Br63(array $o): bool {
		return self::endpointSchemePresent($o, 'buyerElectronicAddress', 'buyerElectronicAddressScheme');

	}//end en16931Br63()

	/**
	 * Rule en16931-br-52 holds.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function en16931Br52(array $o): bool {
		return self::allItemsPresent($o, 'supportingDocuments', 'reference');

	}//end en16931Br52()

	/**
	 * Rule en16931-br-55 holds.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function en16931Br55(array $o): bool {
		return self::allItemsPresent($o, 'precedingInvoiceReferences', 'reference');

	}//end en16931Br55()

	/**
	 * Rule en16931-br-54 holds.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function en16931Br54(array $o): bool {
		return self::allLineItemAttributesNamed($o);

	}//end en16931Br54()

	/**
	 * When a tax representative is present (name/address/VAT id any one set),
	 * the representative's name, address, country code and VAT id are required.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function en16931Br18(array $o): bool {
		return (self::hasTaxRepresentative($o) === false
			|| self::present($o, 'sellerTaxRepName'));

	}//end en16931Br18()

	/**
	 * Rule en16931-br-19 holds.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function en16931Br19(array $o): bool {
		return (self::hasTaxRepresentative($o) === false
			|| self::present($o, 'sellerTaxRepAddress'));

	}//end en16931Br19()

	/**
	 * Rule en16931-br-20 holds.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function en16931Br20(array $o): bool {
		return (self::hasTaxRepresentative($o) === false
			|| self::present($o, 'sellerTaxRepCountryCode'));

	}//end en16931Br20()
}
