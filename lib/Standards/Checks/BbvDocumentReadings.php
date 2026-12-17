<?php

/**
 * BBV document readings
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The readers behind the BBV budget, programme-plan, annual-accounts and fixed-asset predicates.
 * Moved out of VatBbvLedgerTailChecks so that class keeps the rule registry and the
 * predicates; behaviour is unchanged.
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
 * BBV document readings.
 *
 * @spec openspec/specs/bookkeeping-rule-engine/spec.md
 */
final class BbvDocumentReadings {
	/**
	 * The seven mandatory BBV paragraphs (art. 9 BBV): local levies, resilience
	 * capacity (weerstandsvermogen), maintenance of capital goods (onderhoud
	 * kapitaalgoederen), financing, operational management (bedrijfsvoering),
	 * related parties (verbonden partijen) and land policy (grondbeleid).
	 *
	 * @var array<int, string>
	 */
	public const BBV_PARAGRAPHS = [
		'lokaleheffingen',
		'weerstandsvermogen',
		'onderhoudkapitaalgoederen',
		'financiering',
		'bedrijfsvoering',
		'verbondenpartijen',
		'grondbeleid',
	];

	/**
	 * The statement plays the budget (begroting) document role.
	 *
	 * @param array<string, mixed> $o The statement.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/bookkeeping-rule-engine/spec.md
	 */
	public static function isBudgetDoc(array $o): bool {
		return strtolower(trim((string)($o['documentType'] ?? ''))) === 'begroting';
	}//end isBudgetDoc()

	/**
	 * The statement plays the annual-accounts (jaarstukken) document role.
	 *
	 * @param array<string, mixed> $o The statement.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/bookkeeping-rule-engine/spec.md
	 */
	public static function isAccountsDoc(array $o): bool {
		return strtolower(trim((string)($o['documentType'] ?? ''))) === 'jaarstukken';
	}//end isAccountsDoc()

	/**
	 * The statement's `parts` list contains the normalised part code $code.
	 *
	 * @param array<string, mixed> $o The statement.
	 * @param string $code The part code (normalised, lowercase).
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/bookkeeping-rule-engine/spec.md
	 */
	public static function hasPart(array $o, string $code): bool {
		$parts = ($o['parts'] ?? null);
		if (is_array($parts) === false) {
			return false;
		}

		foreach ($parts as $p) {
			if (self::normalise((string)$p) === self::normalise($code)) {
				return true;
			}
		}

		return false;
	}//end hasPart()

	/**
	 * The programmaplan is complete (art. 8): a non-empty list of programmes plus a
	 * numeric algemene dekkingsmiddelen, overhead, VPB charge and onvoorzien amount.
	 *
	 * @param array<string, mixed> $o The statement.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/bookkeeping-rule-engine/spec.md
	 */
	public static function programmaplanComplete(array $o): bool {
		$plan = ($o['programmePlan'] ?? null);
		if (is_array($plan) === false) {
			return false;
		}

		$programmes = ($plan['programmes'] ?? null);
		if (is_array($programmes) === false || $programmes === []) {
			return false;
		}

		foreach (['generalFundingSources', 'overhead', 'vpbCharge', 'unforeseen'] as $key) {
			if (is_numeric($plan[$key] ?? null) === false) {
				return false;
			}
		}

		return true;
	}//end programmaplanComplete()

	/**
	 * All seven mandatory BBV paragraphs (art. 9) are present in the statement's
	 * `paragraphs` list (matched after normalisation).
	 *
	 * @param array<string, mixed> $o The statement.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/bookkeeping-rule-engine/spec.md
	 */
	public static function allParagraphsPresent(array $o): bool {
		$given = ($o['paragraphs'] ?? null);
		if (is_array($given) === false) {
			return false;
		}

		$have = [];
		foreach ($given as $p) {
			$have[self::normalise((string)$p)] = true;
		}

		foreach (self::BBV_PARAGRAPHS as $required) {
			if (isset($have[$required]) === false) {
				return false;
			}
		}

		return true;
	}//end allParagraphsPresent()

	/**
	 * The jaarstukken are complete (art. 24): the jaarverslag part is present AND the
	 * jaarrekening declares its four components (overzicht baten/lasten, balans,
	 * rechtmatigheidsverantwoording, accountantsverklaring).
	 *
	 * @param array<string, mixed> $o The statement.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/bookkeeping-rule-engine/spec.md
	 */
	public static function jaarstukkenComplete(array $o): bool {
		if (self::hasPart($o, 'jaarverslag') === false || self::hasPart($o, 'annualAccounts') === false) {
			return false;
		}

		$jr = ($o['annualAccounts'] ?? null);
		if (is_array($jr) === false) {
			return false;
		}

		foreach (['overviewRevenueExpenses', 'balance', 'lawfulnessAccountability', 'auditorsStatement'] as $key) {
			if (self::truthyValue($jr[$key] ?? null) === false) {
				return false;
			}
		}

		return true;
	}//end jaarstukkenComplete()

	/**
	 * Every declared fixed asset that meets the activation criteria is capitalised
	 * (art. 59): each entry in `fixedAssets` carries an explicit capitalised flag set
	 * true. Requires at least one declared fixed asset.
	 *
	 * @param array<string, mixed> $o The statement.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/bookkeeping-rule-engine/spec.md
	 */
	public static function fixedAssetsActivated(array $o): bool {
		$assets = ($o['fixedAssets'] ?? null);
		if (is_array($assets) === false || $assets === []) {
			return false;
		}

		foreach ($assets as $a) {
			if (is_array($a) === false || self::truthyValue($a['capitalised'] ?? null) === false) {
				return false;
			}
		}

		return true;
	}//end fixedAssetsActivated()

	/**
	 * Every declared fixed asset is valued at acquisition/production cost (art. 62):
	 * each entry records a non-negative numeric acquisition cost and a valuation
	 * basis of acquisition or production cost. Requires at least one fixed asset.
	 *
	 * @param array<string, mixed> $o The statement.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/bookkeeping-rule-engine/spec.md
	 */
	public static function fixedAssetsValuedAtCost(array $o): bool {
		$assets = ($o['fixedAssets'] ?? null);
		if (is_array($assets) === false || $assets === []) {
			return false;
		}

		foreach ($assets as $a) {
			if (is_array($a) === false) {
				return false;
			}

			if (is_numeric($a['acquisitionCost'] ?? null) === false || (float)$a['acquisitionCost'] < 0.0) {
				return false;
			}

			$basis = self::normalise((string)($a['valuationBasis'] ?? ''));
			if (in_array($basis, ['acquisitioncost', 'productioncost', 'verkrijgingsprijs', 'vervaardigingsprijs'], true) === false) {
				return false;
			}
		}

		return true;
	}//end fixedAssetsValuedAtCost()

	/**
	 * The taakvelden overview is complete: a non-empty list of taakveld lines, each
	 * carrying a non-empty code and numeric estimated revenue and expense.
	 *
	 * @param array<string, mixed> $o The statement.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/bookkeeping-rule-engine/spec.md
	 */
	public static function taskFieldsComplete(array $o): bool {
		$lines = ($o['taskFields'] ?? null);
		if (is_array($lines) === false || $lines === []) {
			return false;
		}

		foreach ($lines as $l) {
			if (is_array($l) === false) {
				return false;
			}

			if (trim((string)($l['code'] ?? '')) === '') {
				return false;
			}

			if (is_numeric($l['estimatedRevenue'] ?? null) === false
				|| is_numeric($l['estimatedExpense'] ?? null) === false
			) {
				return false;
			}
		}

		return true;
	}//end taakveldenComplete()

	// ===================== generic helpers =====================

	/**
	 * Normalise a code/label to a comparable form: lowercase, alphanumerics only
	 * (drops spaces, hyphens, accents-as-punctuation).
	 *
	 * @param string $value The raw value.
	 *
	 * @return string
	 */
	private static function normalise(string $value): string {
		return strtolower(preg_replace('/[^A-Za-z0-9]/', '', $value) ?? '');
	}//end normalise()

	/**
	 * A value is truthy (true / 'true' / 1 / '1' / 'yes').
	 *
	 * @param mixed $v The value.
	 *
	 * @return bool
	 */
	private static function truthyValue($v): bool {
		if (is_bool($v) === true) {
			return $v;
		}

		return in_array(strtolower(trim((string)$v)), ['1', 'true', 'yes'], true);
	}//end truthyValue()
}//end class
