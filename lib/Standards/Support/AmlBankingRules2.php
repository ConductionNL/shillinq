<?php

/**
 * AmlBankingRules2 (rule predicates).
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

use OCA\Shillinq\Standards\Checks\CheckFields;

/**
 * US currency report, sanctions screening and due diligence record rules of AmlBankingChecks. The predicates here call the host class's private static field helpers through self::.
 *
 * @spec openspec/specs/bookkeeping-rule-engine/spec.md
 */
trait AmlBankingRules2 {
	/**
	 * US: a trade/business receiving more than USD 10 000 cash files Form 8300.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function usForm8300Cash(array $o): bool {
		return self::form8300Filed($o, 10000.0);

	}//end usForm8300Cash()

	/**
	 * US: related cash payments aggregating to more than USD 10 000 in 12 months
	 * from the same payer are treated as related and reported on Form 8300.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function usForm8300RelatedTransactions(array $o): bool {
		return self::form8300Aggregate($o, 10000.0);

	}//end usForm8300RelatedTransactions()

	/**
	 * US: a CTR is filed for a currency transaction of more than USD 10 000.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function usCtr10000(array $o): bool {
		return self::reportOverThreshold($o, 'CTR', 10000.0);

	}//end usCtr10000()

	/**
	 * US: a CTR must be e-filed within 15 calendar days of the transaction.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function usCtr15DayEfile(array $o): bool {
		return self::filedWithinDays($o, 'CTR', 'transactionDate', 15) && CheckFields::isTrue($o, 'eFiled');

	}//end usCtr15DayEfile()

	/**
	 * US: same-day currency transactions by/for one person over USD 10 000 aggregate.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function usCtrAggregateSameDay(array $o): bool {
		return self::ctrAggregate($o, 10000.0);

	}//end usCtrAggregateSameDay()

	/**
	 * US: a SAR is filed no later than 30 days after initial detection.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function usSar30DayFiling(array $o): bool {
		return self::filedWithinDays($o, 'SAR', 'detectionDate', 30);

	}//end usSar30DayFiling()

	/**
	 * US: Form 8300 is filed by the 15th day after the cash payment.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function usForm830015DayFiling(array $o): bool {
		return self::filedWithinDays($o, '8300', 'transactionDate', 15);

	}//end usForm830015DayFiling()

	/**
	 * US: the filer furnishes a written payer statement by 31 Jan of the next year.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function usForm8300PayerStatement(array $o): bool {
		return self::payerStatementByJan31($o);

	}//end usForm8300PayerStatement()

	/**
	 * US: physical transport of currency over USD 10 000 in/out is reported on a CMIR.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function usCmir10000(array $o): bool {
		return self::reportOverThreshold($o, 'CMIR', 10000.0);

	}//end usCmir10000()

	/**
	 * US: foreign financial accounts over USD 10 000 aggregate are reported on an FBAR.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function usFbarForeignAccounts(array $o): bool {
		return self::reportAtOrOver($o, 'FBAR', 10000.0);

	}//end usFbarForeignAccounts()

	/**
	 * NL: traders report cash transactions of EUR 10 000 or more as unusual to FIU-NL.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function nlCashNoGeneralLimit(array $o): bool {
		return self::unusualReportAtOrOver($o, 10000.0);

	}//end nlCashNoGeneralLimit()

	/**
	 * NL: reported/considered-unusual-transaction data is retained five years.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function nlWwftReportRetention5yr(array $o): bool {
		return self::retainsYearsFrom($o, 'filedDate', 5);

	}//end nlWwftReportRetention5yr()

	/**
	 * EU: verify customer/UBO against targeted sanctions before the transaction.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function euAmlrTargetedSanctionsScreening(array $o): bool {
		return self::screenedBeforeTransaction($o);

	}//end euAmlrTargetedSanctionsScreening()

	/**
	 * NL: screen relations against EU and national lists; report matches without delay.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function nlWwftSanctionsSanctiewet(array $o): bool {
		return self::screenedAndMatchReported($o);

	}//end nlWwftSanctionsSanctiewet()
}
