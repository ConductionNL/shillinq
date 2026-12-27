<?php

/**
 * WMO Compliance Calculator
 *
 * Pure-logic helper for the Wet Markt en Overheid (Mededingingswet hfd. 4b)
 * commercial-activity bookkeeping capability. Holds the side-effect-free
 * arithmetic that the WMO services apply after fetching GL + CommercialActivity
 * + AllocationRule data via the OpenRegister ObjectService: computing the
 * integrale kostprijs from its six statutory components (REQ-WMO-002), deriving
 * the kostprijs per eenheid and the Art. 25i compliance flag, splitting a
 * transaction across publieke/commerciële sub-administraties per the geldende
 * OverheadDistributionRule (REQ-WMO-003), the kostendekkingsratio for the
 * jaarrekening-bijlage (REQ-WMO-004), and the stale-activity review trigger
 * (REQ-WMO-001c). All money arithmetic is performed in integer cents to avoid
 * IEEE-754 equality drift, mirroring TrialBalanceCalculator and BalanceGuard.
 *
 * @category Service
 * @package  OCA\Shillinq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bookkeeping-market-government-separation/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service;

use OCA\Shillinq\Support\Cents;

/**
 * Side-effect-free WMO compliance arithmetic helper.
 *
 * No OpenRegister dependency: every method takes plain arrays/scalars and
 * returns plain arrays/scalars so the logic is unit-testable in isolation. The
 * scheduled IKP runner, the allocation splitter and the jaarrekening exporter
 * wire this helper to live GL + register data via the ObjectService.
 *
 * @spec openspec/specs/bookkeeping-market-government-separation/spec.md
 */
class WmoComplianceCalculator {
	/**
	 * Number of days after which a commercial activity is due for annual review.
	 *
	 * @var int
	 */
	public const REVIEW_INTERVAL_DAYS = 365;

	/**
	 * Convert a money amount to integer cents (precision rule).
	 *
	 * @param mixed $amount Money amount (float|int|numeric-string|null).
	 *
	 * @return int Amount in whole cents.
	 *
	 * @spec openspec/specs/bookkeeping-market-government-separation/spec.md
	 */
	public function toCents(mixed $amount): int {
		return Cents::fromEuros(amount: $amount);
	}//end toCents()

	/**
	 * Convert integer cents back to a float money amount.
	 *
	 * @param int $cents Amount in whole cents.
	 *
	 * @return float Money amount.
	 *
	 * @spec openspec/specs/bookkeeping-market-government-separation/spec.md
	 */
	public function fromCents(int $cents): float {
		return ($cents / 100);
	}//end fromCents()

	/**
	 * Split a transaction amount across sub-administraties per allocation ratios (REQ-WMO-003).
	 *
	 * Applies each ratio to the original amount in integer cents, then assigns any
	 * rounding remainder to the largest split so the split amounts sum exactly to
	 * the original (no cent is lost or created). Ratios are expected to sum to 1.0;
	 * the method does not renormalise but does conserve the total.
	 *
	 * @param float $originalAmount The total amount to split, in EUR.
	 * @param array<int,array<string,mixed>> $ruleTargets Allocation targets, each with a
	 *                                                    kostendrager, ratio and optional
	 *                                                    dimensie/grootboek.
	 *
	 * @return array<int,array<string,mixed>> The split lines with conserved amounts.
	 *
	 * @spec openspec/specs/bookkeeping-market-government-separation/spec.md
	 */
	public function splitTransaction(float $originalAmount, array $ruleTargets): array {
		$originalCents = $this->toCents(amount: $originalAmount);
		$targets = array_values($ruleTargets);
		$cents = array_map(static fn ($target): int => (int)round($originalCents * (float)($target['ratio'] ?? 0)), $targets);
		$splits = array_map(fn ($target, int $amountCents): array => $this->splitLine(target: $target, cents: $amountCents), $targets, $cents);

		// Conserve the total: push any rounding remainder onto the largest split.
		$remainder = ($originalCents - array_sum($cents));
		if ($remainder !== 0 && $splits !== []) {
			$largestIndex = $this->largestIndex(cents: $cents);
			$correctedCents = ($this->toCents(amount: $splits[$largestIndex]['amount']) + $remainder);
			$splits[$largestIndex]['amount'] = $this->fromCents(cents: $correctedCents);
		}

		return $splits;
	}//end splitTransaction()

	/**
	 * One split line of an allocation target.
	 *
	 * @param mixed $target The allocation target.
	 * @param int   $cents  The target's share in cents.
	 *
	 * @return array<string,mixed> The split line.
	 */
	private function splitLine(mixed $target, int $cents): array {
		return [
			'costObject' => (string)($target['costObject'] ?? ''),
			'ratio' => (float)($target['ratio'] ?? 0),
			'amount' => $this->fromCents(cents: $cents),
			'generalLedger' => ($target['generalLedger'] ?? null),
			'dimension' => (string)($target['dimension'] ?? ''),
		];

	}//end splitLine()

	/**
	 * The index of the first largest share; the first index when no share is above -1 cent.
	 *
	 * @param list<int> $cents The shares in cents.
	 *
	 * @return int The index.
	 */
	private function largestIndex(array $cents): int {
		$largestIndex = 0;
		$largestCents = -1;
		foreach ($cents as $index => $share) {
			if ($share > $largestCents) {
				$largestCents = $share;
				$largestIndex = $index;
			}
		}

		return $largestIndex;

	}//end largestIndex()

	/**
	 * Verify split amounts conserve the original transaction total to the cent.
	 *
	 * @param float $originalAmount The original transaction amount in EUR.
	 * @param array<int,array<string,mixed>> $splits The split lines.
	 *
	 * @return bool True when the split amounts sum exactly to the original.
	 *
	 * @spec openspec/specs/bookkeeping-market-government-separation/spec.md
	 */
	public function splitsAreBalanced(float $originalAmount, array $splits): bool {
		$sum = 0;
		foreach ($splits as $split) {
			$sum += $this->toCents(amount: ($split['amount'] ?? 0));
		}

		return ($sum === $this->toCents(amount: $originalAmount));
	}//end splitsAreBalanced()

	/**
	 * Compute the kostendekkingsratio for the jaarrekening-bijlage (REQ-WMO-004).
	 *
	 * Ratio = omzet / integrale kostprijs, expressed as a percentage. An activity
	 * is Art. 25i compliant when the ratio is >= 100%. A zero (or non-positive)
	 * integrale kostprijs yields a 0.0 ratio and a non-compliant verdict rather
	 * than a division by zero.
	 *
	 * @param float $revenue Annual revenue from customer billings in EUR.
	 * @param float $integralCostPrice The definitief IKP total in EUR.
	 *
	 * @return array{ratio: float, compliant: bool} The coverage ratio and compliance verdict.
	 *
	 * @spec openspec/specs/bookkeeping-market-government-separation/spec.md
	 */
	public function kostendekkingsratio(float $revenue, float $integralCostPrice): array {
		$costPriceCents = $this->toCents(amount: $integralCostPrice);
		if ($costPriceCents <= 0) {
			return [
				'ratio' => 0.0,
				'compliant' => false,
			];
		}

		$ratio = round((($this->toCents(amount: $revenue) / $costPriceCents) * 100), 2);

		return [
			'ratio' => $ratio,
			'compliant' => ($ratio >= 100.0),
		];

	}//end kostendekkingsratio()

	/**
	 * Determine whether a commercial activity is due for annual review (REQ-WMO-001c).
	 *
	 * An activity is due when its lastReviewedAt is null (never reviewed) or more
	 * than REVIEW_INTERVAL_DAYS old relative to the reference date. Unparseable
	 * timestamps are treated as due so a malformed record is never silently
	 * skipped from the compliance review cycle.
	 *
	 * @param string|null $lastReviewedAt The ISO-8601 last-review timestamp (or null).
	 * @param string $referenceDate The ISO-8601 reference date (e.g. today).
	 *
	 * @return bool True when an annual review task should be generated.
	 *
	 * @spec openspec/specs/bookkeeping-market-government-separation/spec.md
	 */
	public function reviewIsDue(?string $lastReviewedAt, string $referenceDate): bool {
		if ($lastReviewedAt === null || trim($lastReviewedAt) === '') {
			return true;
		}

		$last = strtotime($lastReviewedAt);
		$ref = strtotime($referenceDate);
		if ($last === false || $ref === false) {
			return true;
		}

		$ageDays = (int)floor((($ref - $last) / 86400));

		return ($ageDays > self::REVIEW_INTERVAL_DAYS);
	}//end reviewIsDue()
}//end class
