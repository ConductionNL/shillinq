<?php

/**
 * Financial Statements Conditions
 *
 * The conditions the statutory financial-statement rules evaluate: the
 * jurisdiction and language, the declared size class and whether it is
 * consistent with the size thresholds, a stable regime, the audit duty, the
 * filing and preparation deadlines, and balanced FEC entries. Moved out of
 * FinancialStatementsChecks unchanged so that class keeps only its rules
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
 * Evaluates the statutory financial-statement conditions.
 *
 * @spec openspec/specs/bookkeeping-rule-engine/spec.md
 */
final class FinancialStatementsConditions {

	/**
	 * The statement's own jurisdiction is NOT $code (case-insensitive) — used to
	 * scope a national language/presentation rule out of a foreign entity's accounts.
	 *
	 * @param array<string, mixed> $o The object.
	 * @param string $code ISO 3166-1 alpha-2 jurisdiction code.
	 *
	 * @return bool
	 */
	public static function jurisdictionNot(array $o, string $code): bool {
		return CheckFields::present($o, 'jurisdiction') === true
			&& strcasecmp(trim((string)$o['jurisdiction']), $code) !== 0;

	}//end jurisdictionNot()

	/**
	 * The language code under 'language' is $lang (case-insensitive, two-letter).
	 *
	 * @param array<string, mixed> $o The object.
	 * @param string $lang ISO 639-1 code (e.g. 'nl', 'de').
	 *
	 * @return bool
	 */
	public static function langIs(array $o, string $lang): bool {
		return CheckFields::present($o, 'language') === true
			&& strcasecmp(substr(trim((string)$o['language']), 0, 2), $lang) === 0;

	}//end langIs()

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

	/**
	 * A size class is declared from the allowed set.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	public static function sizeClassDeclared(array $o): bool {
		return self::inEnum(o: $o, key: 'sizeClass', allowed: ['micro', 'small', 'medium', 'large']);
	}//end sizeClassDeclared()

	/**
	 * When the statement declares size class $class, its balanceTotal / turnover /
	 * employees do not exceed more than one of the $class thresholds (the statutory
	 * "not exceeding two of three" test). Vacuously true when a DIFFERENT class is
	 * declared (that other class's own rule governs it) or no metrics are modelled.
	 *
	 * @param array<string, mixed> $o The object.
	 * @param array<string, array<int, float>> $table The jurisdiction's threshold table.
	 * @param string $class The size class this rule governs.
	 *
	 * @return bool
	 */
	public static function sizeClassConsistent(array $o, array $table, string $class): bool {
		$declared = strtolower(trim((string)($o['sizeClass'] ?? '')));
		if ($declared !== $class) {
			return true;
		}

		if (array_key_exists($class, $table) === false) {
			return true;
		}

		[$balCap, $turnCap, $empCap] = $table[$class];

		$exceeded = 0;
		if (CheckFields::numericVal($o, 'balanceTotal') > $balCap) {
			$exceeded++;
		}

		if (CheckFields::numericVal($o, 'turnover') > $turnCap) {
			$exceeded++;
		}

		if (CheckFields::numericVal($o, 'employees') > $empCap) {
			$exceeded++;
		}

		return $exceeded <= 1;
	}//end sizeClassConsistent()

	/**
	 * The declared size regime is stable: it equals the prior-year size class, or the
	 * prior-year class is not modelled (a change requires two consecutive balance
	 * dates under BW 2:398 / HGB 267(4)).
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	public static function regimeStable(array $o): bool {
		if (CheckFields::present($o, 'sizeClassPriorYear') === false) {
			return true;
		}

		return CheckFields::present($o, 'sizeClass') === true
			&& strcasecmp(trim((string)$o['sizeClass']), trim((string)$o['sizeClassPriorYear'])) === 0;

	}//end regimeStable()

	/**
	 * The audit duty is met: a non-small entity (medium/large) is audited; a
	 * micro/small entity needs no audit. Requires a declared size class.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	public static function auditDutyWith(array $o): bool {
		if (self::sizeClassDeclared(o: $o) === false) {
			return false;
		}

		$class = strtolower(trim((string)$o['sizeClass']));
		if ($class === 'medium' || $class === 'large') {
			return CheckFields::isTrue($o, 'audited');
		}

		return true;
	}//end auditDutyWith()

	/**
	 * The FR statutory-auditor (CAC) requirement is internally consistent: when two of
	 * the thresholds (balance 5M / turnover 10M / 50 employees) are exceeded the
	 * statement is audited; otherwise no requirement. Requires the size metrics.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	public static function frAuditConsistent(array $o): bool {
		if (CheckFields::present($o, 'balanceTotal') === false || CheckFields::present($o, 'turnover') === false
			|| CheckFields::present($o, 'employees') === false
		) {
			return false;
		}

		$exceeded = 0;
		if (CheckFields::numericVal($o, 'balanceTotal') > 5000000.0) {
			$exceeded++;
		}

		if (CheckFields::numericVal($o, 'turnover') > 10000000.0) {
			$exceeded++;
		}

		if (CheckFields::numericVal($o, 'employees') > 50.0) {
			$exceeded++;
		}

		if ($exceeded >= 2) {
			return CheckFields::isTrue($o, 'audited');
		}

		return true;
	}//end frAuditConsistent()

	/**
	 * The accounts were filed within $months months of the reporting period end, and
	 * the filing date is on/after the period end.
	 *
	 * @param array<string, mixed> $o The object.
	 * @param int $months The maximum filing window in months.
	 *
	 * @return bool
	 */
	public static function filedWithin(array $o, int $months): bool {
		$end = CheckFields::date($o, 'reportingPeriodEnd');
		$filed = CheckFields::date($o, 'filedDate');
		if ($end === null || $filed === null) {
			return false;
		}

		$deadline = (clone $end)->modify('+' . $months . ' months');
		return $filed >= $end && $filed <= $deadline;
	}//end filedWithin()

	/**
	 * The accounts were filed on/after adoption and within $months months of it.
	 *
	 * @param array<string, mixed> $o The object.
	 * @param int $months The maximum window after adoption, in months.
	 *
	 * @return bool
	 */
	public static function filedAfterAdoptionWithin(array $o, int $months): bool {
		$adopted = CheckFields::date($o, 'adoptionDate');
		$filed = CheckFields::date($o, 'filedDate');
		if ($adopted === null || $filed === null) {
			return false;
		}

		$deadline = (clone $adopted)->modify('+' . $months . ' months');
		return $filed >= $adopted && $filed <= $deadline;
	}//end filedAfterAdoptionWithin()

	/**
	 * The accounts were prepared within $months months of the reporting period end,
	 * and the preparation date is on/after the period end.
	 *
	 * @param array<string, mixed> $o The object.
	 * @param int $months The maximum preparation window in months.
	 *
	 * @return bool
	 */
	public static function preparedWithin(array $o, int $months): bool {
		$end = CheckFields::date($o, 'reportingPeriodEnd');
		$prepared = CheckFields::date($o, 'preparedDate');
		if ($end === null || $prepared === null) {
			return false;
		}

		$deadline = (clone $end)->modify('+' . $months . ' months');
		return $prepared >= $end && $prepared <= $deadline;
	}//end preparedWithin()

	/**
	 * Every modelled FEC entry is balanced: total debit equals total credit at cent
	 * precision. Requires at least one entry.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	public static function fecBalanced(array $o): bool {
		$entries = ($o['fecEntries'] ?? null);
		if (is_array($entries) === false || $entries === []) {
			return false;
		}

		foreach ($entries as $entry) {
			if (is_array($entry) === false) {
				return false;
			}

			$debit = (float)($entry['debit'] ?? 0);
			$credit = (float)($entry['credit'] ?? 0);
			if (abs(round($debit, 2) - round($credit, 2)) >= 0.005) {
				return false;
			}
		}

		return true;
	}//end fecBalanced()
}//end class
