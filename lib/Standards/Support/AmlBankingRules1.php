<?php

/**
 * AmlBankingRules1 (rule predicates).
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

use OCA\Shillinq\Standards\Checks\GlTransactionLines;

/**
 * Ledger, cash-limit and cash due diligence rules of AmlBankingChecks. The predicates here call the host class's private static field helpers through self::.
 *
 * @spec openspec/specs/bookkeeping-rule-engine/spec.md
 */
trait AmlBankingRules1 {
	/**
	 * Every journal entry must balance: Σ debits = Σ credits (to the cent).
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function ledgerDoubleEntryBalance(array $o): bool {
		return GlTransactionLines::balanced(transaction: $o);

	}//end ledgerDoubleEntryBalance()

	/**
	 * An electronic payment posting must carry a matching bank / payment-service
	 * record: a reference, a counterparty and a value date. Non-electronic
	 * postings (no electronic payment method) are out of scope and pass.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function ledgerElectronicPaymentRecords(array $o): bool {
		return self::electronicPaymentSupported($o);

	}//end ledgerElectronicPaymentRecords()

	/**
	 * An entry must not be posted to a formally closed period: a posted/reversed
	 * entry whose period is closed must evidence a controlled reopening.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function ledgerNoPostToClosedPeriod(array $o): bool {
		return self::notInClosedPeriod($o);

	}//end ledgerNoPostToClosedPeriod()

	/**
	 * NL: third-party client monies (derdengelden) sit in a separate, never
	 * commingled foundation account. Only a trust/escrow account is in scope.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function nlDerdengeldenSegregation(array $o): bool {
		return self::accountSegregated($o);

	}//end nlDerdengeldenSegregation()

	/**
	 * US: client/third-party funds sit in a separate IOLTA/escrow trust account,
	 * kept distinct from the firm's own property.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function usIoltaEscrowSegregation(array $o): bool {
		return self::accountSegregated($o);

	}//end usIoltaEscrowSegregation()

	/**
	 * EU: no professional cash payment may exceed EUR 10 000 (single or linked).
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function euCashLimit10000(array $o): bool {
		return self::cashWithinLimit($o, 10000.0);

	}//end euCashLimit10000()

	/**
	 * EU: a stricter national ceiling, where set, is applied — the effective
	 * applied limit must not exceed the EUR 10 000 EU ceiling.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function euCashLimitMemberStateLower(array $o): bool {
		return self::strictestLimitApplied($o, 10000.0);

	}//end euCashLimitMemberStateLower()

	/**
	 * EU: the limit does not apply between non-professional natural persons —
	 * either both parties are private (exempt) or the payment is within limit.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function euCashLimitPrivateExemption(array $o): bool {
		return (self::isPrivateToPrivate($o) === true || self::cashWithinLimit($o, 10000.0) === true);

	}//end euCashLimitPrivateExemption()

	/**
	 * EU: CDD on occasional cash transactions of EUR 3 000 or more.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function euCashLargeOccasionalCdd(array $o): bool {
		return self::cddAtOrAbove($o, 3000.0);

	}//end euCashLargeOccasionalCdd()

	/**
	 * DE: traders in goods perform CDD on cash of EUR 10 000 or more (incl. linked).
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function deCashDealerCdd10000(array $o): bool {
		return self::cddAtOrAbove($o, 10000.0);

	}//end deCashDealerCdd10000()

	/**
	 * DE: dealers in precious metals perform CDD on cash of EUR 2 000 or more.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function dePreciousMetalsCash2000(array $o): bool {
		return self::preciousMetalsCdd($o, 2000.0);

	}//end dePreciousMetalsCash2000()

	/**
	 * FR: a professional / French-domiciled debtor may not settle in cash above EUR 1 000.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function frCashLimit1000(array $o): bool {
		return self::cashWithinLimit($o, 1000.0);

	}//end frCashLimit1000()

	/**
	 * IT: cash transfers between different parties of EUR 5 000 or more are barred.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function itCashLimit5000(array $o): bool {
		return self::cashBelow($o, 5000.0);

	}//end itCashLimit5000()

	/**
	 * ES: professional cash payments of EUR 1 000 or more are prohibited.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function esCashLimit1000(array $o): bool {
		return self::cashBelow($o, 1000.0);

	}//end esCashLimit1000()
}
