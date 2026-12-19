<?php

/**
 * AmlBankingRules3 (rule predicates).
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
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
 * phpcs:disable CustomSniffs.Functions.NamedParameters, Generic.Files.LineLength, Squiz.Commenting.InlineComment
 */

declare(strict_types=1);

namespace OCA\Shillinq\Standards\Support;


/**
 * Travel-rule, retention, ledger and reconciliation rules of AmlBankingChecks. The predicates here call the host class's private static field helpers through self::.
 *
 * @spec openspec/specs/bookkeeping-rule-engine/spec.md
 */
trait AmlBankingRules3 {
	/**
	 * US: screen against the OFAC SDN list; report blocked/rejected matches to OFAC.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function usOfacSanctionsScreening(array $o): bool {
		return self::ofacScreened($o);

	}//end usOfacSanctionsScreening()

	/**
	 * EU: CDD on occasional transactions of EUR 15 000 or more.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function euAmlrCddOccasional15000(array $o): bool {
		return self::cddRecordPerformedAt($o, 15000.0);

	}//end euAmlrCddOccasional15000()

	/**
	 * EU: a beneficial owner holds 25% or more of ownership/voting rights.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function euAmlrUbo25Percent(array $o): bool {
		return self::uboThresholdRecorded($o, 25.0);

	}//end euAmlrUbo25Percent()

	/**
	 * EU: CDD + transaction records retained five years after the relationship ends.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function euAmlrRecordKeeping5yr(array $o): bool {
		return self::retainsYearsFrom($o, 'recordedDate', 5);

	}//end euAmlrRecordKeeping5yr()

	/**
	 * NL: CDD data retained five years after the transaction / relationship end.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function nlWwftCddRetention5yr(array $o): bool {
		return self::retainsYearsFrom($o, 'recordedDate', 5);

	}//end nlWwftCddRetention5yr()

	/**
	 * DE: due-diligence records and documents retained five years.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function deGwgRecordRetention5yr(array $o): bool {
		return self::retainsYearsFrom($o, 'recordedDate', 5);

	}//end deGwgRecordRetention5yr()

	/**
	 * global (FATF R.11): records on transactions and CDD kept at least five years.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function fatfRec11RecordKeeping(array $o): bool {
		return self::retainsYearsFrom($o, 'recordedDate', 5);

	}//end fatfRec11RecordKeeping()

	/**
	 * global (FATF R.16): originator + beneficiary info accompanies the transfer.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function fatfRec16TravelRule(array $o): bool {
		return self::travelRuleComplete($o);

	}//end fatfRec16TravelRule()

	/**
	 * EU (TFR): payer + payee information accompanies the transfer of funds.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function euTfrTravelRule(array $o): bool {
		return self::travelRuleComplete($o);

	}//end euTfrTravelRule()

	/**
	 * global: an individual client's balance in a pooled trust/escrow account
	 * must never go negative (no client funded with another client's money).
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function ledgerEscrowNoOverdraw(array $o): bool {
		return self::noClientOverdraw($o);

	}//end ledgerEscrowNoOverdraw()

	/**
	 * global: physical cash counted and reconciled to the cash-book balance.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function ledgerCashCountKasadministratie(array $o): bool {
		return self::cashCountReconciled($o);

	}//end ledgerCashCountKasadministratie()

	/**
	 * global: the running cash-account balance is never negative.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function ledgerCashBalanceNonNegative(array $o): bool {
		return self::cashBalanceNonNegative($o);

	}//end ledgerCashBalanceNonNegative()

	/**
	 * global: the daily Z-report total reconciles to the recorded cash takings.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function ledgerDailyZReport(array $o): bool {
		return self::zReportReconciled($o);

	}//end ledgerDailyZReport()

	/**
	 * global: each bank-account balance is periodically reconciled to the bank
	 * statement, with reconciling items (variance) documented and cleared.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function ledgerBankReconciliation(array $o): bool {
		return self::bankReconciled($o);

	}//end ledgerBankReconciliation()
}
