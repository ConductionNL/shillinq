<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

/**
 * VAT check field readers
 *
 * The small field readers the VAT check providers (RemainingVatChecks,
 * RemainingVatReturnFilingChecks) share: presence, numeric and boolean-flag reads, date
 * validity and the EU VAT-identifier shape.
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
 * phpcs:disable CustomSniffs.Functions.NamedParameters, Generic.Files.LineLength, Squiz.Commenting.InlineComment, Squiz.PHP.DisallowInlineIf
 */

declare(strict_types=1);

namespace OCA\Shillinq\Standards\Support;

trait ReadsVatFields {

	/**
	 * A numeric (int/float/numeric-string) value is present under $key.
	 *
	 * @param array<string, mixed> $o The object.
	 * @param string $key The field name.
	 *
	 * @return bool
	 */
	private static function numericPresent(array $o, string $key): bool {
		return array_key_exists($key, $o) === true && is_numeric($o[$key]) === true;
	}//end numericPresent()

	/**
	 * The numeric value under $key as a float, or 0.0 when absent / non-numeric.
	 *
	 * @param array<string, mixed> $o The object.
	 * @param string $key The field name.
	 *
	 * @return float
	 */
	private static function numericOrZero(array $o, string $key): float {
		return self::numericPresent($o, $key) === true ? (float)$o[$key] : 0.0;
	}//end numericOrZero()

	/**
	 * The field is a truthy boolean flag (true / 'true' / 1 / '1').
	 *
	 * @param array<string, mixed> $o The object.
	 * @param string $key The field name.
	 *
	 * @return bool
	 */
	private static function truthy(array $o, string $key): bool {
		$v = ($o[$key] ?? null);
		if (is_bool($v) === true) {
			return $v;
		}

		return in_array(strtolower(trim((string)$v)), ['1', 'true', 'yes'], true);
	}//end truthy()

	/**
	 * The value under $key parses as a calendar date (Y-m-d or any strtotime form).
	 *
	 * @param array<string, mixed> $o The object.
	 * @param string $key The field name.
	 *
	 * @return bool
	 */
	private static function isDate(array $o, string $key): bool {
		return self::present($o, $key) === true && strtotime((string)$o[$key]) !== false;
	}//end isDate()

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

	/**
	 * A VAT identifier is well-formed (VIES shape): an EU country prefix (or 'EL'/'XI')
	 * followed by at least two alphanumeric characters of the national body.
	 *
	 * @param string $vatId The VAT identifier.
	 *
	 * @return bool
	 */
	private static function vatIdShapeOk(string $vatId): bool {
		return VatIdShape::isWellFormed($vatId);
	}//end vatIdShapeOk()
}//end trait
