<?php

/**
 * GASB Conditions
 *
 * The conditions the GASB rules evaluate on a government's financial
 * statement: major-fund flags, the GASB 84 fiduciary fund types, the single
 * lease model, lease and SBITA recognition, the short-term exception and the
 * budgetary comparison in required supplementary information. Moved out of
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
 * Evaluates the GASB conditions on a government's financial statement.
 *
 * @spec openspec/specs/bookkeeping-rule-engine/spec.md
 */
final class GasbConditions {

	/**
	 * The GASB 84 four fiduciary fund types.
	 *
	 * @var array<int, string>
	 */
	private const GASB84_FUND_TYPES = [
		'pensionTrust',
		'investmentTrust',
		'privatePurposeTrust',
		'custodial',
	];

	/**
	 * Every fund's declared major flag is internally consistent with the GASB 34 test:
	 * the general fund is always major; any other fund is major iff its element is at
	 * least 10% of its category total AND at least 5% of the combined total. Requires
	 * at least one fund row.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	public static function majorFundFlagsConsistent(array $o): bool {
		$rows = PublicSectorRows::rows($o, 'funds');
		if ($rows === null) {
			return false;
		}

		foreach ($rows as $row) {
			if (CheckFields::isTrue($row, 'isGeneralFund') === true) {
				if (CheckFields::isTrue($row, 'major') === false) {
					return false;
				}

				continue;
			}

			$shouldBeMajor = (PublicSectorRows::num($row, 'categoryPercent') >= 10.0
				&& PublicSectorRows::num($row, 'combinedPercent') >= 5.0);
			if (CheckFields::isTrue($row, 'major') !== $shouldBeMajor) {
				return false;
			}
		}

		return true;
	}//end majorFundFlagsConsistent()

	/**
	 * Fiduciary funds are reported under the four GASB 84 fund types: every fiduciary
	 * fund row carries one of the allowed types and all four types are represented.
	 * Requires at least one row.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	public static function fiduciaryFundTypesValid(array $o): bool {
		$rows = PublicSectorRows::rows($o, 'fiduciaryFunds');
		if ($rows === null) {
			return false;
		}

		$allowed = array_map('strtolower', self::GASB84_FUND_TYPES);
		$seen = [];
		foreach ($rows as $row) {
			$type = strtolower(trim((string)($row['fundType'] ?? '')));
			if (in_array($type, $allowed, true) === false) {
				return false;
			}

			$seen[$type] = true;
		}

		return count($seen) === count($allowed);
	}//end fiduciaryFundTypesValid()

	/**
	 * Every lease row is on the single (financing) lease model — no operating-vs-capital
	 * distinction. Requires at least one lease row.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	public static function singleLeaseModel(array $o): bool {
		$rows = PublicSectorRows::rows($o, 'leases');
		if ($rows === null) {
			return false;
		}

		foreach ($rows as $row) {
			if (CheckFields::isTrue($row, 'singleModel') === false) {
				return false;
			}
		}

		return true;
	}//end singleLeaseModel()

	/**
	 * Every non-short-term lease ('leases') / SBITA ('sbitas') row recognizes a liability
	 * at present value and an intangible right-of-use asset; short-term ones are exempt.
	 * The liability field differs per list (leaseLiability vs subscriptionLiability).
	 * Requires at least one row.
	 *
	 * @param array<string, mixed> $o The object.
	 * @param string $key The list field name ('leases' or 'sbitas').
	 *
	 * @return bool
	 */
	public static function gasbLessRecognition(array $o, string $key): bool {
		$rows = PublicSectorRows::rows($o, $key);
		if ($rows === null) {
			return false;
		}

		$liabilityKey = 'leaseLiability';
		if ($key === 'sbitas') {
			$liabilityKey = 'subscriptionLiability';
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
			if ($expected === null || abs(PublicSectorRows::num($row, $liabilityKey) - $expected) > 1.0) {
				return false;
			}

			if (PublicSectorRows::num($row, 'rightOfUseAsset') <= 0.0
				|| CheckFields::isTrue($row, 'intangibleRouAsset') === false
			) {
				return false;
			}
		}

		return true;
	}//end gasbLessRecognition()

	/**
	 * Every short-term row in the list under $key (max possible term of 12 months or
	 * less) is excluded from recognition: no liability/asset is capitalised and it is
	 * flagged short-term. Long-term rows are ignored. The exception is satisfied even
	 * when no short-term row exists (vacuously). The liability field differs per list.
	 *
	 * @param array<string, mixed> $o The object.
	 * @param string $key The list field name ('leases' or 'sbitas').
	 *
	 * @return bool
	 */
	public static function shortTermExceptionApplied(array $o, string $key): bool {
		$rows = PublicSectorRows::rows($o, $key);
		if ($rows === null) {
			return false;
		}

		$liabilityKey = 'leaseLiability';
		if ($key === 'sbitas') {
			$liabilityKey = 'subscriptionLiability';
		}


		foreach ($rows as $row) {
			if (PublicSectorRows::isShortTerm($row) === false) {
				continue;
			}

			if (PublicSectorRows::num($row, $liabilityKey) !== 0.0 || PublicSectorRows::num($row, 'rightOfUseAsset') !== 0.0) {
				return false;
			}
		}

		return true;
	}//end shortTermExceptionApplied()

	/**
	 * The budgetary comparison is presented as RSI with at least two variance columns and
	 * a non-empty significant-variance note.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	public static function budgetaryComparisonRsi(array $o): bool {
		$bc = ($o['budgetaryComparison'] ?? null);
		if (is_array($bc) === false) {
			return false;
		}

		$columns = ($bc['varianceColumns'] ?? null);
		if (is_array($columns) === false || count($columns) < 2) {
			return false;
		}

		return CheckFields::isTrue($bc, 'presentedAsRsi') === true
			&& trim((string)($bc['significantVarianceNote'] ?? '')) !== '';

	}//end budgetaryComparisonRsi()
}//end class
