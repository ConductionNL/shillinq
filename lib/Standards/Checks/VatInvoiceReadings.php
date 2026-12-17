<?php

/**
 * VAT Invoice Readings
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The field readers the VatChecks predicates judge an ARInvoice / APTransaction by:
 * whether a field is filled, the VAT breakdown and invoice lines, rate and category
 * lookups, and the VAT-identifier shape. Moved out of VatChecks so that class keeps
 * only the rule registry and the predicates; behaviour is unchanged.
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
 * Reads VAT facts from a checked object.
 *
 * @spec openspec/specs/bookkeeping-rule-engine/spec.md
 */
final class VatInvoiceReadings {
	/**
	 * ISO 3166-1 alpha-2 country prefixes accepted in an EU VAT identifier, plus the
	 * 'EL' alias Greece uses for VAT (instead of 'GR'). Used to validate VAT-id shape.
	 *
	 * @var array<int, string>
	 */
	private const VAT_PREFIXES = [
		'AT',
		'BE',
		'BG',
		'CY',
		'CZ',
		'DE',
		'DK',
		'EE',
		'EL',
		'ES',
		'FI',
		'FR',
		'HR',
		'HU',
		'IE',
		'IT',
		'LT',
		'LU',
		'LV',
		'MT',
		'NL',
		'PL',
		'PT',
		'RO',
		'SE',
		'SI',
		'SK',
		'GR',
		'XI',
	];

	/**
	 * A numeric (int/float/numeric-string) value is present under $key.
	 *
	 * @param array<string, mixed> $o The object.
	 * @param string $key The field name.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/bookkeeping-rule-engine/spec.md
	 */
	public static function numericPresent(array $o, string $key): bool {
		return array_key_exists($key, $o) === true && is_numeric($o[$key]) === true;
	}//end numericPresent()

	/**
	 * The invoice's free-text VAT note contains $needle (case-insensitive).
	 *
	 * @param array<string, mixed> $o The object.
	 * @param string $needle The phrase to look for.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/bookkeeping-rule-engine/spec.md
	 */
	public static function noteContains(array $o, string $needle): bool {
		$note = strtolower((string)($o['vatNote'] ?? ''));
		return $note !== '' && str_contains($note, strtolower($needle));
	}//end noteContains()

	/**
	 * The modeled VAT breakdown groups (BG-23) as a list of arrays.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function breakdown(array $o): array {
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
	private static function lines(array $o): array {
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
	 *
	 * @spec openspec/specs/bookkeeping-rule-engine/spec.md
	 */
	public static function anyCategory(array $o, string $category): bool {
		foreach (self::breakdown($o) as $b) {
			if ((string)($b['category'] ?? '') === $category) {
				return true;
			}
		}

		foreach (self::lines($o) as $l) {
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
	 *
	 * @spec openspec/specs/bookkeeping-rule-engine/spec.md
	 */
	public static function categoryUntaxed(array $o, string $category): bool {
		foreach (self::breakdown($o) as $b) {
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
	 *
	 * @spec openspec/specs/bookkeeping-rule-engine/spec.md
	 */
	public static function taxableAmountStated(array $o): bool {
		return self::numericPresent($o, 'netAmount') && (float)($o['netAmount'] ?? 0) >= 0;
	}//end taxableAmountStated()

	/**
	 * The sum of breakdown taxable amounts equals the document line net total within a
	 * one-cent tolerance (art. 78 — the base includes the full line consideration).
	 * Vacuously true when no breakdown is modeled.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/bookkeeping-rule-engine/spec.md
	 */
	public static function breakdownTaxableReconciles(array $o): bool {
		$breakdown = self::breakdown($o);
		if ($breakdown === []) {
			return true;
		}

		$sum = 0.0;
		foreach ($breakdown as $b) {
			$sum += (float)($b['taxableAmount'] ?? 0);
		}

		$target = array_key_exists('lineNetTotal', $o) === true ? (float)$o['lineNetTotal'] : (float)($o['netAmount'] ?? 0);

		return self::centsEqual($sum, $target);
	}//end breakdownTaxableReconciles()

	/**
	 * The net (taxable) amount equals the line net total minus document allowances plus
	 * document charges (art. 79 — early-payment/discount reductions excluded from base).
	 * Vacuously true when no line net total is modeled.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/bookkeeping-rule-engine/spec.md
	 */
	public static function baseNetOfAllowances(array $o): bool {
		if (array_key_exists('lineNetTotal', $o) === false) {
			return true;
		}

		$expected = (float)$o['lineNetTotal'] - (float)($o['allowancesTotal'] ?? 0) + (float)($o['chargesTotal'] ?? 0);

		return self::centsEqual($expected, (float)($o['netAmount'] ?? 0));
	}//end baseNetOfAllowances()

	/**
	 * Every rated breakdown group (Standard 'S' or Group 'G' export carries 0, but any
	 * non-exempt group) states a numeric rate. Specifically: each 'S' group must carry a
	 * numeric rate (art. 93 — the applicable rate is stated).
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/bookkeeping-rule-engine/spec.md
	 */
	public static function ratedGroupsHaveRate(array $o): bool {
		foreach (self::breakdown($o) as $b) {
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
		foreach (self::breakdown($o) as $b) {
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
	private static function standardCategoryRates(array $o): array {
		$rates = [];
		foreach (self::breakdown($o) as $b) {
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
	 *
	 * @spec openspec/specs/bookkeeping-rule-engine/spec.md
	 */
	public static function reducedRateAtLeast(array $o, float $min): bool {
		foreach (self::breakdown($o) as $b) {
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
	 *
	 * @spec openspec/specs/bookkeeping-rule-engine/spec.md
	 */
	public static function vatRoundsToBreakdown(array $o): bool {
		$breakdown = self::breakdown($o);
		if ($breakdown === []) {
			return true;
		}

		$sum = 0.0;
		foreach ($breakdown as $b) {
			$sum += (float)($b['taxAmount'] ?? 0);
		}

		return self::centsEqual($sum, (float)($o['vatAmount'] ?? 0));
	}//end vatRoundsToBreakdown()

	/**
	 * A VAT identifier is well-formed (VIES shape): an EU country prefix (or 'EL'/'XI')
	 * followed by at least two alphanumeric characters of the national body.
	 *
	 * @param string $vatId The VAT identifier.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/bookkeeping-rule-engine/spec.md
	 */
	public static function vatIdShapeOk(string $vatId): bool {
		$clean = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $vatId) ?? '');
		if (strlen($clean) < 4) {
			return false;
		}

		$prefix = substr($clean, 0, 2);
		if (in_array($prefix, self::VAT_PREFIXES, true) === false) {
			return false;
		}

		$body = substr($clean, 2);
		return strlen($body) >= 2 && ctype_alnum($body) === true;
	}//end vatIdShapeOk()

	/**
	 * The buyer VAT id's country prefix differs from the seller's country / VAT-id
	 * prefix (art. 138 — customer identified in a different Member State than departure).
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/bookkeeping-rule-engine/spec.md
	 */
	public static function differentMemberState(array $o): bool {
		$buyer = strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', (string)($o['buyerVatId'] ?? '')) ?? '', 0, 2));
		if ($buyer === '') {
			return false;
		}

		$sellerCountry = strtoupper((string)($o['sellerCountryCode'] ?? ''));
		if ($sellerCountry === '') {
			$sellerCountry = strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', (string)($o['sellerVatId'] ?? '')) ?? '', 0, 2));
		}

		return $sellerCountry !== '' && $buyer !== $sellerCountry;
	}//end differentMemberState()

	/**
	 * Two monetary values are equal at cent precision (≤ 0.5 cent apart).
	 *
	 * @param float $a First value.
	 * @param float $b Second value.
	 *
	 * @return bool
	 */
	private static function centsEqual(float $a, float $b): bool {
		return abs(round($a, 2) - round($b, 2)) < 0.005;
	}//end centsEqual()
}//end class
