<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

/**
 * VAT return filing checks
 *
 * The periodic-filing predicates on a VatReturn object: the VAT return itself
 * (arts. 250/252) and the recapitulative statement / EC Sales List (arts. 262/
 * 263/264 and the art. 138 recapitulative-statement condition). Split out of
 * RemainingVatChecks, which still owns the VatReturn seed rows; the field
 * readers both classes share are in ReadsVatFields.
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
 * phpcs:disable CustomSniffs.Functions.NamedParameters, Generic.Files.LineLength, Squiz.Commenting.InlineComment, Squiz.PHP.DisallowInlineIf
 */

declare(strict_types=1);

namespace OCA\Shillinq\Standards\Checks;

use OCA\Shillinq\Standards\Support\ReadsVatFields;

class RemainingVatReturnFilingChecks implements CheckProvider {
	use ReadsVatFields;

	/**
	 * The VatReturnFiling predicates, keyed by object type then rule id, in registry order.
	 *
	 * @return array<string, array<string, callable>>
	 */
	public static function checks(): array {
		return [
			'VatReturnFiling' => [
				// --- VAT return content (art. 250). ---
				'vatdir-art250-vat-return' => self::art250VatReturn(...),
				// --- Return period & deadline (art. 252). ---
				'vatdir-art252-return-period' => self::art252ReturnPeriod(...),
				// --- Recapitulative statement obligation (art. 262). ---
				'vatdir-art262-recapitulative-statement' => self::art262RecapitulativeStatement(...),
				// --- Recapitulative period & deadline (art. 263). ---
				'vatdir-art263-recapitulative-period' => self::art263RecapitulativePeriod(...),
				// --- Recapitulative content (art. 264). ---
				'vatdir-art264-recapitulative-content' => self::art264RecapitulativeContent(...),
				// --- ICS exemption recapitulative condition (art. 138). ---
				'vatdir-art138-recap-condition' => self::art138RecapCondition(...),
			],
		];

	}//end checks()

	/**
	 * No default seed rows: the VatReturn samples are RemainingVatChecks's.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function seedSpec(): array {
		return [];

	}//end seedSpec()

	/**
	 * The return sets out the information needed to calculate the VAT
	 * chargeable and the deductions: it states the output VAT, the input
	 * (deductible) VAT and the resulting net liability, which reconciles.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function art250VatReturn(array $o): bool {
		return (self::numericPresent($o, 'outputVat')
			&& self::numericPresent($o, 'deductibleVat')
			&& self::numericPresent($o, 'amount')
			&& self::centsEqual((float)$o['outputVat'] - (float)$o['deductibleVat'], (float)$o['amount']));

	}//end art250VatReturn()

	/**
	 * The return covers a defined tax period and is filed within the
	 * statutory window: the period end is stated, the filing deadline is
	 * stated, the deadline is on/after the period end and at most two
	 * months after it.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function art252ReturnPeriod(array $o): bool {
		return (self::isDate($o, 'periodEndDate')
			&& self::isDate($o, 'filingDeadline')
			&& self::deadlineWithinMonths($o, 2));

	}//end art252ReturnPeriod()

	/**
	 * Where the return reports exempt intra-Community supplies or art.-44
	 * reverse-charge services, a recapitulative statement (EC Sales List)
	 * is submitted listing the customer lines.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function art262RecapitulativeStatement(array $o): bool {
		return (self::numericOrZero($o, 'intraCommunitySupplies') <= 0.0
			|| (self::truthy($o, 'recapitulativeSubmitted') === true && self::recapHasLines($o)));

	}//end art262RecapitulativeStatement()

	/**
	 * The statement is drawn up per calendar month and submitted within at
	 * most one month — when a statement is submitted it carries a period
	 * end and a submission date within one month of it.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function art263RecapitulativePeriod(array $o): bool {
		return (self::truthy($o, 'recapitulativeSubmitted') === false
			|| (self::isDate($o, 'recapPeriodEndDate') && self::isDate($o, 'recapSubmittedDate')
			&& self::withinMonths((string)$o['recapPeriodEndDate'], (string)$o['recapSubmittedDate'], 1)));

	}//end art263RecapitulativePeriod()

	/**
	 * Each statement line states the customer VAT id and the total value
	 * supplied; the listed total reconciles to the reported ICS value.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function art264RecapitulativeContent(array $o): bool {
		return (self::truthy($o, 'recapitulativeSubmitted') === false
			|| self::recapContentOk($o));

	}//end art264RecapitulativeContent()

	/**
	 * The ICS exemption does not apply where the recapitulative statement
	 * covering the supply was not (or incorrectly) submitted: any reported
	 * intra-Community supply requires a submitted, reconciling statement.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function art138RecapCondition(array $o): bool {
		return (self::numericOrZero($o, 'intraCommunitySupplies') <= 0.0
			|| (self::truthy($o, 'recapitulativeSubmitted') === true && self::recapContentOk($o)));

	}//end art138RecapCondition()

	/**
	 * The VAT-return filing deadline is on or after the period end and at most
	 * $months months after it (art. 252).
	 *
	 * @param array<string, mixed> $o The object.
	 * @param int $months Maximum months between period end and deadline.
	 *
	 * @return bool
	 */
	private static function deadlineWithinMonths(array $o, int $months): bool {
		$end = strtotime((string)($o['periodEndDate'] ?? ''));
		$deadline = strtotime((string)($o['filingDeadline'] ?? ''));
		if ($end === false || $deadline === false || $deadline < $end) {
			return false;
		}

		$latest = strtotime('+' . $months . ' month', $end);
		return $latest !== false && $deadline <= $latest;
	}//end deadlineWithinMonths()

	/**
	 * The submitted date is on or after the period end and within $months months of
	 * it (arts. 263 — recapitulative statement submitted within one month).
	 *
	 * @param string $periodEnd The period end date string.
	 * @param string $submitted The submission date string.
	 * @param int $months Maximum months allowed.
	 *
	 * @return bool
	 */
	private static function withinMonths(string $periodEnd, string $submitted, int $months): bool {
		$end = strtotime($periodEnd);
		$sub = strtotime($submitted);
		if ($end === false || $sub === false || $sub < $end) {
			return false;
		}

		$latest = strtotime('+' . $months . ' month', $end);
		return $latest !== false && $sub <= $latest;
	}//end withinMonths()

	/**
	 * The recapitulative statement carries at least one line, each with a customer VAT
	 * id and a numeric value (art. 262 — listing the customers supplied).
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function recapHasLines(array $o): bool {
		$lines = ($o['recapLines'] ?? null);
		if (is_array($lines) === false || $lines === []) {
			return false;
		}

		foreach ($lines as $l) {
			if (self::isRecapLine($l) === false) {
				return false;
			}
		}

		return true;
	}//end recapHasLines()

	/**
	 * One recapitulative-statement line states a well-formed customer VAT id and a
	 * numeric value.
	 *
	 * @param mixed $l The statement line.
	 *
	 * @return bool
	 */
	private static function isRecapLine(mixed $l): bool {
		if (is_array($l) === false) {
			return false;
		}

		if (self::vatIdShapeOk((string)($l['customerVatId'] ?? '')) === false) {
			return false;
		}

		return is_numeric($l['value'] ?? null);
	}//end isRecapLine()

	/**
	 * The recapitulative statement content is well-formed: it has valid lines, and the
	 * sum of the listed per-customer values reconciles (within a cent) to the reported
	 * intra-Community supplies total (arts. 264/138).
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function recapContentOk(array $o): bool {
		if (self::recapHasLines($o) === false) {
			return false;
		}

		$sum = 0.0;
		foreach (($o['recapLines'] ?? []) as $l) {
			$sum += (float)($l['value'] ?? 0);
		}

		$reported = self::numericOrZero($o, 'intraCommunitySupplies');

		return self::centsEqual($sum, $reported);
	}//end recapContentOk()


	/**
	 * Two monetary values are equal at cent precision (≤ 0.5 cent apart).
	 *
	 * @param float $a First value.
	 * @param float $b Second value.
	 *
	 * @return bool
	 */
	private static function centsEqual(float $a, float $b): bool {
		return abs(round($a, 2) - round($b, 2)) < 0.005;
	}//end centsEqual()

}//end class
