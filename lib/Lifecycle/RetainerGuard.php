<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

/**
 * Retainer Billing Lifecycle Guard
 *
 * ADR-031 exception-path lifecycle guards for the retainer-billing-engine
 * registers (RetainerPool, RetainerDrawdown, RetainerTrueUp). The bulk of the
 * retainer model is declarative (schema metadata + x-openregister-lifecycle +
 * x-openregister-aggregations). A small set of preconditions require
 * cross-record / cross-field lookups that OpenRegister's declarative `requires:`
 * clause cannot yet express; those are referenced from the schema lifecycle
 * transitions and implemented here:
 *
 *  - canActivatePool():       a RetainerPool may only activate when no other
 *                             active/draft pool overlaps its effective period for
 *                             the same (clientId, projectId) pair (REQ-RETN-001).
 *  - canMaterializeDrawdown(): a drawdown may only materialize when its
 *                             drawdownAmount equals hoursOrAmount × the pool's
 *                             configured retainerRate — the immutability control
 *                             that keeps pool consumption separate from the
 *                             timesheet rate (REQ-RETN-002, design D2).
 *  - canApproveTrueUp():      a RetainerTrueUp may only be approved when an
 *                             approver identity is recorded (REQ-RETN-011). The
 *                             retainer:approve-true-up permission is enforced at
 *                             the controller layer; this guard fails closed on a
 *                             missing approver.
 *
 * ADR-031 exception reason: non-overlapping-period detection and the drawdown
 * rate-immutability cross-lookup are not yet expressible in the declarative
 * lifecycle DSL. When the engine gains those capabilities, replace these
 * references with declarative conditions and delete this file. ADR-022: object
 * reads use the real OpenRegister ObjectService API (setRegister/setSchema/
 * findAll) only — never findObject/createFromArray/deleteFromId.
 *
 * @category Lifecycle
 * @package  OCA\Shillinq\Lifecycle
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/retainer-billing-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\Lifecycle;

use OCA\Shillinq\Support\RegisterSlug;
use OCA\Shillinq\Util\ObjectIdentifier;
use OCA\Shillinq\Util\ObjectRows;
use OCP\IAppConfig;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;

/**
 * Lifecycle precondition guards for the retainer-billing-engine registers.
 *
 * Referenced from the register.d fragment schema lifecycle transitions
 * (RetainerPool.activate, RetainerDrawdown.materialize, RetainerTrueUp.approve)
 * as OCA\Shillinq\Lifecycle\RetainerGuard::<method>. Every guard fails closed:
 * any exception or malformed input denies the transition (CWE-863).
 *
 * @spec openspec/specs/retainer-billing-management/spec.md
 */
class RetainerGuard {
	/**
	 * Construct the guard with DI dependencies.
	 *
	 * @param IAppConfig $appConfig App config for the register slug.
	 * @param LoggerInterface $logger Logger for fail-closed diagnostics.
	 * @param ObjectServiceInterface $objectService OpenRegister's object service, injected per ADR-083.
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly LoggerInterface $logger,
		private readonly ObjectServiceInterface $objectService,
	) {
	}//end __construct()

	/**
	 * Returns true iff the RetainerPool may be activated.
	 *
	 * REQ-RETN-001: no other active/draft pool may overlap this pool's effective
	 * period for the same (clientId, projectId) pair. Overlapping periods are
	 * rejected so historical retainer tracking stays unambiguous.
	 *
	 * @param string $poolId The RetainerPool id (call-signature parity).
	 * @param array<string,mixed>|null $object The pool being transitioned.
	 *
	 * @return bool True when the pool may be activated.
	 *
	 * @spec openspec/specs/retainer-billing-management/spec.md
	 */
	public function canActivatePool(string $poolId, ?array $object = null): bool {
		try {
			$pool = $this->resolveObject(schema: 'RetainerPool', id: $poolId, object: $object);
			if ($pool === null) {
				return false;
			}

			return $this->poolMayActivate(pool: $pool, poolId: $poolId);
		} catch (\Throwable $e) {
			$this->logger->error(
				'RetainerGuard: pool activation check failed — denying transition (fail-closed)',
				['poolId' => $poolId, 'exception' => $e->getMessage()]
			);
			return false;
		}//end try
	}//end canActivatePool()

	/**
	 * Whether a resolved pool may activate: a prepaid pool needs a client, a
	 * periodic pool a valid period that overlaps no sibling (REQ-RETN-001, REQ-RETN-013).
	 *
	 * @param array<string,mixed> $pool   The pool being activated.
	 * @param string              $poolId The pool id argument (fallback identity).
	 *
	 * @return bool True when the pool may be activated.
	 */
	private function poolMayActivate(array $pool, string $poolId): bool {
		if (self::isPrepaid(pool: $pool) === true) {
			// A prepaid pool keeps its hours until used: no period window, so no overlap.
			return (string)($pool['clientId'] ?? '') !== '';
		}

		$window = $this->activationWindow(pool: $pool, poolId: $poolId);
		if ($window === null) {
			return false;
		}

		return $this->noOverlappingPool(window: $window);

	}//end poolMayActivate()

	/**
	 * The pool's activation window; null when its period or client is invalid.
	 *
	 * @param array<string,mixed> $pool The pool being activated.
	 * @param string $poolId The pool id argument (fallback identity).
	 *
	 * @return PoolActivationWindow|null The window.
	 */
	private function activationWindow(array $pool, string $poolId): PoolActivationWindow|null {
		$start = trim((string)($pool['periodStart'] ?? ''));
		$end = trim((string)($pool['periodEnd'] ?? ''));
		if ($start === '' || $end === '' || $start > $end) {
			return null;
		}

		$clientId = (string)($pool['clientId'] ?? '');
		if ($clientId === '') {
			return null;
		}

		return new PoolActivationWindow(
			selfId: (string)($pool['poolId'] ?? $poolId),
			clientId: $clientId,
			projectId: (string)($pool['projectId'] ?? ''),
			start: $start,
			end: $end
		);

	}//end activationWindow()

	/**
	 * Whether none of the client's pools conflicts with the window.
	 *
	 * @param PoolActivationWindow $window The activating pool's window.
	 *
	 * @return bool True when the pool may be activated.
	 */
	private function noOverlappingPool(PoolActivationWindow $window): bool {
		foreach ($this->findPoolsForClient(clientId: $window->clientId) as $candidate) {
			if ($this->poolConflicts(candidate: $candidate, window: $window) === true) {
				return false;
			}
		}

		return true;

	}//end noOverlappingPool()

	/**
	 * Returns true iff the RetainerDrawdown may be materialized.
	 *
	 * REQ-RETN-002 / design D2: drawdownAmount MUST equal hoursOrAmount × the
	 * pool's configured retainerRate (not the timesheet rate). The drawdownRate
	 * recorded on the drawdown must also match the pool rate so historical
	 * drawdowns are immutable against later RateCard changes.
	 *
	 * @param string $drawdownId The RetainerDrawdown id (call-signature parity).
	 * @param array<string,mixed>|null $object The drawdown being transitioned.
	 *
	 * @return bool True when the drawdown may be materialized.
	 *
	 * @spec openspec/specs/retainer-billing-management/spec.md
	 */
	public function canMaterializeDrawdown(string $drawdownId, ?array $object = null): bool {
		try {
			$drawdown = $this->resolveObject(schema: 'RetainerDrawdown', id: $drawdownId, object: $object);
			if ($drawdown === null) {
				return false;
			}

			return $this->drawdownMayMaterialize(drawdown: $drawdown);
		} catch (\Throwable $e) {
			$this->logger->error(
				'RetainerGuard: drawdown materialize check failed — denying transition (fail-closed)',
				['drawdownId' => $drawdownId, 'exception' => $e->getMessage()]
			);
			return false;
		}//end try
	}//end canMaterializeDrawdown()

	/**
	 * Whether a resolved drawdown may materialize against its pool (REQ-RETN-002, REQ-RETN-013).
	 *
	 * @param array<string,mixed> $drawdown The drawdown being transitioned.
	 *
	 * @return bool True when the drawdown may be materialized.
	 */
	private function drawdownMayMaterialize(array $drawdown): bool {
		$poolId = (string)($drawdown['poolId'] ?? '');
		if ($poolId === '') {
			return false;
		}

		$pool = $this->resolveObject(schema: 'RetainerPool', id: $poolId, object: null);
		if (self::countsHoursOnPrepaid(pool: $pool, drawdown: $drawdown) === true) {
			// A prepaid pool counts hours and may have no price.
			return (float)$drawdown['hoursOrAmount'] >= 0.0;
		}

		if ($this->drawdownAmountIsConsistent(drawdown: $drawdown) === false) {
			return false;
		}

		return $this->rateMatchesPool(drawdown: $drawdown, pool: $pool);

	}//end drawdownMayMaterialize()

	/**
	 * The recorded drawdownRate must match the pool's configured retainerRate
	 * (rate immutability, design D2). When the pool cannot be resolved
	 * (cross-app) or has no rate, the recorded rate is authoritative.
	 *
	 * @param array<string,mixed>      $drawdown The drawdown.
	 * @param array<string,mixed>|null $pool     Its pool, or null.
	 *
	 * @return bool True when the rates agree or there is nothing to compare with.
	 */
	private function rateMatchesPool(array $drawdown, ?array $pool): bool {
		if ($pool === null || array_key_exists('retainerRate', $pool) === false) {
			return true;
		}

		return $this->amountsEqual(left: (float)$drawdown['drawdownRate'], right: (float)$pool['retainerRate']);

	}//end rateMatchesPool()

	/**
	 * Whether a drawdown counts hours only on a prepaid pool.
	 *
	 * @param array<string,mixed>|null $pool     The drawdown's pool, or null.
	 * @param array<string,mixed>      $drawdown The drawdown.
	 *
	 * @return bool True for an hours-only drawdown on a prepaid pool.
	 */
	private static function countsHoursOnPrepaid(?array $pool, array $drawdown): bool {
		return $pool !== null && self::isPrepaid(pool: $pool) === true && self::countsHoursOnly(drawdown: $drawdown) === true;
	}//end countsHoursOnPrepaid()

	/**
	 * Whether the pool is a prepaid pool (a strippenkaart), not a periodic retainer.
	 *
	 * @param array<string,mixed> $pool The pool.
	 *
	 * @return bool True for poolKind 'prepaid'.
	 *
	 * @spec openspec/changes/prepaid-hour-bundles/specs/retainer-billing-management/spec.md
	 */
	private static function isPrepaid(array $pool): bool {
		return ($pool['poolKind'] ?? 'periodic') === 'prepaid';
	}//end isPrepaid()

	/**
	 * Whether a drawdown records hours and neither a rate nor an amount.
	 *
	 * @param array<string,mixed> $drawdown The drawdown.
	 *
	 * @return bool True for an hours-only drawdown.
	 */
	private static function countsHoursOnly(array $drawdown): bool {
		return is_numeric($drawdown['hoursOrAmount'] ?? null) === true
			&& isset($drawdown['drawdownRate']) === false
			&& isset($drawdown['drawdownAmount']) === false;
	}//end countsHoursOnly()

	/**
	 * Returns true iff a drawdown carries non-negative hours/rate and its
	 * drawdownAmount equals hoursOrAmount × drawdownRate (REQ-RETN-002).
	 *
	 * @param array<string,mixed> $drawdown The drawdown to validate.
	 *
	 * @return bool True when the drawdown amount is internally consistent.
	 */
	private function drawdownAmountIsConsistent(array $drawdown): bool {
		if (array_key_exists('hoursOrAmount', $drawdown) === false
			|| array_key_exists('drawdownRate', $drawdown) === false
			|| array_key_exists('drawdownAmount', $drawdown) === false
		) {
			return false;
		}

		$hours = (float)$drawdown['hoursOrAmount'];
		$rate = (float)$drawdown['drawdownRate'];
		$amount = (float)$drawdown['drawdownAmount'];
		if ($hours < 0.0 || $rate < 0.0) {
			return false;
		}

		return $this->amountsEqual(left: $amount, right: ($hours * $rate));
	}//end drawdownAmountIsConsistent()

	/**
	 * Returns true iff the RetainerTrueUp may be approved.
	 *
	 * REQ-RETN-011: an approver identity must be recorded before a true-up moves
	 * to approved. The retainer:approve-true-up permission is enforced at the
	 * controller layer; this guard fails closed when no approver is present.
	 *
	 * @param string $trueUpId The RetainerTrueUp id (call-signature parity).
	 * @param array<string,mixed>|null $object The true-up being transitioned.
	 *
	 * @return bool True when the true-up may be approved.
	 *
	 * @spec openspec/specs/retainer-billing-management/spec.md
	 */
	public function canApproveTrueUp(string $trueUpId, ?array $object = null): bool {
		try {
			$trueUp = $this->resolveObject(schema: 'RetainerTrueUp', id: $trueUpId, object: $object);
			if ($trueUp === null) {
				return false;
			}

			return trim((string)($trueUp['approvedBy'] ?? '')) !== '';
		} catch (\Throwable $e) {
			$this->logger->error(
				'RetainerGuard: true-up approve check failed — denying transition (fail-closed)',
				['trueUpId' => $trueUpId, 'exception' => $e->getMessage()]
			);
			return false;
		}//end try
	}//end canApproveTrueUp()

	/**
	 * Returns true iff a candidate pool conflicts with the activating pool: same
	 * (clientId already filtered) and projectId, a non-archived/non-inactive
	 * status, a different identity, and an overlapping period.
	 *
	 * @param mixed $candidate The candidate pool row.
	 * @param PoolActivationWindow $window The activating pool's window.
	 *
	 * @return bool True when the candidate conflicts.
	 */
	private function poolConflicts(mixed $candidate, PoolActivationWindow $window): bool {
		if ($this->isEligibleSibling(candidate: $candidate, window: $window) === false) {
			return false;
		}

		$candidateStart = trim((string)($candidate['periodStart'] ?? ''));
		$candidateEnd = trim((string)($candidate['periodEnd'] ?? ''));
		if ($candidateStart === '' || $candidateEnd === '') {
			return false;
		}

		// Inclusive-period overlap: start <= candidateEnd AND candidateStart <= end.
		return $window->start <= $candidateEnd && $candidateStart <= $window->end;
	}//end poolConflicts()

	/**
	 * Returns true iff the candidate is an eligible sibling that could conflict:
	 * a real array, a different non-empty poolId, an active/draft status, and the
	 * same projectId scope (REQ-RETN-001).
	 *
	 * @param mixed $candidate The candidate pool row.
	 * @param PoolActivationWindow $window The activating pool's window.
	 *
	 * @return bool True when the candidate is an eligible sibling.
	 */
	private function isEligibleSibling(mixed $candidate, PoolActivationWindow $window): bool {
		if (is_array($candidate) === false) {
			return false;
		}

		$candidateId = (string)($candidate['poolId'] ?? '');
		if ($candidateId === '' || $candidateId === $window->selfId) {
			return false;
		}

		$status = (string)($candidate['status'] ?? '');
		if ($status === 'inactive' || $status === 'archived') {
			return false;
		}

		return (string)($candidate['projectId'] ?? '') === $window->projectId;
	}//end isEligibleSibling()

	/**
	 * Returns true iff two monetary/rate values are equal within a cent epsilon.
	 *
	 * @param float $left Left operand.
	 * @param float $right Right operand.
	 *
	 * @return bool True when the values are equal within 0.005.
	 */
	private function amountsEqual(float $left, float $right): bool {
		return abs($left - $right) < 0.005;
	}//end amountsEqual()

	/**
	 * Find all RetainerPool rows for a given client (ADR-022 real API).
	 *
	 * @param string $clientId The client entity reference to filter by.
	 *
	 * @return array<int,array<string,mixed>> The matching pool rows.
	 */
	private function findPoolsForClient(string $clientId): array {
		$register = $this->resolveRegister();

		$results = ObjectRows::all(rows: $this->objectService
			->setRegister($register)
			->setSchema('RetainerPool')
			->findAll(['filters' => ['clientId' => $clientId]]));

		$pools = [];
		foreach ($results as $result) {
			if (is_array($result) === true) {
				$pools[] = $result;
			}
		}

		return $pools;
	}//end findPoolsForClient()

	/**
	 * Resolve the object under transition, preferring the supplied in-flight
	 * object and falling back to an ObjectService lookup by id (ADR-022 real API).
	 *
	 * 🔴 The fallback used to be `findAll(['filters' => ['id' => $id]])`, which
	 * matches ZERO rows against real OpenRegister for every value: `filters`
	 * addresses the object's JSON properties, and the entity's `id` is its own
	 * column. It returns an empty array rather than raising, so the caller
	 * reads a record that plainly exists as "not found".
	 *
	 * That made `canMaterializeDrawdown()` **FAIL OPEN**: its rate-immutability
	 * check is guarded by `if ($pool !== null …)`, the pool was never resolved,
	 * and the method returned true without ever comparing `drawdownRate` to the
	 * pool's `retainerRate` (REQ-RETN-002 / design D2). The narrow cross-app
	 * concession — "when the pool cannot be resolved, accept the recorded rate"
	 * — silently widened to 100% of calls.
	 *
	 * @param string $schema The OpenRegister schema slug to query.
	 * @param string $id The object id to look up if no object given.
	 * @param array<string,mixed>|null $object The in-flight object, if provided by the engine.
	 *
	 * @return array<string,mixed>|null The resolved object, or null when unavailable.
	 */
	private function resolveObject(string $schema, string $id, ?array $object): ?array {
		if ($object !== null) {
			return $object;
		}

		if ($id === '') {
			return null;
		}

		return ObjectIdentifier::findOne(
			scoped: $this->objectService
				->setRegister($this->resolveRegister())
				->setSchema($schema),
			id: $id
		);
	}//end resolveObject()

	/**
	 * Resolve the configured OpenRegister register slug, defaulting to `shillinq`.
	 *
	 * @return string The register slug.
	 */
	private function resolveRegister(): string {
		return RegisterSlug::fromConfig(config: $this->appConfig);
	}//end resolveRegister()
}//end class
