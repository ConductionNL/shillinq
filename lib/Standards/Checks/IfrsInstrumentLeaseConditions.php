<?php

/**
 * IFRS Instrument and Lease Conditions
 *
 * The conditions the IFRS 9, IFRS 3 / ASC 805, IAS 28 / ASC 323, IFRS 15 and
 * IFRS 16 / ASC 842 rules evaluate on a financial statement: credit-risk and
 * default staging, measurement periods, significant influence, practical
 * expedients, and lease recognition, interest and the short-term exemption.
 * Moved out of IfrsUsGaapChecks unchanged so that class keeps only its rules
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
 * Evaluates the IFRS instrument, combination, revenue and lease conditions on a financial statement.
 *
 * @spec openspec/specs/bookkeeping-rule-engine/spec.md
 */
final class IfrsInstrumentLeaseConditions {

	/**
	 * Credit-risk staging is consistent with the 30-DPD SICR presumption: an asset
	 * more than 30 days past due (and not rebutted) is in stage 2 or worse (IFRS 9
	 * 5.5.11). Requires the exposure structure.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	public static function sicrStaging(array $o): bool {
		$exp = ($o['creditRiskExposure'] ?? null);
		if (is_array($exp) === false
			|| is_numeric($exp['daysPastDue'] ?? null) === false
			|| is_numeric($exp['sicrStage'] ?? null) === false
		) {
			return false;
		}

		$dpd = (float)$exp['daysPastDue'];
		$rebutted = in_array(($exp['sicrRebutted'] ?? null), [true, 1, '1', 'true'], true);
		if ($dpd > 30.0 && $rebutted === false) {
			return (int)$exp['sicrStage'] >= 2;
		}

		return true;
	}//end sicrStaging()

	/**
	 * Default flagging is consistent with the 90-DPD presumption: an asset 90+ days
	 * past due (and not rebutted) is flagged in default (IFRS 9 B5.5.37). Requires the
	 * exposure structure.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	public static function defaultStaging(array $o): bool {
		$exp = ($o['creditRiskExposure'] ?? null);
		if (is_array($exp) === false
			|| is_numeric($exp['daysPastDue'] ?? null) === false
			|| self::isBoolValue(map: $exp, key: 'inDefault') === false
		) {
			return false;
		}

		$dpd = (float)$exp['daysPastDue'];
		$rebutted = in_array(($exp['defaultRebutted'] ?? null), [true, 1, '1', 'true'], true);
		if ($dpd >= 90.0 && $rebutted === false) {
			return in_array(($exp['inDefault'] ?? null), [true, 1, '1', 'true'], true);
		}

		return true;
	}//end defaultStaging()

	/**
	 * The measurement period ends within one year of the acquisition date (IFRS 3.45 /
	 * ASC 805). Requires both dates.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	public static function measurementPeriodWithinYear(array $o): bool {
		$acq = CheckFields::date($o, 'acquisitionDate');
		$end = CheckFields::date($o, 'measurementPeriodEnd');
		if ($acq === null || $end === null) {
			return false;
		}

		$deadline = (clone $acq)->modify('+1 year');
		return $end >= $acq && $end <= $deadline;
	}//end measurementPeriodWithinYear()

	/**
	 * Significant-influence accounting is internally consistent: a holding of 20 % or
	 * more voting power applies the equity method; below 20 % it does not (IAS 28 /
	 * ASC 323). Requires the voting-power metric and the flag.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	public static function significantInfluenceConsistent(array $o): bool {
		if (TailCheckValues::numericPresent($o, 'investeeVotingPowerPct') === false
			|| CheckFields::isBool($o, 'equityMethodApplied') === false
		) {
			return false;
		}

		$pct = CheckFields::numericVal($o, 'investeeVotingPowerPct');
		$applied = CheckFields::isTrue($o, 'equityMethodApplied');
		if ($pct >= 20.0) {
			return $applied === true;
		}

		return $applied === false;
	}//end significantInfluenceConsistent()

	/**
	 * A one-year practical expedient is only applied when the relevant day count is at
	 * most $maxDays (IFRS 15.63). Vacuously true when the expedient is not applied.
	 *
	 * @param array<string, mixed> $o The object.
	 * @param string $appliedKey The boolean expedient-applied flag.
	 * @param string $daysKey The day-count field.
	 * @param int $maxDays The inclusive upper bound in days.
	 *
	 * @return bool
	 */
	public static function expedientWithinDays(array $o, string $appliedKey, string $daysKey, int $maxDays): bool {
		if (CheckFields::isTrue($o, $appliedKey) === false) {
			return CheckFields::isBool($o, $appliedKey);
		}

		return TailCheckValues::numericPresent($o, $daysKey) && CheckFields::numericVal($o, $daysKey) <= (float)$maxDays;
	}//end expedientWithinDays()

	/**
	 * A one-year practical expedient is only applied when the amortisation period is at
	 * most $maxMonths months (IFRS 15.94). Vacuously true when not applied.
	 *
	 * @param array<string, mixed> $o The object.
	 * @param string $appliedKey The boolean expedient-applied flag.
	 * @param string $monthsKey The months field.
	 * @param int $maxMonths The inclusive upper bound in months.
	 *
	 * @return bool
	 */
	public static function expedientWithinMonths(array $o, string $appliedKey, string $monthsKey, int $maxMonths): bool {
		if (CheckFields::isTrue($o, $appliedKey) === false) {
			return CheckFields::isBool($o, $appliedKey);
		}

		return TailCheckValues::numericPresent($o, $monthsKey) && CheckFields::numericVal($o, $monthsKey) <= (float)$maxMonths;
	}//end expedientWithinMonths()

	/**
	 * A right-of-use asset and a lease liability are both recognised (and equal at
	 * commencement) per IFRS 16.22. Requires the lease structure.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	public static function rouAndLiabilityRecognised(array $o): bool {
		$lease = ($o['leaseRecognition'] ?? null);
		if (is_array($lease) === false
			|| is_numeric($lease['rouAsset'] ?? null) === false
			|| is_numeric($lease['leaseLiability'] ?? null) === false
		) {
			return false;
		}

		return (float)$lease['rouAsset'] > 0.0
			&& abs((float)$lease['rouAsset'] - (float)$lease['leaseLiability']) < 0.01;

	}//end rouAndLiabilityRecognised()

	/**
	 * The first-period lease interest equals the opening liability times the discount
	 * rate, evidencing a constant periodic rate (IFRS 16.37), at cent precision.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	public static function leaseInterestConstantRate(array $o): bool {
		$lease = ($o['leaseRecognition'] ?? null);
		if (is_array($lease) === false) {
			return false;
		}

		foreach (['openingLiability', 'discountRate', 'firstPeriodInterest'] as $key) {
			if (is_numeric($lease[$key] ?? null) === false) {
				return false;
			}
		}

		$expected = ((float)$lease['openingLiability'] * (float)$lease['discountRate']);
		return abs(round($expected, 2) - round((float)$lease['firstPeriodInterest'], 2)) < 0.01;
	}//end leaseInterestConstantRate()

	/**
	 * A short-term-lease exemption election is internally consistent: it is only
	 * elected when the term is at most 12 months and no purchase option is reasonably
	 * certain (ASC 842). Requires the short-term-lease structure.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	public static function shortTermLeaseConsistent(array $o): bool {
		$stl = ($o['shortTermLease'] ?? null);
		if (is_array($stl) === false
			|| is_numeric($stl['termMonths'] ?? null) === false
			|| self::isBoolValue(map: $stl, key: 'purchaseOptionLikely') === false
			|| self::isBoolValue(map: $stl, key: 'exemptionElected') === false
		) {
			return false;
		}

		$elected = in_array(($stl['exemptionElected'] ?? null), [true, 1, '1', 'true'], true);
		if ($elected === true) {
			return (float)$stl['termMonths'] <= 12.0
				&& in_array(($stl['purchaseOptionLikely'] ?? null), [false, 0, '0', 'false'], true);
		}

		return true;
	}//end shortTermLeaseConsistent()

	/**
	 * A nested map field under $key holds a boolean (or boolean-like) value.
	 *
	 * @param array<string, mixed> $map The nested map.
	 * @param string $key The field name.
	 *
	 * @return bool
	 */
	public static function isBoolValue(array $map, string $key): bool {
		return array_key_exists($key, $map) === true
			&& (is_bool($map[$key]) === true || in_array($map[$key], [0, 1, '0', '1', 'true', 'false'], true) === true);

	}//end isBoolValue()
}//end class
