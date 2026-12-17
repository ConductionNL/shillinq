<?php

/**
 * IPSAS Conditions
 *
 * The conditions the IPSAS rules evaluate on a public-sector financial
 * statement: inventory valuation, unrecognised contingent liabilities,
 * impairments, non-exchange conditions, taxes on the taxable event, the
 * budget comparison, intragroup eliminations, short-term benefits, financial
 * instruments, and lease recognition and present value. Moved out of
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
 * Evaluates the IPSAS conditions on a public-sector financial statement.
 *
 * @spec openspec/specs/bookkeeping-rule-engine/spec.md
 */
final class IpsasConditions {

	/**
	 * Every inventory row in one of $categories is carried at the lower of its cost and
	 * the $compareKey value (NRV or current replacement cost), at cent precision. Rows
	 * in other categories are ignored. Requires at least one matching row.
	 *
	 * @param array<string, mixed> $o The object.
	 * @param string $compareKey The second measurement field to compare cost against.
	 * @param array<int, string> $categories The inventory categories this rule governs.
	 *
	 * @return bool
	 */
	public static function inventoriesValuedLowerOf(array $o, string $compareKey, array $categories): bool {
		$rows = PublicSectorRows::rows($o, 'inventories');
		if ($rows === null) {
			return false;
		}

		$matched = 0;
		foreach ($rows as $row) {
			$category = strtolower(trim((string)($row['category'] ?? '')));
			if (in_array($category, array_map('strtolower', $categories), true) === false) {
				continue;
			}

			$matched++;
			$lower = min(PublicSectorRows::num($row, 'cost'), PublicSectorRows::num($row, $compareKey));
			if (abs(PublicSectorRows::num($row, 'carryingAmount') - $lower) >= 0.005) {
				return false;
			}
		}

		return $matched > 0;
	}//end inventoriesValuedLowerOf()

	/**
	 * Every row in the list under $key is NOT recognized (recognized flag explicitly
	 * false). Requires at least one row.
	 *
	 * @param array<string, mixed> $o The object.
	 * @param string $key The list field name.
	 *
	 * @return bool
	 */
	public static function noneRecognized(array $o, string $key): bool {
		$rows = PublicSectorRows::rows($o, $key);
		if ($rows === null) {
			return false;
		}

		foreach ($rows as $row) {
			if (CheckFields::isFalse($row, 'recognized') === false) {
				return false;
			}
		}

		return true;
	}//end noneRecognized()

	/**
	 * Every impairment row reduces the carrying amount to the recoverable service amount
	 * and records the loss as the difference (carryingBefore - recoverable), at cent
	 * precision. Requires at least one row.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	public static function impairmentsMeasured(array $o): bool {
		$rows = PublicSectorRows::rows($o, 'impairments');
		if ($rows === null) {
			return false;
		}

		foreach ($rows as $row) {
			$before = PublicSectorRows::num($row, 'carryingAmountBefore');
			$recoverable = PublicSectorRows::num($row, 'recoverableServiceAmount');
			if (abs(PublicSectorRows::num($row, 'carryingAmount') - $recoverable) >= 0.005) {
				return false;
			}

			if (abs(PublicSectorRows::num($row, 'impairmentLoss') - ($before - $recoverable)) >= 0.005) {
				return false;
			}
		}

		return true;
	}//end impairmentsMeasured()

	/**
	 * Every impairment loss is recognized in surplus or deficit, unless the asset is
	 * carried at a revalued amount (then it may hit the revaluation surplus). Requires
	 * at least one row.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	public static function impairmentLossDestinationValid(array $o): bool {
		$rows = PublicSectorRows::rows($o, 'impairments');
		if ($rows === null) {
			return false;
		}

		foreach ($rows as $row) {
			if (CheckFields::isTrue($row, 'revalued') === true) {
				if (CheckFields::present($row, 'recognizedIn') === false) {
					return false;
				}

				continue;
			}

			if (strcasecmp(trim((string)($row['recognizedIn'] ?? '')), 'surplusOrDeficit') !== 0) {
				return false;
			}
		}

		return true;
	}//end impairmentLossDestinationValid()

	/**
	 * Every non-exchange revenue row splits correctly: when it carries a condition a
	 * liability portion is recognized and liability + revenue equals the inflow amount;
	 * without a condition the full amount is revenue and no liability arises. Cent
	 * precision; requires at least one row.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	public static function nonExchangeConditionsSplit(array $o): bool {
		$rows = PublicSectorRows::rows($o, 'nonExchangeRevenues');
		if ($rows === null) {
			return false;
		}

		foreach ($rows as $row) {
			$amount = PublicSectorRows::num($row, 'amount');
			$liability = PublicSectorRows::num($row, 'liabilityRecognized');
			$revenue = PublicSectorRows::num($row, 'revenueRecognized');
			if (abs(($liability + $revenue) - $amount) >= 0.005) {
				return false;
			}

			if (CheckFields::isTrue($row, 'hasCondition') === true) {
				if ($liability <= 0.0) {
					return false;
				}
			} elseif ($liability !== 0.0) {
				return false;
			}
		}

		return true;
	}//end nonExchangeConditionsSplit()

	/**
	 * Every tax-asset row is recognized only when its taxable event has occurred.
	 * Requires at least one row.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	public static function taxAssetsOnTaxableEvent(array $o): bool {
		$rows = PublicSectorRows::rows($o, 'taxAssets');
		if ($rows === null) {
			return false;
		}

		foreach ($rows as $row) {
			if (CheckFields::isTrue($row, 'taxableEventOccurred') === false) {
				return false;
			}
		}

		return true;
	}//end taxAssetsOnTaxableEvent()

	/**
	 * The budget comparison carries original + final budget and actuals as numbers on a
	 * comparable basis, with a non-empty material-difference explanation.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	public static function budgetComparisonComplete(array $o): bool {
		$bc = ($o['budgetComparison'] ?? null);
		if (is_array($bc) === false) {
			return false;
		}

		if (is_numeric($bc['originalBudget'] ?? null) === false
			|| is_numeric($bc['finalBudget'] ?? null) === false
			|| is_numeric($bc['actualAmount'] ?? null) === false
		) {
			return false;
		}

		return strcasecmp(trim((string)($bc['basis'] ?? '')), 'comparable') === 0
			&& trim((string)($bc['materialDifferenceNote'] ?? '')) !== '';

	}//end budgetComparisonComplete()

	/**
	 * A consolidated statement eliminates the controlling entity's investment plus the
	 * intragroup balances and transactions (all three elimination types present); a
	 * non-consolidated statement is vacuously compliant.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	public static function intragroupEliminated(array $o): bool {
		if (CheckFields::isTrue($o, 'consolidated') === false) {
			return true;
		}

		$rows = PublicSectorRows::rows($o, 'intragroupEliminations');
		if ($rows === null) {
			return false;
		}

		$types = [];
		foreach ($rows as $row) {
			$types[strtolower(trim((string)($row['type'] ?? '')))] = true;
		}

		foreach (['investment', 'intragroupbalance', 'intragrouptransaction'] as $required) {
			if (array_key_exists($required, $types) === false) {
				return false;
			}
		}

		return true;
	}//end intragroupEliminated()

	/**
	 * Every short-term employee-benefit row is recognized at the undiscounted amount as
	 * both a liability and an expense (liability == expense == undiscounted) for service
	 * rendered, and is not discounted. Cent precision; requires at least one row.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	public static function shortTermBenefitsUndiscounted(array $o): bool {
		$rows = PublicSectorRows::rows($o, 'shortTermEmployeeBenefits');
		if ($rows === null) {
			return false;
		}

		foreach ($rows as $row) {
			if (CheckFields::isFalse($row, 'discounted') === false
				|| CheckFields::isTrue($row, 'serviceRendered') === false
			) {
				return false;
			}

			$undiscounted = PublicSectorRows::num($row, 'undiscountedAmount');
			if (abs(PublicSectorRows::num($row, 'liabilityRecognized') - $undiscounted) >= 0.005
				|| abs(PublicSectorRows::num($row, 'expenseRecognized') - $undiscounted) >= 0.005
			) {
				return false;
			}
		}

		return true;
	}//end shortTermBenefitsUndiscounted()

	/**
	 * Every financial-instrument row is recognized exactly when the entity is party to
	 * the contract (recognized flag tracks the partyToContract flag). Requires at least
	 * one row.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	public static function financialInstrumentsRecognizedOnParty(array $o): bool {
		$rows = PublicSectorRows::rows($o, 'financialInstruments');
		if ($rows === null) {
			return false;
		}

		foreach ($rows as $row) {
			if (CheckFields::isBool($row, 'partyToContract') === false
				|| CheckFields::isBool($row, 'recognized') === false
			) {
				return false;
			}

			if (CheckFields::isTrue($row, 'partyToContract') !== CheckFields::isTrue($row, 'recognized')) {
				return false;
			}
		}

		return true;
	}//end financialInstrumentsRecognizedOnParty()

	/**
	 * Every non-short-term lease row recognizes both a right-of-use asset and a lease
	 * liability (both positive numbers); short-term leases are exempt. Requires at least
	 * one row.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	public static function leasesHaveRouAndLiability(array $o): bool {
		$rows = PublicSectorRows::rows($o, 'leases');
		if ($rows === null) {
			return false;
		}

		foreach ($rows as $row) {
			if (PublicSectorRows::isShortTerm($row) === true) {
				continue;
			}

			if (PublicSectorRows::num($row, 'rightOfUseAsset') <= 0.0 || PublicSectorRows::num($row, 'leaseLiability') <= 0.0) {
				return false;
			}
		}

		return true;
	}//end leasesHaveRouAndLiability()

	/**
	 * Every non-short-term lease's liability equals the present value of its level annual
	 * payments discounted at its rate, within a one-currency-unit tolerance. Short-term
	 * leases are exempt. Requires at least one row.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	public static function leaseLiabilitiesAtPresentValue(array $o): bool {
		$rows = PublicSectorRows::rows($o, 'leases');
		if ($rows === null) {
			return false;
		}

		foreach ($rows as $row) {
			if (PublicSectorRows::isShortTerm($row) === true) {
				continue;
			}

			$expected = PublicSectorRows::presentValueAnnuity(
				PublicSectorRows::num($row, 'annualPayment'),
				PublicSectorRows::num($row, 'discountRate'),
				(int)PublicSectorRows::num($row, 'termYears')
			);
			if ($expected === null || abs(PublicSectorRows::num($row, 'leaseLiability') - $expected) > 1.0) {
				return false;
			}
		}

		return true;
	}//end leaseLiabilitiesAtPresentValue()
}//end class
