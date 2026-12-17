<?php

/**
 * Tail Check Values
 *
 * The value helpers the VAT / BBV / ledger tail checks judge a field by:
 * truthiness, a numeric value being present, money equal at cent precision,
 * normalised codes and country prefixes, and the VIES shape of a VAT
 * identifier. Moved out of VatBbvLedgerTailChecks unchanged so that class keeps
 * only its rules (phpmd TooManyMethods).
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
 * Reads and compares one value for the VAT / BBV / ledger tail checks.
 *
 * @spec openspec/specs/bookkeeping-rule-engine/spec.md
 */
final class TailCheckValues {
	/**
	 * EU VAT identifier country prefixes (incl. Greece's 'EL' and 'XI').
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
		'GR',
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
		'XI',
	];

	/**
	 * A truthy boolean flag under $key (true / 'true' / 1 / '1' / 'yes').
	 *
	 * @param array<string, mixed> $o The object.
	 * @param string $key The field name.
	 *
	 * @return bool
	 */
	public static function truthy(array $o, string $key): bool {
		return self::truthyValue(v: $o[$key] ?? null);
	}//end truthy()

	/**
	 * A value is truthy (true / 'true' / 1 / '1' / 'yes').
	 *
	 * @param mixed $v The value.
	 *
	 * @return bool
	 */
	public static function truthyValue($v): bool {
		if (is_bool($v) === true) {
			return $v;
		}

		return in_array(strtolower(trim((string)$v)), ['1', 'true', 'yes'], true);
	}//end truthyValue()

	/**
	 * A numeric value is present under $key.
	 *
	 * @param array<string, mixed> $o The object.
	 * @param string $key The field name.
	 *
	 * @return bool
	 */
	public static function numericPresent(array $o, string $key): bool {
		return array_key_exists($key, $o) === true && is_numeric($o[$key]) === true;
	}//end numericPresent()

	/**
	 * Two monetary values are equal at cent precision (< 0.5 cent apart).
	 *
	 * @param float $a First value.
	 * @param float $b Second value.
	 *
	 * @return bool
	 */
	public static function centsEqual(float $a, float $b): bool {
		return abs(round($a, 2) - round($b, 2)) < 0.005;
	}//end centsEqual()

	/**
	 * Normalise a code/label to a comparable form: lowercase, alphanumerics only
	 * (drops spaces, hyphens, accents-as-punctuation).
	 *
	 * @param string $value The raw value.
	 *
	 * @return string
	 */
	public static function normalise(string $value): string {
		return strtolower(preg_replace('/[^A-Za-z0-9]/', '', $value) ?? '');
	}//end normalise()

	/**
	 * Normalise an ISO 3166-1 alpha-2 country code (uppercase, first two letters).
	 *
	 * @param string $value The raw country value.
	 *
	 * @return string
	 */
	public static function country(string $value): string {
		return strtoupper(substr(preg_replace('/[^A-Za-z]/', '', $value) ?? '', 0, 2));
	}//end country()

	/**
	 * A VAT identifier is well-formed (VIES shape): an EU country prefix followed by
	 * at least two alphanumeric characters of the national body.
	 *
	 * @param string $vatId The VAT identifier.
	 *
	 * @return bool
	 */
	public static function vatIdShapeOk(string $vatId): bool {
		$clean = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $vatId) ?? '');
		if (strlen($clean) < 4) {
			return false;
		}

		if (in_array(substr($clean, 0, 2), self::VAT_PREFIXES, true) === false) {
			return false;
		}

		$body = substr($clean, 2);
		return strlen($body) >= 2 && ctype_alnum($body) === true;
	}//end vatIdShapeOk()
}//end class
