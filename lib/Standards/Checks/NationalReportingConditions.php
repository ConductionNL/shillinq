<?php

/**
 * National Reporting Conditions
 *
 * The conditions the Dutch, German, French and ESEF reporting rules evaluate
 * on a financial statement: debt maturity, the development legal reserve,
 * intangible lives, the SBR filing, the abridged layouts and P&L methods the
 * size class allows, confidentiality, the FEC field structure and taxonomy
 * extensions. Moved out of NationalReportingTailChecks unchanged so that
 * class keeps only its rules (phpmd TooManyMethods).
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
 * Evaluates the national reporting conditions on a financial statement.
 *
 * @spec openspec/specs/bookkeeping-rule-engine/spec.md
 */
final class NationalReportingConditions {

	/**
	 * The debt-maturity disclosure is valid: the short-term + long-term portions
	 * reconcile to the balance-sheet liabilities total, and the over-five-years
	 * portion is a non-negative subset of the long-term (over-one-year) portion.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	public static function debtsMaturityValid(array $o): bool {
		$m = ($o['liabilitiesMaturity'] ?? null);
		if (is_array($m) === false) {
			return false;
		}

		$short = StatementFields::num($m, 'shortTerm');
		$long = StatementFields::num($m, 'longTerm');
		$over5 = StatementFields::num($m, 'overFiveYears');
		if ($short === null || $long === null || $over5 === null || $over5 < 0.0 || $over5 > $long) {
			return false;
		}

		$liabilities = self::balanceLiabilities(o: $o);
		return $liabilities !== null && abs(round(($short + $long), 2) - round($liabilities, 2)) < 0.005;
	}//end debtsMaturityValid()

	/**
	 * The balance-sheet liabilities total, or null when it is absent or not numeric.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return float|null
	 */
	private static function balanceLiabilities(array $o): float|null {
		$bs = ($o['balanceSheet'] ?? null);
		if (is_array($bs) === false || is_numeric($bs['liabilities'] ?? null) === false) {
			return null;
		}

		return (float)$bs['liabilities'];
	}//end balanceLiabilities()

	/**
	 * The RJ 210 development legal reserve is valid: when development costs are
	 * capitalised (> 0) a legal reserve at least equal to that unamortised amount is
	 * maintained; when none are capitalised the rule is vacuously satisfied.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	public static function developmentLegalReserveValid(array $o): bool {
		$capitalised = StatementFields::num($o, 'capitalisedDevelopmentCosts');
		if ($capitalised === null) {
			return false;
		}

		if ($capitalised <= 0.0) {
			return true;
		}

		$reserve = StatementFields::num($o, 'developmentLegalReserve');
		return $reserve !== null && $reserve >= $capitalised;
	}//end developmentLegalReserveValid()

	/**
	 * The intangible amortisation life is present and does not exceed $maxYears.
	 *
	 * @param array<string, mixed> $o The object.
	 * @param float $maxYears The statutory maximum life in years.
	 *
	 * @return bool
	 */
	public static function intangibleLifeWithin(array $o, float $maxYears): bool {
		$years = StatementFields::num($o, 'intangibleAmortisationYears');
		return $years !== null && $years > 0.0 && $years <= $maxYears;
	}//end intangibleLifeWithin()

	/**
	 * The RGS/SBR deposit channel is valid: a micro or small entity's filing is done
	 * via SBR (XBRL); a medium/large entity is out of the micro/small SBR scope and is
	 * vacuously satisfied. Requires a declared size class.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	public static function sbrFilingValid(array $o): bool {
		$class = strtolower(trim((string)($o['sizeClass'] ?? '')));
		if ($class === '') {
			return false;
		}

		if ($class === 'micro' || $class === 'small') {
			return CheckFields::isTrue($o, 'sbrFiled');
		}

		return true;
	}//end sbrFilingValid()

	/**
	 * The abridged balance sheet (HGB 266) is only used where permitted: when the
	 * declared detail level is 'abridged' the entity must be micro or small. A full
	 * balance sheet is always permissible. Requires a declared detail level.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	public static function abridgedBalanceAllowed(array $o): bool {
		if (CheckFields::present($o, 'balanceDetailLevel') === false) {
			return false;
		}

		$level = strtolower(trim((string)$o['balanceDetailLevel']));
		if ($level !== 'abridged') {
			return true;
		}

		$class = strtolower(trim((string)($o['sizeClass'] ?? '')));
		return $class === 'micro' || $class === 'small';
	}//end abridgedBalanceAllowed()

	/**
	 * The HGB 275 expense-method breakdown is valid: when the statement's P&L model
	 * is $model the nested $group carries every listed $keys numerically; when a
	 * different model is applied this method's rule is vacuously satisfied.
	 *
	 * @param array<string, mixed> $o The object.
	 * @param string $model The plPresentationModel this method governs.
	 * @param string $group The nested breakdown field.
	 * @param array<int, string> $keys The required numeric sub-keys.
	 *
	 * @return bool
	 */
	public static function pnlMethodBreakdownValid(array $o, string $model, string $group, array $keys): bool {
		$declared = strtolower(trim((string)($o['plPresentationModel'] ?? '')));
		if ($declared !== $model) {
			return true;
		}

		return StatementFields::numericKeys($o, $group, $keys);
	}//end pnlMethodBreakdownValid()

	/**
	 * The PCG abridged system (système abrégé) is only used where permitted: when the
	 * accounting system is 'abrege' the entity must be micro or small. Any other
	 * system is always permissible. Requires a declared accounting system.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	public static function abridgedSystemAllowed(array $o): bool {
		if (CheckFields::present($o, 'accountingSystem') === false) {
			return false;
		}

		$system = strtolower(trim((string)$o['accountingSystem']));
		if ($system !== 'abrege') {
			return true;
		}

		$class = strtolower(trim((string)($o['sizeClass'] ?? '')));
		return $class === 'micro' || $class === 'small';
	}//end abridgedSystemAllowed()

	/**
	 * The PCG base system requirement holds: a medium/large entity (above the abridged
	 * thresholds) applies the base system; a micro/small entity is not bound by this
	 * rule. Requires a declared size class and accounting system.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	public static function baseSystemForLarge(array $o): bool {
		if (CheckFields::present($o, 'accountingSystem') === false) {
			return false;
		}

		$class = strtolower(trim((string)($o['sizeClass'] ?? '')));
		if ($class !== 'medium' && $class !== 'large') {
			return true;
		}

		return strtolower(trim((string)$o['accountingSystem'])) === 'base';
	}//end baseSystemForLarge()

	/**
	 * The FR confidentiality option is only exercised where permitted: when
	 * confidential filing is requested the entity must be micro or small. Not
	 * requesting it is always permissible.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	public static function confidentialityAllowed(array $o): bool {
		if (CheckFields::isBool($o, 'confidentialFiling') === false) {
			return false;
		}

		if (CheckFields::isTrue($o, 'confidentialFiling') === false) {
			return true;
		}

		$class = strtolower(trim((string)($o['sizeClass'] ?? '')));
		return $class === 'micro' || $class === 'small';
	}//end confidentialityAllowed()

	/**
	 * Every modelled FEC entry carries the prescribed structural fields: a journal
	 * code, a sequential entry number, an entry date, an account number, a piece
	 * reference and the debit/credit amounts. Requires at least one entry.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	public static function fecFieldStructureValid(array $o): bool {
		$entries = PublicSectorRows::rows(o: $o, key: 'fecStructuredEntries');
		if ($entries === null) {
			return false;
		}

		foreach ($entries as $entry) {
			foreach (['journalCode', 'entryNum', 'ecritureDate', 'compteNum', 'pieceRef'] as $field) {
				if (CheckFields::present($entry, $field) === false) {
					return false;
				}
			}

			if (is_numeric($entry['debit'] ?? null) === false || is_numeric($entry['credit'] ?? null) === false) {
				return false;
			}
		}

		return true;
	}//end fecFieldStructureValid()

	/**
	 * The ESEF taxonomy-extension rule is satisfied: when extension elements are used
	 * they are anchored to standard taxonomy element(s); when none are used the rule
	 * is vacuously satisfied. Requires the extensions-used flag to be decidable.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	public static function taxonomyExtensionValid(array $o): bool {
		if (CheckFields::isBool($o, 'taxonomyExtensionsUsed') === false) {
			return false;
		}

		if (CheckFields::isTrue($o, 'taxonomyExtensionsUsed') === false) {
			return true;
		}

		return CheckFields::isTrue($o, 'extensionsAnchored');
	}//end taxonomyExtensionValid()
}//end class
