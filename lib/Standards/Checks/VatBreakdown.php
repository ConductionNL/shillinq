<?php

/**
 * VAT Breakdown
 *
 * The readers the VAT Directive checks judge an invoice's VAT breakdown by:
 * the breakdown groups and lines, their categories, the stated taxable
 * amounts and how they reconcile, and the standard and reduced rates.
 * Moved out of VatChecks unchanged so that class keeps only its rules
 * (phpmd TooManyMethods).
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
 * Reads an invoice's VAT breakdown for the VAT Directive checks.
 *
 * @spec openspec/specs/bookkeeping-rule-engine/spec.md
 */
final class VatBreakdown {
	/**
	 * The modeled VAT breakdown groups (BG-23) as a list of arrays.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function breakdown(array $o): array {
		$rows = ($o['vatBreakdown'] ?? null);
		if (is_array($rows) === false) {
			return [];
		}

		return array_values(array_filter($rows, static fn ($r): bool => is_array($r) === true));
	}//end breakdown()

	/**
	 * The modeled invoice lines (BG-25) as a list of arrays.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function lines(array $o): array {
		$rows = ($o['invoiceLines'] ?? null);
		if (is_array($rows) === false) {
			return [];
		}

		return array_values(array_filter($rows, static fn ($r): bool => is_array($r) === true));
	}//end lines()

	/**
	 * Whether any breakdown group OR invoice line carries VAT category $category.
	 *
	 * @param array<string, mixed> $o The object.
	 * @param string $category UNTDID 5305 category code (e.g. 'AE', 'K', 'G').
	 *
	 * @return bool
	 */
	public static function anyCategory(array $o, string $category): bool {
		foreach (self::breakdown(o: $o) as $b) {
			if ((string)($b['category'] ?? '') === $category) {
				return true;
			}
		}

		foreach (self::lines(o: $o) as $l) {
			if ((string)($l['vatCategory'] ?? '') === $category) {
				return true;
			}
		}

		return false;
	}//end anyCategory()

	/**
	 * Every breakdown group of $category is untaxed: zero tax amount and a zero or
	 * absent rate (exemption / zero-rated families carry no positive VAT).
	 *
	 * @param array<string, mixed> $o The object.
	 * @param string $category The category code.
	 *
	 * @return bool
	 */
	public static function categoryUntaxed(array $o, string $category): bool {
		foreach (self::breakdown(o: $o) as $b) {
			if ((string)($b['category'] ?? '') !== $category) {
				continue;
			}

			if (abs((float)($b['taxAmount'] ?? 0)) >= 0.005) {
				return false;
			}

			if (array_key_exists('rate', $b) === true && abs((float)$b['rate']) >= 0.0005) {
				return false;
			}
		}

		return true;
	}//end categoryUntaxed()

	/**
	 * The taxable (net) amount is stated as a non-negative number.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	public static function taxableAmountStated(array $o): bool {
		return TailCheckValues::numericPresent($o, 'netAmount') && (float)($o['netAmount'] ?? 0) >= 0;
	}//end taxableAmountStated()

	/**
	 * The sum of breakdown taxable amounts equals the document line net total within a
	 * one-cent tolerance (art. 78 — the base includes the full line consideration).
	 * Vacuously true when no breakdown is modeled.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	public static function breakdownTaxableReconciles(array $o): bool {
		$breakdown = self::breakdown(o: $o);
		if ($breakdown === []) {
			return true;
		}

		$sum = self::sumOf(breakdown: $breakdown, field: 'taxableAmount');

		$target = (float)($o['netAmount'] ?? 0);
		if (array_key_exists('lineNetTotal', $o) === true) {
			$target = (float)$o['lineNetTotal'];
		}

		return TailCheckValues::centsEqual($sum, $target);
	}//end breakdownTaxableReconciles()

	/**
	 * The net (taxable) amount equals the line net total minus document allowances plus
	 * document charges (art. 79 — early-payment/discount reductions excluded from base).
	 * Vacuously true when no line net total is modeled.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	public static function baseNetOfAllowances(array $o): bool {
		if (array_key_exists('lineNetTotal', $o) === false) {
			return true;
		}

		$expected = (float)$o['lineNetTotal'] - (float)($o['allowancesTotal'] ?? 0) + (float)($o['chargesTotal'] ?? 0);

		return TailCheckValues::centsEqual($expected, (float)($o['netAmount'] ?? 0));
	}//end baseNetOfAllowances()

	/**
	 * Every rated breakdown group (Standard 'S' or Group 'G' export carries 0, but any
	 * non-exempt group) states a numeric rate. Specifically: each 'S' group must carry a
	 * numeric rate (art. 93 — the applicable rate is stated).
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	public static function ratedGroupsHaveRate(array $o): bool {
		foreach (self::breakdown(o: $o) as $b) {
			if ((string)($b['category'] ?? '') !== 'S') {
				continue;
			}

			if (array_key_exists('rate', $b) === false || is_numeric($b['rate']) === false) {
				return false;
			}
		}

		return true;
	}//end ratedGroupsHaveRate()

	/**
	 * The distinct positive Standard-rated ('S') rates at or above the 15 % floor
	 * number at most one (art. 96 — a single standard rate per supply on the
	 * invoice). EN 16931 codes a reduced rate as 'S' too (BT-151 has no reduced
	 * category), so an 'S' rate below the floor is a reduced rate, which art. 98
	 * judges, not a second standard rate: 21 % and 9 % lines on one invoice pass.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/bookkeeping-rule-engine/spec.md
	 */
	public static function singleStandardRate(array $o): bool {
		$rates = [];
		foreach (self::standardCategoryRates(o: $o) as $rate) {
			if (($rate + 0.0005) >= 15.0) {
				$rates[(string)round($rate, 2)] = true;
			}
		}

		return count($rates) <= 1;
	}//end singleStandardRate()

	/**
	 * The standard rate is at least $min percent (art. 97 — the standard rate
	 * shall not be lower than 15 %). The standard rate is the highest positive
	 * 'S' rate once the invoice carries more than one distinct positive rate;
	 * a lone rate may be a reduced one (EN 16931 codes both as 'S'), which
	 * art. 98 judges instead.
	 *
	 * @param array<string, mixed> $o   The object.
	 * @param float                $min Minimum standard rate in percent.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/bookkeeping-rule-engine/spec.md
	 */
	public static function standardRateAtLeast(array $o, float $min): bool {
		$standard = self::standardCategoryRates(o: $o);
		if ($standard === []) {
			return true;
		}

		$distinct = [];
		foreach (self::breakdown(o: $o) as $b) {
			$rate = (float)($b['rate'] ?? 0);
			if ($rate > 0) {
				$distinct[(string)round($rate, 2)] = true;
			}
		}

		if (count($distinct) <= 1) {
			return true;
		}

		return (max($standard) + 0.0005) >= $min;
	}//end standardRateAtLeast()

	/**
	 * The positive rates of the Standard-rated ('S') breakdown groups.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return list<float>
	 *
	 * @spec openspec/specs/bookkeeping-rule-engine/spec.md
	 */
	public static function standardCategoryRates(array $o): array {
		$rates = [];
		foreach (self::breakdown(o: $o) as $b) {
			$rate = (float)($b['rate'] ?? 0);
			if ((string)($b['category'] ?? '') === 'S' && $rate > 0) {
				$rates[] = $rate;
			}
		}

		return $rates;
	}//end standardCategoryRates()

	/**
	 * Every positive rate that is below the 15 % standard floor (i.e. a reduced rate) is
	 * at least $min percent (art. 98 — reduced rates not lower than 5 %).
	 *
	 * @param array<string, mixed> $o The object.
	 * @param float $min Minimum reduced rate in percent.
	 *
	 * @return bool
	 */
	public static function reducedRateAtLeast(array $o, float $min): bool {
		foreach (self::breakdown(o: $o) as $b) {
			$rate = (float)($b['rate'] ?? 0);
			if ($rate > 0 && ($rate + 0.0005) < 15.0 && ($rate + 0.0005) < $min) {
				return false;
			}
		}

		return true;
	}//end reducedRateAtLeast()

	/**
	 * The header VAT amount reconciles to the sum of the per-category breakdown tax
	 * amounts within a one-cent rounding tolerance. Vacuously true with no breakdown.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	public static function vatRoundsToBreakdown(array $o): bool {
		$breakdown = self::breakdown(o: $o);
		if ($breakdown === []) {
			return true;
		}

		$sum = self::sumOf(breakdown: $breakdown, field: 'taxAmount');

		return TailCheckValues::centsEqual($sum, (float)($o['vatAmount'] ?? 0));
	}//end vatRoundsToBreakdown()

	/**
	 * The sum of one numeric field over the breakdown rows (absent counts as 0).
	 *
	 * @param array<int, array<string, mixed>> $breakdown The breakdown rows.
	 * @param string $field The amount field.
	 *
	 * @return float
	 */
	private static function sumOf(array $breakdown, string $field): float {
		return array_sum(array_map(static fn (array $b): float => (float)($b[$field] ?? 0), $breakdown));
	}//end sumOf()
}//end class
