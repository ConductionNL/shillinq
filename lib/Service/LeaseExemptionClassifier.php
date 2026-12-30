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

		$eligible = $this->eligible(policies: $policies, day: $day);
		// The sort is stable, so of two policies with the same date the later one wins.
		usort($eligible, fn (array $one, array $two): int => strcmp($this->effectiveDay(policy: $one), $this->effectiveDay(policy: $two)));

		if ($eligible === []) {
			return null;
		}

		return $eligible[(count($eligible) - 1)];
	}//end policyInEffect()

	/**
	 * The policies that have a date and have taken effect on a day.
	 *
	 * @param array<int,mixed> $policies The administration's policies.
	 * @param string           $day      The day, as Y-m-d.
	 *
	 * @return list<array<string,mixed>>
	 *
	 * @spec openspec/specs/bookkeeping-lease-exemptions/spec.md#req-le-005-policy-changes-and-overrides-are-auditable
	 */
	private function eligible(array $policies, string $day): array {
		return array_values(
			array_filter(
				$policies,
				fn (mixed $policy): bool => is_array($policy) === true && $this->effectiveOn(policy: $policy, day: $day) === true
			)
		);
	}//end eligible()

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

		$verdict = $this->unpoliced();
		if ($policy !== null) {
			$verdict = $this->verdict(lease: $lease, policy: $policy);
		}


		return $this->result(verdict: $verdict, policyId: $policyId);
	}//end classify()

	/**
	 * The classification when no policy is in effect at commencement.
	 *
	 * @return array{classification: string, rationale: string}
	 *
	 * @spec openspec/specs/bookkeeping-lease-exemptions/spec.md#req-le-005-policy-changes-and-overrides-are-auditable
	 */
	private function unpoliced(): array {
		return [
			'classification' => self::CAPITALISED,
			'rationale'      => 'No lease exemption policy is in effect at commencement; the lease is capitalised.',
		];
	}//end unpoliced()

	/**
	 * The classification and rationale the policy in effect gives the lease.
	 *
	 * @param array<string,mixed> $lease  The lease.
	 * @param array<string,mixed> $policy The policy in effect.
	 *
	 * @return array{classification: string, rationale: string}
	 *
	 * @spec openspec/specs/bookkeeping-lease-exemptions/spec.md#req-le-005-policy-changes-and-overrides-are-auditable
	 */
	private function verdict(array $lease, array $policy): array {
		if ($this->qualifiesShortTerm(lease: $lease, policy: $policy) === true) {
			return ['classification' => self::SHORT_TERM_EXEMPT, 'rationale' => $this->shortTermRationale(lease: $lease, policy: $policy)];
		}

		if ($this->qualifiesLowValue(lease: $lease, policy: $policy) === true) {
			return ['classification' => self::LOW_VALUE_EXEMPT, 'rationale' => $this->lowValueRationale(lease: $lease, policy: $policy)];
		}

		return ['classification' => self::CAPITALISED, 'rationale' => $this->capitalisedRationale(lease: $lease, policy: $policy)];
	}//end verdict()

	/**
	 * Why the short-term exemption applies.
	 *
	 * @param array<string,mixed> $lease  The lease.
	 * @param array<string,mixed> $policy The policy in effect.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/bookkeeping-lease-exemptions/spec.md#req-le-005-policy-changes-and-overrides-are-auditable
	 */
	private function shortTermRationale(array $lease, array $policy): string {
		return $this->prefix(policy: $policy).'IFRS 16.5 short-term exemption elected for '.(string) ($lease['assetClass'] ?? '')
			.'; non-cancellable term '.$this->term(lease: $lease).' months, no purchase option.';
	}//end shortTermRationale()

	/**
	 * Why the low-value exemption applies.
	 *
	 * @param array<string,mixed> $lease  The lease.
	 * @param array<string,mixed> $policy The policy in effect.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/bookkeeping-lease-exemptions/spec.md#req-le-005-policy-changes-and-overrides-are-auditable
	 */
	private function lowValueRationale(array $lease, array $policy): string {
		return $this->prefix(policy: $policy).'IFRS 16.6 low-value exemption elected for '.(string) ($lease['assetClass'] ?? '')
			.'; fair value when new '.$this->amount(value: $lease['assetFairValueWhenNew'])
			.' within the threshold of '.$this->amount(value: $policy['lowValueThreshold']).'.';
	}//end lowValueRationale()

	/**
	 * Why no exemption applies.
	 *
	 * @param array<string,mixed> $lease  The lease.
	 * @param array<string,mixed> $policy The policy in effect.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/bookkeeping-lease-exemptions/spec.md#req-le-005-policy-changes-and-overrides-are-auditable
	 */
	private function capitalisedRationale(array $lease, array $policy): string {
		return $this->prefix(policy: $policy).'no exemption applies to this '.(string) ($lease['assetClass'] ?? '').' lease; it is capitalised.';
	}//end capitalisedRationale()

	/**
	 * The opening of every rationale: which policy, effective when.
	 *
	 * @param array<string,mixed> $policy The policy in effect.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/bookkeeping-lease-exemptions/spec.md#req-le-005-policy-changes-and-overrides-are-auditable
	 */
	private function prefix(array $policy): string {
		return 'Policy '.($this->policyId(policy: $policy) ?? '(unnamed)').' effective '.$this->effectiveDay(policy: $policy).': ';
	}//end prefix()

	/**
	 * The lease's non-cancellable term in months.
	 *
	 * @param array<string,mixed> $lease The lease.
	 *
	 * @return int
	 *
	 * @spec openspec/specs/bookkeeping-lease-exemptions/spec.md#req-le-005-policy-changes-and-overrides-are-auditable
	 */
	private function term(array $lease): int {
		return (int) ($lease['nonCancellableTermMonths'] ?? 0);
	}//end term()

	/**
	 * The day a policy takes effect, as Y-m-d, or an empty string.
	 *
	 * @param array<string,mixed> $policy The policy.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/bookkeeping-lease-exemptions/spec.md#req-le-005-policy-changes-and-overrides-are-auditable
	 */
	private function effectiveDay(array $policy): string {
		return substr(trim((string) ($policy['policyEffectiveDate'] ?? '')), 0, 10);
	}//end effectiveDay()

	/**
	 * Whether a policy has a date and has taken effect on the given day.
	 *
	 * @param array<string,mixed> $policy The policy.
	 * @param string              $day    The day, as Y-m-d.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/bookkeeping-lease-exemptions/spec.md#req-le-005-policy-changes-and-overrides-are-auditable
	 */
	private function effectiveOn(array $policy, string $day): bool {
		$effective = $this->effectiveDay(policy: $policy);

		return $effective !== '' && $effective <= $day;
	}//end effectiveOn()

	/**
	 * The operator's own classification, kept when the lease is marked as an override with a rationale.
	 *
	 * @param array<string,mixed> $lease    The LeaseContract.
	 * @param string|null         $policyId The policy in effect, for the audit trail.
	 *
	 * @return array{classification:string,classificationRationale:string,exemptionPolicy:?string,overridden:bool}|null
	 *
	 * @spec openspec/specs/bookkeeping-lease-exemptions/spec.md#req-le-005-policy-changes-and-overrides-are-auditable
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
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/bookkeeping-lease-exemptions/spec.md#req-le-005-policy-changes-and-overrides-are-auditable
	 */
	private function qualifiesShortTerm(array $lease, array $policy): bool {
		$term = $this->term(lease: $lease);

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
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/bookkeeping-lease-exemptions/spec.md#req-le-005-policy-changes-and-overrides-are-auditable
	 */
	private function qualifiesLowValue(array $lease, array $policy): bool {
		$value     = $lease['assetFairValueWhenNew'] ?? null;
		$threshold = $policy['lowValueThreshold'] ?? null;
		if (is_numeric($value) === false || is_numeric($threshold) === false) {
			return false;
		}

		return $this->term(lease: $lease) <= self::LOW_VALUE_MAX_MONTHS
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
	 *
	 * @spec openspec/specs/bookkeeping-lease-exemptions/spec.md#req-le-005-policy-changes-and-overrides-are-auditable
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
	 *
	 * @spec openspec/specs/bookkeeping-lease-exemptions/spec.md#req-le-005-policy-changes-and-overrides-are-auditable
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
	 *
	 * @spec openspec/specs/bookkeeping-lease-exemptions/spec.md#req-le-005-policy-changes-and-overrides-are-auditable
	 */
	private function amount(mixed $value): string {
		return number_format((float) $value, 2, '.', '');

	}//end amount()

	/**
	 * A classification result that was derived from the policy.
	 *
	 * @param array{classification: string, rationale: string} $verdict  The classification and its audit rationale.
	 * @param string|null                                      $policyId The policy applied.
	 *
	 * @return array{classification:string,classificationRationale:string,exemptionPolicy:?string,overridden:bool}
	 *
	 * @spec openspec/specs/bookkeeping-lease-exemptions/spec.md#req-le-005-policy-changes-and-overrides-are-auditable
	 */
	private function result(array $verdict, ?string $policyId): array {
		return [
			'classification'          => $verdict['classification'],
			'classificationRationale' => $verdict['rationale'],
			'exemptionPolicy'         => $policyId,
			'overridden'              => false,
		];
	}//end result()
}//end class
