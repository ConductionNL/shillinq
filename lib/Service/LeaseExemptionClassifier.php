<?php

/**
 * Lease Exemption Classifier
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Derives a lease's IFRS 16 classification from the administration's
 * portfolio exemption policy (REQ-LE-001 to REQ-LE-003, REQ-LE-005): the
 * policy in effect at the lease's commencement date decides whether the
 * short-term (IFRS 16.5) or low-value (IFRS 16.6) exemption applies to the
 * lease's asset class. A lease the operator marked as an override keeps its
 * own classification, as long as it carries a rationale.
 *
 * Pure: it reads only the arrays it is given, so the caller loads the
 * lease and the policies and saves the result.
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
 * @spec openspec/specs/bookkeeping-lease-exemptions/spec.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service;

/**
 * Classifies a lease against the exemption policy in effect at its commencement.
 *
 * @spec openspec/specs/bookkeeping-lease-exemptions/spec.md
 */
class LeaseExemptionClassifier {

	/**
	 * IFRS 16.5 short-term exemption.
	 *
	 * @var string
	 */
	public const SHORT_TERM_EXEMPT = 'short-term-exempt';

	/**
	 * IFRS 16.6 low-value exemption.
	 *
	 * @var string
	 */
	public const LOW_VALUE_EXEMPT = 'low-value-exempt';

	/**
	 * A lease recognised on the balance sheet.
	 *
	 * @var string
	 */
	public const CAPITALISED = 'IFRS16-capitalised';

	/**
	 * The longest non-cancellable term, in months, a short-term lease may have (IFRS 16.5).
	 *
	 * @var integer
	 */
	private const SHORT_TERM_MAX_MONTHS = 12;

	/**
	 * The longest term, in months, the spec allows a low-value lease (REQ-LE-003).
	 *
	 * @var integer
	 */
	private const LOW_VALUE_MAX_MONTHS = 60;

	/**
	 * The policy in effect on a date: the one with the latest effective date on or before it.
	 *
	 * A later policy supersedes an earlier one from its own effective date, so a
	 * lease that commenced before the change keeps the earlier policy (REQ-LE-005).
	 *
	 * @param array<int,array<string,mixed>> $policies The administration's LeasePortfolioExemption records.
	 * @param string                         $date     The date to look up, as Y-m-d.
	 *
	 * @return array<string,mixed>|null The policy, or null when none is in effect yet.
	 *
	 * @spec openspec/specs/bookkeeping-lease-exemptions/spec.md#req-le-005-policy-changes-and-overrides-are-auditable
	 */
	public function policyInEffect(array $policies, string $date): ?array {
		$day = substr(trim($date), 0, 10);
		if ($day === '') {
			return null;
		}

		$found     = null;
		$foundDate = '';
		foreach ($policies as $policy) {
			if (is_array($policy) === false) {
				continue;
			}

			$effective = substr(trim((string) ($policy['policyEffectiveDate'] ?? '')), 0, 10);
			if ($effective === '' || $effective > $day || $effective < $foundDate) {
				continue;
			}

			$found     = $policy;
			$foundDate = $effective;
		}

		return $found;

	}//end policyInEffect()

	/**
	 * The policy a new policy supersedes: the one with the latest effective date before it.
	 *
	 * @param array<int,array<string,mixed>> $policies  The administration's policies, the new one included or not.
	 * @param array<string,mixed>            $newPolicy The policy that was just saved.
	 *
	 * @return array<string,mixed>|null The earlier policy, or null for the first policy.
	 *
	 * @spec openspec/specs/bookkeeping-lease-exemptions/spec.md#req-le-005-policy-changes-and-overrides-are-auditable
	 */
	public function supersededPolicy(array $policies, array $newPolicy): ?array {
		$newId = $this->policyId(policy: $newPolicy);
		$day   = substr(trim((string) ($newPolicy['policyEffectiveDate'] ?? '')), 0, 10);
		if ($day === '') {
			return null;
		}

		$earlier = array_filter(
			$policies,
			fn (mixed $policy): bool => is_array($policy) === true
				&& $this->policyId(policy: $policy) !== $newId
				&& substr(trim((string) ($policy['policyEffectiveDate'] ?? '')), 0, 10) < $day
		);

		$previousDay = date('Y-m-d', (int) strtotime($day.' -1 day'));

		return $this->policyInEffect(policies: array_values($earlier), date: $previousDay);
	}//end supersededPolicy()

	/**
	 * The classification the policy gives a lease, with its audit rationale.
	 *
	 * @param array<string,mixed>            $lease    The LeaseContract.
	 * @param array<int,array<string,mixed>> $policies The administration's LeasePortfolioExemption records.
	 *
	 * @return array{classification:string,classificationRationale:string,exemptionPolicy:?string,overridden:bool}
	 *
	 * @spec openspec/specs/bookkeeping-lease-exemptions/spec.md#req-le-002-short-term-exemption-ifrs-165-applies-to-leases-with-non-cancellable-term-12-months
	 */
	public function classify(array $lease, array $policies): array {
		$policy   = $this->policyInEffect(policies: $policies, date: (string) ($lease['commencementDate'] ?? ''));
		$policyId = $this->policyId(policy: $policy);

		$override = $this->override(lease: $lease, policyId: $policyId);
		if ($override !== null) {
			return $override;
		}

		if ($policy === null) {
			return $this->result(
				classification: self::CAPITALISED,
				rationale: 'No lease exemption policy is in effect at commencement; the lease is capitalised.',
				policyId: null
			);
		}

		$assetClass = (string) ($lease['assetClass'] ?? '');
		$term       = (int) ($lease['nonCancellableTermMonths'] ?? 0);
		$prefix     = 'Policy '.($policyId ?? '(unnamed)').' effective '.substr((string) $policy['policyEffectiveDate'], 0, 10).': ';

		if ($this->qualifiesShortTerm(lease: $lease, policy: $policy, term: $term) === true) {
			return $this->result(
				classification: self::SHORT_TERM_EXEMPT,
				rationale: $prefix.'IFRS 16.5 short-term exemption elected for '.$assetClass.'; non-cancellable term '.$term.' months, no purchase option.',
				policyId: $policyId
			);
		}

		if ($this->qualifiesLowValue(lease: $lease, policy: $policy, term: $term) === true) {
			return $this->result(
				classification: self::LOW_VALUE_EXEMPT,
				rationale: $prefix.'IFRS 16.6 low-value exemption elected for '.$assetClass.'; fair value when new '
					.$this->amount(value: $lease['assetFairValueWhenNew']).' within the threshold of '
					.$this->amount(value: $policy['lowValueThreshold']).'.',
				policyId: $policyId
			);
		}

		return $this->result(
			classification: self::CAPITALISED,
			rationale: $prefix.'no exemption applies to this '.$assetClass.' lease; it is capitalised.',
			policyId: $policyId
		);

	}//end classify()

	/**
	 * The operator's own classification, kept when the lease is marked as an override with a rationale.
	 *
	 * @param array<string,mixed> $lease    The LeaseContract.
	 * @param string|null         $policyId The policy in effect, for the audit trail.
	 *
	 * @return array{classification:string,classificationRationale:string,exemptionPolicy:?string,overridden:bool}|null
	 */
	private function override(array $lease, ?string $policyId): ?array {
		$classification = (string) ($lease['classification'] ?? '');
		$rationale      = trim((string) ($lease['classificationRationale'] ?? ''));
		if (($lease['classificationOverride'] ?? false) !== true || $classification === '' || $rationale === '') {
			return null;
		}

		return [
			'classification'          => $classification,
			'classificationRationale' => $rationale,
			'exemptionPolicy'         => $policyId,
			'overridden'              => true,
		];

	}//end override()

	/**
	 * Whether the short-term exemption applies: elected for the class, term of at most 12 months, no purchase option.
	 *
	 * @param array<string,mixed> $lease  The LeaseContract.
	 * @param array<string,mixed> $policy The policy in effect.
	 * @param int                 $term   The non-cancellable term in months.
	 *
	 * @return bool
	 */
	private function qualifiesShortTerm(array $lease, array $policy, int $term): bool {
		return $term > 0
			&& $term <= self::SHORT_TERM_MAX_MONTHS
			&& ($lease['purchaseOption'] ?? false) !== true
			&& $this->elected(byClass: $policy['shortTermByClass'] ?? null, assetClass: (string) ($lease['assetClass'] ?? '')) === true;

	}//end qualifiesShortTerm()

	/**
	 * Whether the low-value exemption applies: elected for the class, fair value within the threshold, term of at most 5 years.
	 *
	 * @param array<string,mixed> $lease  The LeaseContract.
	 * @param array<string,mixed> $policy The policy in effect.
	 * @param int                 $term   The non-cancellable term in months.
	 *
	 * @return bool
	 */
	private function qualifiesLowValue(array $lease, array $policy, int $term): bool {
		$value     = $lease['assetFairValueWhenNew'] ?? null;
		$threshold = $policy['lowValueThreshold'] ?? null;
		if (is_numeric($value) === false || is_numeric($threshold) === false) {
			return false;
		}

		return $term <= self::LOW_VALUE_MAX_MONTHS
			&& (int) round((float) $value * 100) <= (int) round((float) $threshold * 100)
			&& $this->elected(byClass: $policy['lowValueByClass'] ?? null, assetClass: (string) ($lease['assetClass'] ?? '')) === true;

	}//end qualifiesLowValue()

	/**
	 * Whether a per-class election map elects the exemption for an asset class.
	 *
	 * Accepts true/false and yes/no, and the plural class name the spec uses (vehicles) next to the schema's (vehicle).
	 *
	 * @param mixed  $byClass    The election map from the policy.
	 * @param string $assetClass The lease's asset class.
	 *
	 * @return bool
	 */
	private function elected(mixed $byClass, string $assetClass): bool {
		if (is_array($byClass) === false || $assetClass === '') {
			return false;
		}

		$election = $byClass[$assetClass] ?? $byClass[$assetClass.'s'] ?? false;
		if (is_string($election) === true) {
			return in_array(strtolower(trim($election)), ['yes', 'true'], true);
		}

		return $election === true;

	}//end elected()

	/**
	 * The id a policy record is known by.
	 *
	 * @param array<string,mixed>|null $policy The policy, or null.
	 *
	 * @return string|null
	 */
	private function policyId(?array $policy): ?string {
		if ($policy === null) {
			return null;
		}

		$self = $policy['@self'] ?? [];
		foreach ([$self['id'] ?? null, $policy['id'] ?? null, $policy['uuid'] ?? null, $self['slug'] ?? null] as $candidate) {
			if (is_scalar($candidate) === true && trim((string) $candidate) !== '') {
				return trim((string) $candidate);
			}
		}

		return null;

	}//end policyId()

	/**
	 * A money amount as text with two decimals.
	 *
	 * @param mixed $value The amount.
	 *
	 * @return string
	 */
	private function amount(mixed $value): string {
		return number_format((float) $value, 2, '.', '');

	}//end amount()

	/**
	 * A classification result that was derived from the policy.
	 *
	 * @param string      $classification The classification.
	 * @param string      $rationale      The audit rationale.
	 * @param string|null $policyId       The policy applied.
	 *
	 * @return array{classification:string,classificationRationale:string,exemptionPolicy:?string,overridden:bool}
	 */
	private function result(string $classification, string $rationale, ?string $policyId): array {
		return [
			'classification'          => $classification,
			'classificationRationale' => $rationale,
			'exemptionPolicy'         => $policyId,
			'overridden'              => false,
		];

	}//end result()
}//end class
