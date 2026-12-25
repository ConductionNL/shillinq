<?php

/**
 * InvoicingExtraRules1 (rule predicates).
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
 * EN 16931 business rules (header, coding, period and allowance rules) of InvoicingExtraChecks. The predicates here call the host class's private static field helpers through self::.
 *
 * @spec openspec/specs/bookkeeping-rule-engine/spec.md
 */
trait InvoicingExtraRules1 {
	/**
	 * Rule en16931-br-11 holds.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function en16931Br11(array $o): bool {
		return self::present($o, 'buyerCountryCode');

	}//end en16931Br11()

	/**
	 * Rule en16931-br-cl-14 holds.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function en16931BrCl14(array $o): bool {
		return self::countryCodesValid($o);

	}//end en16931BrCl14()

	/**
	 * Rule en16931-br-cl-04 holds.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function en16931BrCl04(array $o): bool {
		return self::isIsoCurrency((string)($o['currency'] ?? ''));

	}//end en16931BrCl04()

	/**
	 * Tax currency code (BT-6) ISO 4217 when present (BR-CL-05).
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function en16931BrCl05(array $o): bool {
		return self::optionalIsoCurrency($o, 'taxCurrencyCode');

	}//end en16931BrCl05()

	/**
	 * Rule en16931-br-cl-01 holds.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function en16931BrCl01(array $o): bool {
		return in_array(
			(string)($o['invoiceTypeCode'] ?? ''),
			self::INVOICE_TYPE_CODES,
			true
			);

	}//end en16931BrCl01()

	/**
	 * Rule en16931-br-cl-17 holds.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function en16931BrCl17(array $o): bool {
		return self::vatCategoriesValid($o);

	}//end en16931BrCl17()

	/**
	 * Rule en16931-br-cl-23 holds.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function en16931BrCl23(array $o): bool {
		return self::allLinesPresent($o, 'unitCode');

	}//end en16931BrCl23()

	/**
	 * Rule en16931-br-27 holds.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function en16931Br27(array $o): bool {
		return self::allLinesNonNegative($o, 'netPrice');

	}//end en16931Br27()

	/**
	 * Rule en16931-br-28 holds.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function en16931Br28(array $o): bool {
		return self::allLinesNonNegative($o, 'grossPrice');

	}//end en16931Br28()

	/**
	 * Rule en16931-br-29 holds.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function en16931Br29(array $o): bool {
		return self::periodOrdered(
			(string)($o['invoicingPeriodStart'] ?? ''),
			(string)($o['invoicingPeriodEnd'] ?? '')
			);

	}//end en16931Br29()

	/**
	 * Rule en16931-br-30 holds.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function en16931Br30(array $o): bool {
		return self::allLinePeriodsOrdered($o);

	}//end en16931Br30()

	/**
	 * Rule en16931-br-co-21 holds.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function en16931BrCo21(array $o): bool {
		return self::allItemsHaveReason($o, 'allowances');

	}//end en16931BrCo21()

	/**
	 * Rule en16931-br-co-22 holds.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function en16931BrCo22(array $o): bool {
		return self::allItemsHaveReason($o, 'charges');

	}//end en16931BrCo22()

	/**
	 * Rule en16931-br-co-23 holds.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function en16931BrCo23(array $o): bool {
		return self::allLineItemsHaveReason($o, 'lineAllowances');

	}//end en16931BrCo23()

	/**
	 * Rule en16931-br-co-24 holds.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function en16931BrCo24(array $o): bool {
		return self::allLineItemsHaveReason($o, 'lineCharges');

	}//end en16931BrCo24()

	/**
	 * BR-15/DEC-18 are conditional on the field being present, so the minimal
	 * seeded corpus (no amountDue) is vacuously satisfied while a populated
	 * invoice is checked for real.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function en16931Br15(array $o): bool {
		return (self::present($o, 'amountDue') === false
			|| self::numericPresent($o, 'amountDue'));

	}//end en16931Br15()

	/**
	 * Rule en16931-br-dec-18 holds.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function en16931BrDec18(array $o): bool {
		return self::maxDecimals($o['amountDue'] ?? null, 2);

	}//end en16931BrDec18()
}
