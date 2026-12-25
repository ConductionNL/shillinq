<?php

/**
 * US GAAP Rules
 *
 * The US GAAP predicates IfrsUsGaapChecks registers next to their IFRS
 * counterparts (ASC 210, 220, 230, 323, 740, 805, 842 and 848), each
 * `fn(array $object): bool`, true when the rule is satisfied. Moved out of
 * IfrsUsGaapChecks unchanged; that class still registers them under the
 * same rule ids and in the same order (phpmd TooManyMethods).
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
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Standards\Checks;

/**
 * The US GAAP rule predicates over a financial statement.
 *
 * @spec openspec/specs/bookkeeping-rule-engine/spec.md
 */
final class UsGaapRules {

	/**
	 * Rule asc230-three-categories holds.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	public static function asc230ThreeCategories(array $o): bool {
		return IfrsUsGaapConditions::cashFlowThreeCategories($o);

	}//end asc230ThreeCategories()

	/**
	 * ASC 740: deferred tax is classified non-current on a classified balance
	 * sheet, netted per tax-paying jurisdiction.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	public static function asc740DtaDtlNoncurrent(array $o): bool {
		return StatementFields::equalsField($o, 'deferredTaxClassification', 'noncurrent');

	}//end asc740DtaDtlNoncurrent()

	/**
	 * Rule asc805-measurement-period-one-year holds.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	public static function asc805MeasurementPeriodOneYear(array $o): bool {
		return IfrsInstrumentLeaseConditions::measurementPeriodWithinYear($o);

	}//end asc805MeasurementPeriodOneYear()

	/**
	 * Rule asc323-equity-method-significant-influence holds.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	public static function asc323EquityMethodSignificantInfluence(array $o): bool {
		return IfrsInstrumentLeaseConditions::significantInfluenceConsistent($o);

	}//end asc323EquityMethodSignificantInfluence()

	/**
	 * ASC 842: short-term-lease exemption (term <= 12 months, no reasonably
	 * certain purchase option) — internally consistent election.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	public static function asc842ShortTermExemption(array $o): bool {
		return IfrsInstrumentLeaseConditions::shortTermLeaseConsistent($o);

	}//end asc842ShortTermExemption()

	/**
	 * ASC 210: a classified balance sheet separates current from non-current
	 * assets and liabilities.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	public static function asc210ClassifiedBalanceSheet(array $o): bool {
		return IfrsUsGaapConditions::classifiedBalanceSheet($o);

	}//end asc210ClassifiedBalanceSheet()

	/**
	 * ASC 220: comprehensive income = net income + OCI, presented in a single
	 * or two-statement format.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	public static function asc220ComprehensiveIncome(array $o): bool {
		return IfrsUsGaapConditions::comprehensiveIncomeConsistent($o);

	}//end asc220ComprehensiveIncome()

	/**
	 * ASC 848: relief applies only to contracts modified on or before the
	 * 31 December 2024 sunset date.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	public static function asc848SunsetDate2024(array $o): bool {
		return IfrsUsGaapConditions::asc848BeforeSunset($o);

	}//end asc848SunsetDate2024()
}//end class
