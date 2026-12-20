<?php

/**
 * Public Sector Rows
 *
 * The readers the IPSAS and GASB checks share: the framework guard, list
 * membership, numbers and row lists of a statement, whether a lease is short
 * term, and the present value of an annuity. Moved out of
 * PublicSectorIpsasGasbChecks unchanged so that class keeps only its rules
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
 * Reads the fields and rows of a public-sector financial statement.
 *
 * @spec openspec/specs/bookkeeping-rule-engine/spec.md
 */
final class PublicSectorRows {

	/**
	 * The statement's framework is NOT $framework (case-insensitive) — used to scope a
	 * framework-specific rule out of a statement prepared under another framework.
	 *
	 * @param array<string, mixed> $o The object.
	 * @param string $framework The framework key to exclude (e.g. 'ipsas').
	 *
	 * @return bool
	 */
	public static function frameworkNot(array $o, string $framework): bool {
		return CheckFields::present($o, 'framework') === true
			&& strcasecmp(trim((string)$o['framework']), $framework) !== 0;

	}//end frameworkNot()

	/**
	 * The list field under $key contains $value (case-insensitive scalar membership).
	 *
	 * @param array<string, mixed> $o The object.
	 * @param string $key The list field name.
	 * @param string $value The value to find.
	 *
	 * @return bool
	 */
	public static function contains(array $o, string $key, string $value): bool {
		$list = ($o[$key] ?? null);
		if (is_array($list) === false) {
			return false;
		}

		foreach ($list as $item) {
			if (is_array($item) === false && strcasecmp(trim((string)$item), $value) === 0) {
				return true;
			}
		}

		return false;
	}//end contains()

	/**
	 * The list field under $key contains every value in $required (each present).
	 *
	 * @param array<string, mixed> $o The object.
	 * @param string $key The list field name.
	 * @param array<int, string> $required The values that must all be present.
	 *
	 * @return bool
	 */
	public static function hasAll(array $o, string $key, array $required): bool {
		foreach ($required as $value) {
			if (self::contains(o: $o, key: $key, value: $value) === false) {
				return false;
			}
		}

		return true;
	}//end hasAll()

	/**
	 * The numeric value under $key (0.0 when absent / non-numeric).
	 *
	 * @param array<string, mixed> $row The row.
	 * @param string $key The field name.
	 *
	 * @return float
	 */
	public static function num(array $row, string $key): float {
		if (is_numeric($row[$key] ?? null) === false) {
			return 0.0;
		}

		return (float)$row[$key];
	}//end num()

	/**
	 * A list field under $key is a non-empty list of row arrays; returns it (or null).
	 *
	 * @param array<string, mixed> $o The object.
	 * @param string $key The list field name.
	 *
	 * @return array<int, array<string, mixed>>|null
	 */
	public static function rows(array $o, string $key): ?array {
		$list = ($o[$key] ?? null);
		if (is_array($list) === false || $list === []) {
			return null;
		}

		foreach ($list as $row) {
			if (is_array($row) === false) {
				return null;
			}
		}

		return array_values($list);
	}//end rows()

	/**
	 * A lease/SBITA row is short-term: it carries a maximum possible term of 12 months or
	 * less, or is explicitly flagged short-term.
	 *
	 * @param array<string, mixed> $row The lease / SBITA row.
	 *
	 * @return bool
	 */
	public static function isShortTerm(array $row): bool {
		if (CheckFields::isTrue($row, 'shortTerm') === true) {
			return true;
		}

		return is_numeric($row['maxTermMonths'] ?? null) === true
			&& (float)$row['maxTermMonths'] <= 12.0;

	}//end isShortTerm()

	/**
	 * Present value of an ordinary annuity of $payment per period for $periods periods at
	 * the per-period rate $rate. Returns null when the inputs are not a usable annuity
	 * (non-positive payment or periods). A zero rate yields payment * periods.
	 *
	 * @param float $payment The level payment per period.
	 * @param float $rate The per-period discount rate (e.g. 0.05).
	 * @param int $periods The number of periods.
	 *
	 * @return float|null
	 */
	public static function presentValueAnnuity(float $payment, float $rate, int $periods): ?float {
		if ($payment <= 0.0 || $periods <= 0) {
			return null;
		}

		if ($rate === 0.0) {
			return $payment * $periods;
		}

		return $payment * ((1.0 - (1.0 / ((1.0 + $rate) ** $periods))) / $rate);
	}//end presentValueAnnuity()

	/**
	 * The rows of the list under $key that are not short-term, or null when the list is
	 * missing, empty or holds a non-array row (see rows()).
	 *
	 * @param array<string, mixed> $o The object.
	 * @param string $key The list field name.
	 *
	 * @return array<int, array<string, mixed>>|null
	 */
	public static function longTermRows(array $o, string $key): ?array {
		$rows = self::rows(o: $o, key: $key);
		if ($rows === null) {
			return null;
		}

		return array_values(array_filter($rows, static fn (array $row): bool => self::isShortTerm(row: $row) === false));
	}//end longTermRows()

	/**
	 * The row's liability under $liabilityKey equals the present value of its level annual
	 * payments discounted at its rate over its term, within one currency unit.
	 *
	 * @param array<string, mixed> $row The lease / SBITA row.
	 * @param string $liabilityKey The liability field.
	 *
	 * @return bool
	 */
	public static function liabilityAtPresentValue(array $row, string $liabilityKey): bool {
		$expected = self::presentValueAnnuity(
			payment: self::num(row: $row, key: 'annualPayment'),
			rate: self::num(row: $row, key: 'discountRate'),
			periods: (int)self::num(row: $row, key: 'termYears')
		);
		return $expected !== null && abs(self::num(row: $row, key: $liabilityKey) - $expected) <= 1.0;
	}//end liabilityAtPresentValue()
}//end class
