<?php

/**
 * Lease Threshold Reconciliation
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The note a lease disclosure carries when the low-value threshold changed:
 * which threshold applied from which date, and that leases that began earlier
 * keep the threshold in force at their commencement (REQ-LE-005).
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
 * @spec openspec/specs/bookkeeping-lease-exemptions/spec.md#req-le-005-policy-changes-and-overrides-are-auditable
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service;


/**
 * Builds the reconciliation note of the low-value threshold over the exemption policies.
 *
 * @spec openspec/specs/bookkeeping-lease-exemptions/spec.md#req-le-005-policy-changes-and-overrides-are-auditable
 */
class LeaseThresholdReconciliation {

	/**
	 * The reconciliation note, or an empty string when the threshold never changed.
	 *
	 * @param list<array<string,mixed>> $policies The administration's LeasePortfolioExemption records.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/bookkeeping-lease-exemptions/spec.md#req-le-005-policy-changes-and-overrides-are-auditable
	 */
	public function note(array $policies): string {
		$steps = $this->steps(policies: $policies);
		if (count($steps) < 2) {
			return '';
		}

		$parts = array_map(
			static fn (array $step): string => number_format($step['threshold'], 0, '.', ',').' from '.$step['from'],
			$steps
		);

		return 'Low-value threshold reconciliation: '.implode(', then ', $parts)
			.'. Leases that began before a change keep the threshold in force at their commencement.';
	}//end note()

	/**
	 * The note of the stored exemption policy rows, which may be objects or arrays.
	 *
	 * @param iterable<mixed> $rows The rows a findAll() returned.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/bookkeeping-lease-exemptions/spec.md#req-le-005-policy-changes-and-overrides-are-auditable
	 */
	public function noteFrom(iterable $rows): string {
		$policies = [];
		foreach ($rows as $row) {
			$policy = $row;
			if (is_object($row) === true && method_exists($row, 'jsonSerialize') === true) {
				$policy = $row->jsonSerialize();
			}

			if (is_array($policy) === true) {
				$policies[] = $policy;
			}
		}

		return $this->note(policies: $policies);
	}//end noteFrom()

	/**
	 * The dated thresholds in order, with a repeated threshold folded into the one before it.
	 *
	 * @param list<array<string,mixed>> $policies The policy records.
	 *
	 * @return list<array{from:string,threshold:float}>
	 *
	 * @spec openspec/specs/bookkeeping-lease-exemptions/spec.md#req-le-005-policy-changes-and-overrides-are-auditable
	 */
	private function steps(array $policies): array {
		$dated = $this->datedThresholds(policies: $policies);
		ksort($dated);

		$steps = [];
		foreach ($dated as $from => $threshold) {
			if ($steps !== [] && end($steps)['threshold'] === $threshold) {
				continue;
			}

			$steps[] = ['from' => (string) $from, 'threshold' => $threshold];
		}

		return $steps;
	}//end steps()

	/**
	 * The threshold each policy sets, keyed by the day it takes effect.
	 *
	 * @param list<array<string,mixed>> $policies The policy records.
	 *
	 * @return array<string,float>
	 *
	 * @spec openspec/specs/bookkeeping-lease-exemptions/spec.md#req-le-005-policy-changes-and-overrides-are-auditable
	 */
	private function datedThresholds(array $policies): array {
		$dated = [];
		foreach ($policies as $policy) {
			$from = substr((string) ($policy['policyEffectiveDate'] ?? ''), 0, 10);
			if ($from !== '' && isset($policy['lowValueThreshold']) === true) {
				$dated[$from] = (float) $policy['lowValueThreshold'];
			}
		}

		return $dated;
	}//end datedThresholds()
}//end class
