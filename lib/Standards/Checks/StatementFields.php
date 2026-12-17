<?php

/**
 * Statement Fields
 *
 * The field readers the financial-statement checks share: a field equal to a
 * value, a number, a number at a floor, a group of numeric keys and whether
 * it sums to a total, a non-empty list, and the 'not listed, or tagged' rule
 * for issuers on a regulated market. Moved out of NationalReportingTailChecks
 * unchanged so that class keeps only its rules (phpmd TooManyMethods).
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
 * Reads the fields of a financial statement for the statement checks.
 *
 * @spec openspec/specs/bookkeeping-rule-engine/spec.md
 */
final class StatementFields {

	/**
	 * The string value under $key equals $value (case-insensitive, trimmed).
	 *
	 * @param array<string, mixed> $o The object.
	 * @param string $key The field name.
	 * @param string $value The expected value.
	 *
	 * @return bool
	 */
	public static function equalsField(array $o, string $key, string $value): bool {
		return CheckFields::present($o, $key) === true
			&& strcasecmp(trim((string)$o[$key]), $value) === 0;

	}//end equalsField()

	/**
	 * The numeric value under $key (null when absent / non-numeric).
	 *
	 * @param array<string, mixed> $o The object.
	 * @param string $key The field name.
	 *
	 * @return float|null
	 */
	public static function num(array $o, string $key): ?float {
		if (is_numeric($o[$key] ?? null) === false) {
			return null;
		}

		return (float)$o[$key];
	}//end num()

	/**
	 * The numeric value under $key is present and at least $min.
	 *
	 * @param array<string, mixed> $o The object.
	 * @param string $key The field name.
	 * @param float $min The inclusive minimum.
	 *
	 * @return bool
	 */
	public static function numericAtLeast(array $o, string $key, float $min): bool {
		$val = self::num(o: $o, key: $key);
		return $val !== null && $val >= $min;
	}//end numericAtLeast()

	/**
	 * The nested object under $group carries every listed $keys as a numeric value.
	 *
	 * @param array<string, mixed> $o The object.
	 * @param string $group The nested-object field name.
	 * @param array<int, string> $keys The required numeric sub-keys.
	 *
	 * @return bool
	 */
	public static function numericKeys(array $o, string $group, array $keys): bool {
		$sub = ($o[$group] ?? null);
		if (is_array($sub) === false) {
			return false;
		}

		foreach ($keys as $key) {
			if (array_key_exists($key, $sub) === false || is_numeric($sub[$key]) === false) {
				return false;
			}
		}

		return true;
	}//end numericKeys()

	/**
	 * The sum of the $keys in the nested $group reconciles (at cent precision) to the
	 * value of $totalKey inside the nested $totalGroup. Requires both sides present.
	 *
	 * @param array<string, mixed> $o The object.
	 * @param string $group The breakdown nested-object field.
	 * @param array<int, string> $keys The sub-keys to sum.
	 * @param string $totalGroup The nested object holding the total.
	 * @param string $totalKey The total sub-key.
	 *
	 * @return bool
	 */
	public static function sumReconciles(array $o, string $group, array $keys, string $totalGroup, string $totalKey): bool {
		$sub = ($o[$group] ?? null);
		if (is_array($sub) === false) {
			return false;
		}

		$totals = ($o[$totalGroup] ?? null);
		if (is_array($totals) === false || is_numeric($totals[$totalKey] ?? null) === false) {
			return false;
		}

		$sum = 0.0;
		foreach ($keys as $key) {
			if (is_numeric($sub[$key] ?? null) === false) {
				return false;
			}

			$sum += (float)$sub[$key];
		}

		return abs(round($sum, 2) - round((float)$totals[$totalKey], 2)) < 0.005;
	}//end sumReconciles()

	/**
	 * The statement is not in ESEF scope (not listed), OR it satisfies $tagged.
	 * Requires the listed flag to be present so scope is decidable.
	 *
	 * @param array<string, mixed> $o The object.
	 * @param callable $tagged Predicate `fn(array $o): bool` for a listed issuer.
	 *
	 * @return bool
	 */
	public static function notListedOr(array $o, callable $tagged): bool {
		if (CheckFields::isBool($o, 'listedOnRegulatedMarket') === false) {
			return false;
		}

		if (CheckFields::isTrue($o, 'listedOnRegulatedMarket') === false) {
			return true;
		}

		return (bool)$tagged($o);
	}//end notListedOr()

	/**
	 * The nested list field under $key has at least one entry.
	 *
	 * @param array<string, mixed> $o The object.
	 * @param string $key The list field name.
	 *
	 * @return bool
	 */
	public static function hasEntries(array $o, string $key): bool {
		$entries = ($o[$key] ?? null);
		return is_array($entries) === true && $entries !== [];
	}//end hasEntries()

	/**
	 * The value under $key is one of $allowed (case-insensitive).
	 *
	 * @param array<string, mixed> $o The object.
	 * @param string $key The field name.
	 * @param array<int, string> $allowed Allowed values.
	 *
	 * @return bool
	 */
	public static function inEnum(array $o, string $key, array $allowed): bool {
		if (CheckFields::present($o, $key) === false) {
			return false;
		}

		$val = strtolower(trim((string)$o[$key]));
		foreach ($allowed as $a) {
			if (strtolower($a) === $val) {
				return true;
			}
		}

		return false;
	}//end inEnum()
}//end class
