<?php

/**
 * IFRS and US GAAP Conditions
 *
 * The conditions the IFRS and US GAAP rules evaluate on a financial
 * statement: complete component sets, annual periods, cash-flow categories,
 * foreign-exchange rates, current-tax classification, the classified
 * balance sheet, comprehensive income and the ASC 848 sunset. The instrument
 * and lease conditions are in IfrsInstrumentLeaseConditions. Moved out of
 * IfrsUsGaapChecks unchanged so that class keeps only its rules (phpmd
 * TooManyMethods).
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

use DateTimeImmutable;

/**
 * Evaluates the IFRS and US GAAP conditions on a financial statement.
 *
 * @spec openspec/specs/bookkeeping-rule-engine/spec.md
 */
final class IfrsUsGaapConditions {

	/**
	 * The list under $key contains every required code (case-insensitive).
	 *
	 * @param array<string, mixed> $o The object.
	 * @param string $key The list field name.
	 * @param array<int, string> $required The codes that must all be present.
	 *
	 * @return bool
	 */
	public static function componentsContainAll(array $o, string $key, array $required): bool {
		$list = ($o[$key] ?? null);
		if (is_array($list) === false || $list === []) {
			return false;
		}

		$have = [];
		foreach ($list as $c) {
			$have[strtolower(trim((string)$c))] = true;
		}

		foreach ($required as $code) {
			if (array_key_exists(strtolower($code), $have) === false) {
				return false;
			}
		}

		return true;
	}//end componentsContainAll()

	/**
	 * The reporting period spans about a financial year (>= 350 days end-to-start),
	 * supporting the at-least-annual frequency requirement.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	public static function periodSpansAnnual(array $o): bool {
		$start = CheckFields::date($o, 'reportingPeriodStart');
		$end = CheckFields::date($o, 'reportingPeriodEnd');
		if ($start === null || $end === null || $end <= $start) {
			return false;
		}

		$days = (int)(($end->getTimestamp() - $start->getTimestamp()) / 86400);
		return $days >= 350;
	}//end periodSpansAnnual()

	/**
	 * The cash-flow statement carries numeric operating, investing and financing
	 * activity totals (IAS 7.10 / ASC 230).
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	public static function cashFlowThreeCategories(array $o): bool {
		$cf = ($o['cashFlowStatement'] ?? null);
		if (is_array($cf) === false) {
			return false;
		}

		foreach (['operating', 'investing', 'financing'] as $key) {
			if (array_key_exists($key, $cf) === false || is_numeric($cf[$key]) === false) {
				return false;
			}
		}

		return true;
	}//end cashFlowThreeCategories()

	/**
	 * The foreign-currency initial measurement is internally consistent: the recorded
	 * amount equals the foreign amount times the spot rate (IAS 21.21), at cent
	 * precision.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	public static function fxInitialSpotConsistent(array $o): bool {
		$fx = ($o['fxInitialMeasurement'] ?? null);
		if (is_array($fx) === false) {
			return false;
		}

		foreach (['foreignAmount', 'spotRate', 'recordedAmount'] as $key) {
			if (is_numeric($fx[$key] ?? null) === false) {
				return false;
			}
		}

		$expected = ((float)$fx['foreignAmount'] * (float)$fx['spotRate']);
		return abs(round($expected, 2) - round((float)$fx['recordedAmount'], 2)) < 0.01;
	}//end fxInitialSpotConsistent()

	/**
	 * The rate-type field for a foreign-currency item class equals the required rate
	 * (monetary -> closing; non-monetary historical-cost -> historical), per IAS 21.23.
	 *
	 * @param array<string, mixed> $o The object.
	 * @param string $itemKind Item kind (`monetary` | `nonMonetaryHistorical`).
	 * @param string $rate Required rate type (`closing` | `historical`).
	 *
	 * @return bool
	 */
	public static function fxItemRate(array $o, string $itemKind, string $rate): bool {
		$field = 'nonMonetaryHistoricalRateType';
		if ($itemKind === 'monetary') {
			$field = 'monetaryItemRateType';
		}

		return StatementFields::equalsField($o, $field, $rate);
	}//end fxItemRate()

	/**
	 * The current-tax position is classified consistently with its sign: an unpaid
	 * current tax (> 0) is a liability; an overpayment (< 0) is an asset (IAS 12.12).
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	public static function currentTaxClassified(array $o): bool {
		$pos = ($o['currentTaxPosition'] ?? null);
		if (is_array($pos) === false
			|| is_numeric($pos['unpaidCurrentTax'] ?? null) === false
			|| trim((string)($pos['classification'] ?? '')) === ''
		) {
			return false;
		}

		$amount = (float)$pos['unpaidCurrentTax'];
		$class = strtolower(trim((string)$pos['classification']));
		if ($amount > 0.0) {
			return $class === 'liability';
		}

		if ($amount < 0.0) {
			return $class === 'asset';
		}

		return $class === 'liability' || $class === 'asset';
	}//end currentTaxClassified()

	/**
	 * The classified balance sheet separates current from non-current assets and
	 * liabilities, all numeric (ASC 210).
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	public static function classifiedBalanceSheet(array $o): bool {
		$cbs = ($o['classifiedBalanceSheet'] ?? null);
		if (is_array($cbs) === false) {
			return false;
		}

		foreach (['currentAssets', 'noncurrentAssets', 'currentLiabilities', 'noncurrentLiabilities'] as $key) {
			if (is_numeric($cbs[$key] ?? null) === false) {
				return false;
			}
		}

		return true;
	}//end classifiedBalanceSheet()

	/**
	 * Comprehensive income is internally consistent: net income plus OCI equals total
	 * comprehensive income (at cent precision) and the presentation format is single or
	 * two-statement (ASC 220).
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	public static function comprehensiveIncomeConsistent(array $o): bool {
		$ci = ($o['comprehensiveIncome'] ?? null);
		if (is_array($ci) === false) {
			return false;
		}

		foreach (['netIncome', 'otherComprehensiveIncome', 'totalComprehensiveIncome'] as $key) {
			if (is_numeric($ci[$key] ?? null) === false) {
				return false;
			}
		}

		$sum = ((float)$ci['netIncome'] + (float)$ci['otherComprehensiveIncome']);
		if (abs(round($sum, 2) - round((float)$ci['totalComprehensiveIncome'], 2)) >= 0.01) {
			return false;
		}

		$format = strtolower(trim((string)($ci['presentationFormat'] ?? '')));
		return in_array($format, ['single', 'two-statement', 'two_statement', 'twostatement'], true);
	}//end comprehensiveIncomeConsistent()

	/**
	 * The ASC 848 relief is only relied upon for a modification dated on or before the
	 * 31 December 2024 sunset date. Vacuously true when no ASC 848 modification date is
	 * modelled (the relief is not invoked).
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	public static function asc848BeforeSunset(array $o): bool {
		if (CheckFields::present($o, 'asc848ModificationDate') === false) {
			return true;
		}

		$date = CheckFields::date($o, 'asc848ModificationDate');
		if ($date === null) {
			return false;
		}

		$sunset = new DateTimeImmutable('2024-12-31');
		return $date <= $sunset;
	}//end asc848BeforeSunset()
}//end class
