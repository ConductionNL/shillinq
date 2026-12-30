<?php

/**
 * Lease Reassessment Service
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Captures every IFRS 16 modification and remeasurement event on a lease — CPI /
 * fixed-percent indexation, extension- and termination-option reassessment, scope
 * / term / payment modifications, IBR reset, impairment, abandonment, partial and
 * full termination (REQ-LR-001..REQ-LR-007). For each event the service:
 *
 *   1. Reads the LeaseContract via the real OpenRegister ObjectService
 *      (`find`/`findAll`), administration-scoped per ADR-005 IDOR safety.
 *   2. Builds before/after contract snapshots and computes the liability /
 *      RoU-asset delta using the pure-logic LeaseAmortizationCalculator
 *      (cents-only arithmetic, no IEEE-754 drift).
 *   3. Persists an immutable LeaseReassessmentEvent record via `saveObject`,
 *      stamped with the `sourceLease` FK (ADR-022 audit trail).
 *   4. Returns the event payload plus the balanced GL line shape that the
 *      generic bookkeeping-general-ledger surface will post (no parallel GL
 *      table — ADR-031).
 *
 * Material events (RoU adjustment > approval threshold, default EUR 100,000)
 * are returned with status `pending-approval` so the caller routes them through
 * decidesk (REQ-LR-007). Webhook delivery itself is deferred to Phase 2 — this
 * service produces the audit-grade event record the decidesk integration will
 * consume.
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
 * @spec openspec/specs/bookkeeping-lease-reassessment/spec.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Shillinq\Kernel\Contracts\LeaseReassessmentServiceInterface;
use OCA\Shillinq\Support\RegisterSlug;
use OCP\IAppConfig;
use Psr\Log\LoggerInterface;

/**
 * Records and computes IFRS 16 lease-reassessment events.
 *
 * Each `record*Event` entry point takes a lease id + the event-specific inputs
 * and returns the persisted event payload (or null on out-of-scope / not-found,
 * with the failure recorded via the logger). The arithmetic is delegated to
 * LeaseAmortizationCalculator so the maths is unit-testable in isolation.
 *
 * @spec openspec/specs/bookkeeping-lease-reassessment/spec.md
 *
 * @SuppressWarnings(PHPMD.ElseExpression)
 * @SuppressWarnings(PHPMD.LongVariable)
 * Pre-existing debt (issue #506): early-return refactor and variable
 * renames deferred pending a dedicated pass.
 */
class LeaseReassessmentService implements LeaseReassessmentServiceInterface {
	/**
	 * Approval-routing threshold (RoU asset delta in cents) above which an event
	 * is created with status `pending-approval` for decidesk routing.
	 *
	 * 100_000 EUR per REQ-LR-007. Stored in cents to stay in the integer space.
	 *
	 * @var int
	 */
	private const DECIDESK_THRESHOLD_CENTS = 10_000_000;

	/**
	 * Construct the service with lazy DI of OpenRegister's ObjectService.
	 *
	 * The decidesk webhook service is optional: when present and an event
	 * lands with status `pending-approval`, the service tries to deliver
	 * the approval webhook (Task 8.2). The webhook is allowed to fail
	 * soft — the persisted LeaseReassessmentEvent remains the source of
	 * truth for the audit trail.
	 *
	 *                                      lazily.
	 * @param IAppConfig $appConfig App config for the register slug.
	 * @param LeaseAmortizationCalculator $calculator Pure-logic IFRS 16 arithmetic helper.
	 * @param LoggerInterface $logger Logger (no stack traces to client).
	 * @param ObjectServiceInterface $objectService OpenRegister's object service, injected per ADR-083.
	 * @param LeaseDecideskWebhookService|null $decideskWebhook Optional decidesk webhook delivery service.
	 * @param ExemptLeaseReclassificationBooking|null $exemptReclassification Reclassifies an extended short-term-exempt lease.
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly LeaseAmortizationCalculator $calculator,
		private readonly LoggerInterface $logger,
		private readonly ObjectServiceInterface $objectService,
		private readonly ?LeaseDecideskWebhookService $decideskWebhook = null,
		private readonly ?ExemptLeaseReclassificationBooking $exemptReclassification = null,
	) {
	}//end __construct()

	/**
	 * Record an indexation (CPI / fixed-percent) remeasurement (REQ-LR-001).
	 *
	 * The base-payment-amount is updated to the indexed value, the post-event
	 * liability is the PV of the remaining unavoidable payments under the new
	 * stream, and the RoU asset is adjusted catch-up by the liability delta
	 * (IFRS 16.42).
	 *
	 * @param string $leaseContractId The LeaseContract id or slug.
	 * @param string $administrationId Administration scope (server-resolved, ADR-005).
	 * @param float $newPaymentAmount The indexed payment per period (decimal money).
	 * @param array{description?: string, approver?: string} $trigger description: free-text business reason; approver: approver person id.
	 *
	 * @return array<string,mixed>|null The persisted event payload, or null when out of scope.
	 *
	 * @spec openspec/specs/bookkeeping-lease-reassessment/spec.md
	 */
	public function recordIndexationEvent(
		string $leaseContractId,
		string $administrationId,
		float $newPaymentAmount,
		array $trigger = [],
	): ?array {
		$request = new LeaseEventRequest(
			leaseContractId: $leaseContractId,
			administrationId: $administrationId,
			triggerDescription: (string)($trigger['description'] ?? ''),
			approver: (string)($trigger['approver'] ?? '')
		);
		return $this->remeasureIndexation(request: $request, newPaymentAmount: $newPaymentAmount);

	}//end recordIndexationEvent()

	/**
	 * Record an extension-option reassessment (REQ-LR-002).
	 *
	 * The new extension-options array carries updated exercise-likelihoods;
	 * scheduleLength then resolves the new term and the calculator produces the
	 * post-event liability. The schedule itself is regenerated from
	 * fromSequence by LeasePaymentScheduleService once the event is approved.
	 *
	 * @param string $leaseContractId The LeaseContract id or slug.
	 * @param string $administrationId Administration scope.
	 * @param array<int,array<string,mixed>> $updatedExtensionOptions The new extension-options array.
	 * @param array{description?: string, approver?: string} $trigger description: free-text business reason; approver: approver person id.
	 *
	 * @return array<string,mixed>|null The persisted event payload.
	 *
	 * @spec openspec/specs/bookkeeping-lease-reassessment/spec.md
	 */
	public function recordExtensionOptionReassessment(
		string $leaseContractId,
		string $administrationId,
		array $updatedExtensionOptions,
		array $trigger = [],
	): ?array {
		$request = new LeaseEventRequest(
			leaseContractId: $leaseContractId,
			administrationId: $administrationId,
			triggerDescription: (string)($trigger['description'] ?? ''),
			approver: (string)($trigger['approver'] ?? '')
		);
		return $this->remeasureExtensionOptions(request: $request, updatedExtensionOptions: $updatedExtensionOptions);

	}//end recordExtensionOptionReassessment()

	/**
	 * Record a scope / term / payment modification per IFRS 16.44 (REQ-LR-003).
	 *
	 * The caller supplies the new contract terms (any subset of the lease
	 * fields). The decision tree branch — separate-lease vs catch-up vs
	 * prospective — is selected by the caller via $approach; the default is
	 * `catch-up-adjustment`, matching the most common case where the same
	 * underlying asset's scope is modified mid-term.
	 *
	 * @param string $leaseContractId The LeaseContract id or slug.
	 * @param string $administrationId Administration scope.
	 * @param array<string,mixed> $newTerms Field overrides to apply on the lease snapshot.
	 * @param array{approach?: string, description?: string, approver?: string} $trigger approach: catch-up-adjustment|prospective|separate-lease
	 *        (default catch-up-adjustment); description: free-text business reason; approver: approver person id.
	 *
	 * @return array<string,mixed>|null The persisted event payload.
	 *
	 * @spec openspec/specs/bookkeeping-lease-reassessment/spec.md
	 */
	public function recordModification(
		string $leaseContractId,
		string $administrationId,
		array $newTerms,
		array $trigger = [],
	): ?array {
		$request = new LeaseEventRequest(
			leaseContractId: $leaseContractId,
			administrationId: $administrationId,
			triggerDescription: (string)($trigger['description'] ?? ''),
			approver: (string)($trigger['approver'] ?? '')
		);
		$approach = (string)($trigger['approach'] ?? 'catch-up-adjustment');
		return $this->remeasureModification(request: $request, change: new LeaseTermsChange(newTerms: $newTerms, approach: $approach));

	}//end recordModification()

	/**
	 * Record an impairment write-down on the RoU asset (REQ-LR-004).
	 *
	 * The recoverable value is the post-impairment carrying amount; the
	 * difference vs the pre-event RoU asset is the impairment loss, recognised
	 * in P&L via a `lease-modification-gain-loss` GL subtype.
	 *
	 * @param string $leaseContractId The LeaseContract id or slug.
	 * @param string $administrationId Administration scope.
	 * @param float $recoverableValue Post-impairment carrying amount (decimal money).
	 * @param array{description?: string, approver?: string} $trigger description: free-text business reason; approver: approver person id.
	 *
	 * @return array<string,mixed>|null The persisted event payload.
	 *
	 * @spec openspec/specs/bookkeeping-lease-reassessment/spec.md
	 */
	public function recordImpairment(
		string $leaseContractId,
		string $administrationId,
		float $recoverableValue,
		array $trigger = [],
	): ?array {
		$request = new LeaseEventRequest(
			leaseContractId: $leaseContractId,
			administrationId: $administrationId,
			triggerDescription: (string)($trigger['description'] ?? ''),
			approver: (string)($trigger['approver'] ?? '')
		);
		return $this->impair(request: $request, recoverableValue: $recoverableValue);

	}//end recordImpairment()

	/**
	 * Returns the approval threshold in cents (REQ-LR-007).
	 *
	 * @return int Approval threshold in cents.
	 */
	public function approvalThresholdCents(): int {
		return self::DECIDESK_THRESHOLD_CENTS;
	}//end approvalThresholdCents()

	/**
	 * Record an indexation for the request's lease: the base payment amount becomes the indexed value.
	 *
	 * @param LeaseEventRequest $request The lease, scope, reason and approver.
	 * @param float $newPaymentAmount The indexed payment per period (decimal money).
	 *
	 * @return array<string,mixed>|null The persisted event payload, or null when out of scope.
	 */
	private function remeasureIndexation(LeaseEventRequest $request, float $newPaymentAmount): ?array {
		$lease = $this->leaseFor(request: $request);
		if ($lease === null) {
			return null;
		}

		$run = new LeaseRemeasurementRun(
			eventType: 'indexation-remeasurement',
			approach: 'catch-up-adjustment',
			defaultTrigger: 'Indexation clause triggered',
			lease: $lease,
			newLease: array_replace($lease, ['basePaymentAmount' => $newPaymentAmount])
		);
		return $this->persistEvent(request: $request, run: $run);
	}//end remeasureIndexation()

	/**
	 * Record an extension-option reassessment for the request's lease: its extension options are replaced.
	 *
	 * @param LeaseEventRequest $request The lease, scope, reason and approver.
	 * @param array<int,array<string,mixed>> $updatedExtensionOptions The new extension-options array.
	 *
	 * @return array<string,mixed>|null The persisted event payload, or null when out of scope.
	 */
	private function remeasureExtensionOptions(LeaseEventRequest $request, array $updatedExtensionOptions): ?array {
		$lease = $this->leaseFor(request: $request);
		if ($lease === null) {
			return null;
		}

		$run = new LeaseRemeasurementRun(
			eventType: 'extension-option-reassessment',
			approach: 'catch-up-adjustment',
			defaultTrigger: 'Extension-option likelihood revised',
			lease: $lease,
			newLease: array_replace($lease, ['extensionOptions' => $updatedExtensionOptions])
		);
		return $this->persistEvent(request: $request, run: $run);
	}//end remeasureExtensionOptions()

	/**
	 * Record a modification for the request's lease: the new terms are merged over it.
	 *
	 * @param LeaseEventRequest $request The lease, scope, reason and approver.
	 * @param LeaseTermsChange $change The new terms and the selected approach.
	 *
	 * @return array<string,mixed>|null The persisted event payload, or null when out of scope.
	 */
	private function remeasureModification(LeaseEventRequest $request, LeaseTermsChange $change): ?array {
		$lease = $this->leaseFor(request: $request);
		if ($lease === null) {
			return null;
		}

		if ($this->reclassifiesExemptLease(lease: $lease, change: $change) === true) {
			return [
				'eventType'       => 'exempt-lease-reclassification',
				'leaseContractId' => $request->leaseContractId,
				'classification'  => LeaseExemptionClassifier::CAPITALISED,
			];
		}

		return $this->persistEvent(request: $request, run: $this->modificationRun(lease: $lease, change: $change));
	}//end remeasureModification()

	/**
	 * The remeasurement run of a modification: the new terms merged over the lease.
	 *
	 * @param array<string,mixed> $lease  The lease before the change.
	 * @param LeaseTermsChange    $change The new terms and the selected approach.
	 *
	 * @return LeaseRemeasurementRun
	 */
	private function modificationRun(array $lease, LeaseTermsChange $change): LeaseRemeasurementRun {
		return new LeaseRemeasurementRun(
			eventType: $this->resolveModificationEventType(newTerms: $change->newTerms),
			approach: $change->validApproach(),
			defaultTrigger: 'Lease terms modified',
			lease: $lease,
			newLease: array_merge($lease, $change->newTerms)
		);
	}//end modificationRun()

	/**
	 * Reclassify a short-term-exempt lease whose term the change extends past 12 months (REQ-LE-007).
	 *
	 * @param array<string,mixed> $lease  The lease before the change.
	 * @param LeaseTermsChange    $change The modification.
	 *
	 * @return bool Whether the lease was reclassified, so no remeasurement follows.
	 *
	 * @spec openspec/specs/bookkeeping-lease-exemptions/spec.md#req-le-007-exempt-leases-do-not-have-fixed-asset-records-or-payment-schedules
	 */
	private function reclassifiesExemptLease(array $lease, LeaseTermsChange $change): bool {
		$term = (int) ($change->newTerms['nonCancellableTermMonths'] ?? 0);
		if ($this->exemptReclassification === null || $term <= 0) {
			return false;
		}

		return $this->exemptReclassification->reclassify(
			lease: $lease,
			term: ['months' => $term, 'from' => (string) ($change->newTerms['effectiveDate'] ?? date('Y-m-d'))]
		);
	}//end reclassifiesExemptLease()

	/**
	 * Record an impairment write-down for the request's lease.
	 *
	 * @param LeaseEventRequest $request The lease, scope, reason and approver.
	 * @param float $recoverableValue Post-impairment carrying amount (decimal money).
	 *
	 * @return array<string,mixed>|null The persisted event payload, or null when out of scope.
	 */
	private function impair(LeaseEventRequest $request, float $recoverableValue): ?array {
		$lease = $this->leaseFor(request: $request);
		if ($lease === null) {
			return null;
		}

		$run = new LeaseRemeasurementRun(
			eventType: 'impairment',
			approach: 'catch-up-adjustment',
			defaultTrigger: 'Impairment write-down',
			lease: $lease,
			newLease: $lease
		);
		$this->measureImpairment(run: $run, recoverableValue: $recoverableValue);
		return $this->saveEvent(request: $request, run: $run);
	}//end impair()

	/**
	 * Load the request's lease in its administration.
	 *
	 * @param LeaseEventRequest $request The request.
	 *
	 * @return array<string,mixed>|null The LeaseContract, or null when out of scope.
	 */
	private function leaseFor(LeaseEventRequest $request): ?array {
		return $this->fetchLease(leaseContractId: $request->leaseContractId, administrationId: $request->administrationId);
	}//end leaseFor()

	/**
	 * Measure, persist and return an indexation / extension / modification
	 * event (REQ-LR-001..REQ-LR-003).
	 *
	 * @param LeaseEventRequest $request The lease, scope, reason and approver.
	 * @param LeaseRemeasurementRun $run The event with its pre- and post-event lease.
	 *
	 * @return array<string,mixed> The persisted event payload.
	 */
	private function persistEvent(LeaseEventRequest $request, LeaseRemeasurementRun $run): array {
		$this->measureRemeasurement(run: $run);
		return $this->saveEvent(request: $request, run: $run);
	}//end persistEvent()

	/**
	 * Measure a remeasurement.
	 *
	 * The pre-event liability is computed off the original lease snapshot and
	 * the post-event off the merged snapshot; the RoU adjustment equals the
	 * liability delta under catch-up-adjustment (IFRS 16.42, 16.45). Prospective
	 * approach freezes the existing carrying amount and only updates the future
	 * schedule (no RoU adjustment recorded here).
	 *
	 * @param LeaseRemeasurementRun $run The event; its figures are set.
	 *
	 * @return void
	 */
	private function measureRemeasurement(LeaseRemeasurementRun $run): void {
		$run->preOpening = $this->calculator->openingBalances(lease: $run->lease);
		$run->postOpening = $this->calculator->openingBalances(lease: $run->newLease);

		$run->preEventLiabilityCents = $this->calculator->toCents(amount: $run->preOpening['liability']);
		$liabilityDeltaCents = ($this->calculator->toCents(amount: $run->postOpening['liability']) - $run->preEventLiabilityCents);

		$run->rouDeltaCents = $this->rouDeltaFor(approach: $run->approach, liabilityDeltaCents: $liabilityDeltaCents);
		$run->plImpact = 0.0;
		$run->glLines = $this->withRouSubtype(
			lines: $this->buildGlLines(liabilityDeltaCents: $liabilityDeltaCents, rouDeltaCents: $run->rouDeltaCents),
			lease: $run->lease
		);
	}//end measureRemeasurement()

	/**
	 * Name the lease's own right-of-use subtype on every generic rou-asset line.
	 *
	 * @param array<int,array<string,mixed>> $lines The GL lines.
	 * @param array<string,mixed>            $lease The LeaseContract array.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function withRouSubtype(array $lines, array $lease): array {
		$rouSubtype = LeaseRouSubtype::forAssetClass(assetClass: (string)($lease['assetClass'] ?? 'other'));

		foreach ($lines as $index => $line) {
			if (($line['leaseAccountSubtype'] ?? '') === 'rou-asset') {
				$lines[$index]['rouSubtype'] = $rouSubtype;
			}
		}

		return $lines;

	}//end withRouSubtype()
	/**
	 * The RoU adjustment of a remeasurement.
	 *
	 * Catch-up: RoU mirrors the liability delta (no gain/loss).
	 * Prospective: RoU unchanged, the delta is absorbed by future periods.
	 * Separate-lease: this event records the split; the new lease is created by the caller.
	 *
	 * @param string $approach The remeasurement approach.
	 * @param int $liabilityDeltaCents The liability delta in cents.
	 *
	 * @return int The RoU adjustment in cents.
	 */
	private function rouDeltaFor(string $approach, int $liabilityDeltaCents): int {
		if ($approach === 'catch-up-adjustment') {
			return $liabilityDeltaCents;
		}

		return 0;
	}//end rouDeltaFor()

	/**
	 * Measure an impairment: it freezes the liability and writes down only the RoU asset.
	 *
	 * The recoverable value is the post-impairment carrying amount; the
	 * difference vs the pre-event RoU asset is the impairment loss, recognised
	 * in P&L via a `lease-modification-gain-loss` GL subtype.
	 *
	 * @param LeaseRemeasurementRun $run The event; its figures are set.
	 * @param float $recoverableValue Post-impairment carrying amount (decimal money).
	 *
	 * @return void
	 */
	private function measureImpairment(LeaseRemeasurementRun $run, float $recoverableValue): void {
		$run->preOpening = $this->calculator->openingBalances(lease: $run->lease);
		$run->postOpening = $run->preOpening;

		$run->preEventLiabilityCents = $this->calculator->toCents(amount: $run->preOpening['liability']);
		$preEventRouCents = $this->calculator->toCents(amount: $run->preOpening['rouAsset']);
		$run->rouDeltaCents = ($this->calculator->toCents(amount: $recoverableValue) - $preEventRouCents);

		$run->plImpact = $this->calculator->fromCents(cents: -$run->rouDeltaCents);
		$run->glLines = $this->withRouSubtype(lines: $this->buildImpairmentGlLines(rouDeltaCents: $run->rouDeltaCents), lease: $run->lease);
	}//end measureImpairment()

	/**
	 * Persist a measured event through save().
	 *
	 * @param LeaseEventRequest $request The lease, scope, reason and approver.
	 * @param LeaseRemeasurementRun $run The measured event.
	 *
	 * @return array<string,mixed> The persisted event payload.
	 */
	private function saveEvent(LeaseEventRequest $request, LeaseRemeasurementRun $run): array {
		return $this->save(
			lease: $run->lease,
			administrationId: $request->administrationId,
			payload: $this->contractChangePayload(run: $run) + $this->outcomePayload(request: $request, run: $run),
		);
	}//end saveEvent()

	/**
	 * The contract part of an event payload: what changed and the liability before and after.
	 *
	 * @param LeaseRemeasurementRun $run The measured event.
	 *
	 * @return array<string,mixed>
	 */
	private function contractChangePayload(LeaseRemeasurementRun $run): array {
		return [
			'eventType' => $run->eventType,
			'remeasurementApproach' => $run->approach,
			'oldContractSnapshot' => $this->snapshotLease(lease: $run->lease),
			'newContractSnapshot' => $this->snapshotLease(lease: $run->newLease),
			'preEventLeaseLiability' => $run->preOpening['liability'],
			'postEventLeaseLiability' => $run->postOpening['liability'],
		];
	}//end contractChangePayload()

	/**
	 * The outcome part of an event payload: the RoU and P&L effect, reason, approver and GL lines.
	 *
	 * @param LeaseEventRequest $request The lease, scope, reason and approver.
	 * @param LeaseRemeasurementRun $run The measured event.
	 *
	 * @return array<string,mixed>
	 */
	private function outcomePayload(LeaseEventRequest $request, LeaseRemeasurementRun $run): array {
		return [
			'rouAssetAdjustment' => $this->calculator->fromCents(cents: $run->rouDeltaCents),
			'plImpact' => $run->plImpact,
			'triggerDescription' => $request->triggerOr(default: $run->defaultTrigger),
			'approver' => $request->approver,
			'glLines' => $run->glLines,
			'rouAdjustmentMagnitudeCents' => abs($run->rouDeltaCents),
		];
	}//end outcomePayload()

	/**
	 * Persist the event payload to OpenRegister and return the saved row.
	 *
	 * Status is `pending-approval` when the RoU magnitude exceeds the decidesk
	 * threshold, otherwise `approved` (REQ-LR-007). The `sourceLease` FK stamps
	 * the audit trail (ADR-022).
	 *
	 * @param array<string,mixed> $lease The pre-event lease snapshot.
	 * @param string $administrationId Administration scope.
	 * @param array<string,mixed> $payload The event payload from persistEvent / impairment.
	 *
	 * @return array<string,mixed> The persisted event payload (saved row + status).
	 */
	private function save(
		array $lease,
		string $administrationId,
		array $payload,
	): array {
		$row = $this->eventRow(lease: $lease, event: ['payload' => $payload, 'administrationId' => $administrationId]);

		try {
			$saved = $this->storedRow(row: $row);
			if ($saved !== null) {
				// Task 8.2: fire decidesk approval webhook for material events.
				// Fail-soft per ADR-005 — the persisted event is the audit record.
				$this->fireDecideskWebhook(event: $saved);
				return $saved;
			}
		} catch (\Throwable $e) {
			// Fail soft: persistence failure is logged with the lease id; the
			// computed payload is returned so the caller still has the audit
			// record to retry / surface to the operator (ADR-005, no stack
			// traces to the client).
			$this->logger->warning(
				'LeaseReassessmentService: failed to persist reassessment event',
				['leaseContractId' => $row['sourceLease'], 'eventType' => ($row['eventType'] ?? 'unknown'), 'exception' => $e->getMessage()]
			);
		}//end try

		return $row;
	}//end save()

	/**
	 * The event row to store: the payload, numbered, dated, linked to its lease
	 * and approved, or pending approval above the decidesk threshold (REQ-LR-007).
	 *
	 * @param array<string,mixed> $lease The pre-event lease snapshot.
	 * @param array<string,mixed> $event 'payload' (with rouAdjustmentMagnitudeCents) and 'administrationId'.
	 *
	 * @return array<string,mixed> The row, without the magnitude.
	 */
	private function eventRow(array $lease, array $event): array {
		$sourceLease = $this->resolveSourceLease(lease: $lease);
		$status = 'approved';
		if ($event['payload']['rouAdjustmentMagnitudeCents'] > self::DECIDESK_THRESHOLD_CENTS) {
			$status = 'pending-approval';
		}

		unset($event['payload']['rouAdjustmentMagnitudeCents']);
		$number = $this->nextReassessmentNumber(lease: $lease, administrationId: $event['administrationId']);

		// The leaseContract is the schema's own (required) reference to the lease:
		// without it OpenRegister refuses the save and the event is silently lost.
		return array_merge(
			$event['payload'],
			['reassessmentNumber' => $number, 'eventDate' => $this->today()],
			['sourceLease' => $sourceLease, 'lease' => $sourceLease, 'leaseContract' => $sourceLease],
			['administrationId' => $event['administrationId'], 'status' => $status, 'postedToGl' => null, 'approvalDate' => null]
		);

	}//end eventRow()

	/**
	 * Save the event row and answer the stored row over the computed one, or null.
	 *
	 * Fields the schema does not declare (status, glLines, sourceLease) are not
	 * stored, but the caller and the webhook still need them, so the stored row
	 * (id, @self) is laid over the computed one.
	 *
	 * @param array<string,mixed> $row The event row.
	 *
	 * @return array<string,mixed>|null The row as stored, or null when the save answered nothing usable.
	 */
	private function storedRow(array $row): ?array {
		$saved = $this->objectService()->saveObject(
			object: $row,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $this->register(), schema: 'LeaseReassessmentEvent'))
		);
		// OpenRegister answers an object entity; callers and the webhook want the row.
		if (is_object($saved) === true && method_exists($saved, 'jsonSerialize') === true) {
			$saved = (array)$saved->jsonSerialize();
		}

		if (is_array($saved) === false) {
			return null;
		}

		return array_merge($row, $saved);

	}//end storedRow()

	/**
	 * Resolve the modification event-type from the field deltas.
	 *
	 * Payment-modification when only basePaymentAmount changes; term-modification
	 * when nonCancellableTermMonths changes; scope-modification otherwise (the
	 * IFRS 16.44 default for any other field change).
	 *
	 * @param array<string,mixed> $newTerms The field overrides.
	 *
	 * @return string The resolved event-type enum value.
	 */
	private function resolveModificationEventType(array $newTerms): string {
		$keys = array_keys($newTerms);

		if ($keys === ['basePaymentAmount']) {
			return 'payment-modification';
		}

		if (in_array('nonCancellableTermMonths', $keys, true) === true) {
			return 'term-modification';
		}

		if (in_array('ibrPercent', $keys, true) === true && count($keys) === 1) {
			return 'IBR-reset';
		}

		return 'scope-modification';
	}//end resolveModificationEventType()

	/**
	 * Build the GL-line shape for a catch-up reassessment (REQ-LR-003).
	 *
	 * Liability-increase (delta > 0): Cr. lease-liability-noncurrent, Dr. RoU.
	 * Liability-decrease (delta < 0): Dr. lease-liability-noncurrent, Cr. RoU.
	 * Prospective: no lines (the future schedule absorbs the change).
	 *
	 * @param int $liabilityDeltaCents Post − pre liability, in cents.
	 * @param int $rouDeltaCents Post − pre RoU asset, in cents.
	 *
	 * @return array<int,array<string,mixed>> Balanced GL lines (may be empty).
	 */
	private function buildGlLines(int $liabilityDeltaCents, int $rouDeltaCents): array {
		if ($rouDeltaCents === 0) {
			return [];
		}

		$rouAmount = $this->calculator->fromCents(cents: abs($rouDeltaCents));
		$liabilityAmount = $this->calculator->fromCents(cents: abs($liabilityDeltaCents));

		if ($rouDeltaCents > 0) {
			return [
				[
					'side' => 'debit',
					'amount' => $rouAmount,
					'leaseAccountSubtype' => 'rou-asset',
					'narrative' => 'IFRS 16 RoU adjustment on reassessment',
				],
				[
					'side' => 'credit',
					'amount' => $liabilityAmount,
					'leaseAccountSubtype' => 'lease-liability-noncurrent',
					'narrative' => 'IFRS 16 lease liability adjustment on reassessment',
				],
			];
		}

		return [
			[
				'side' => 'debit',
				'amount' => $liabilityAmount,
				'leaseAccountSubtype' => 'lease-liability-noncurrent',
				'narrative' => 'IFRS 16 lease liability reduction on reassessment',
			],
			[
				'side' => 'credit',
				'amount' => $rouAmount,
				'leaseAccountSubtype' => 'rou-asset',
				'narrative' => 'IFRS 16 RoU reduction on reassessment',
			],
		];

	}//end buildGlLines()

	/**
	 * Build the GL-line shape for an impairment (REQ-LR-004).
	 *
	 * Impairment loss debits a P&L `lease-modification-gain-loss` subtype and
	 * credits the RoU asset by the same magnitude. A recovery (positive delta)
	 * reverses the entry.
	 *
	 * @param int $rouDeltaCents Post − pre RoU asset, in cents (negative for impairment).
	 *
	 * @return array<int,array<string,mixed>> Balanced GL lines (empty when delta is zero).
	 */
	private function buildImpairmentGlLines(int $rouDeltaCents): array {
		if ($rouDeltaCents === 0) {
			return [];
		}

		$amount = $this->calculator->fromCents(cents: abs($rouDeltaCents));

		if ($rouDeltaCents < 0) {
			return [
				[
					'side' => 'debit',
					'amount' => $amount,
					'leaseAccountSubtype' => 'lease-modification-gain-loss',
					'narrative' => 'IFRS 16 impairment loss on RoU asset',
				],
				[
					'side' => 'credit',
					'amount' => $amount,
					'leaseAccountSubtype' => 'rou-asset',
					'narrative' => 'IFRS 16 RoU write-down for impairment',
				],
			];
		}

		return [
			[
				'side' => 'debit',
				'amount' => $amount,
				'leaseAccountSubtype' => 'rou-asset',
				'narrative' => 'IFRS 16 RoU write-up on impairment reversal',
			],
			[
				'side' => 'credit',
				'amount' => $amount,
				'leaseAccountSubtype' => 'lease-modification-gain-loss',
				'narrative' => 'IFRS 16 impairment reversal gain',
			],
		];

	}//end buildImpairmentGlLines()

	/**
	 * Capture an immutable snapshot of the lease fields relevant to a reassessment.
	 *
	 * Includes the economic fields the calculator depends on plus the lease
	 * identifiers; clients and auditors compare old vs new snapshots to confirm
	 * which fields changed (REQ-LR-006).
	 *
	 * @param array<string,mixed> $lease The LeaseContract array.
	 *
	 * @return array<string,mixed> The snapshot.
	 */
	private function snapshotLease(array $lease): array {
		$keys = [
			'leaseNumber',
			'lessor',
			'assetClass',
			'classification',
			'commencementDate',
			'endDate',
			'nonCancellableTermMonths',
			'paymentFrequency',
			'paymentTiming',
			'basePaymentAmount',
			'paymentCurrency',
			'ibrPercent',
			'extensionOptions',
			'terminationOptions',
			'restorationObligation',
			'initialDirectCosts',
			'leaseIncentivesReceived',
			'prepaidRentBalance',
			'accruedRentBalance',
		];

		$snapshot = [];
		foreach ($keys as $key) {
			if (array_key_exists($key, $lease) === true) {
				$snapshot[$key] = $lease[$key];
			}
		}

		return $snapshot;
	}//end snapshotLease()

	/**
	 * Resolve the source-lease FK to stamp on the event (ADR-022 audit trail).
	 *
	 * Prefers @self.slug, then @self.id, then the lease's own slug / id fields.
	 *
	 * @param array<string,mixed> $lease The LeaseContract array.
	 *
	 * @return string The source-lease identifier.
	 */
	private function resolveSourceLease(array $lease): string {
		$self = ($lease['@self'] ?? null);
		if (is_array($self) === false) {
			$self = [];
		}

		foreach ([$self['slug'] ?? null, $self['id'] ?? null, $lease['leaseNumber'] ?? null] as $candidate) {
			if ($candidate !== null && (string)$candidate !== '') {
				return (string)$candidate;
			}
		}

		return (string)($lease['id'] ?? '');
	}//end resolveSourceLease()

	/**
	 * Build the next sequential reassessment-number for a lease (REQ-LR-001).
	 *
	 * Counts prior events on the same lease (administration-scoped) and emits
	 * `<leaseNumber>-reassess-NNN` (zero-padded). Falls back to `-reassess-001`
	 * when the count read fails — the underlying OR layer guarantees uniqueness
	 * via id even if two events race the count.
	 *
	 * @param array<string,mixed> $lease The LeaseContract array.
	 * @param string $administrationId Administration scope.
	 *
	 * @return string The reassessment-number.
	 */
	private function nextReassessmentNumber(array $lease, string $administrationId): string {
		$leaseNumber = (string)($lease['leaseNumber'] ?? $this->resolveSourceLease(lease: $lease));
		$sourceLease = $this->resolveSourceLease(lease: $lease);

		try {
			$existing = $this->leases()->events(sourceLease: $sourceLease, administrationId: $administrationId);
			if (is_array($existing) === true) {
				$count = count($existing);
			} else {
				$count = 0;
			}
		} catch (\Throwable $e) {
			$this->logger->warning(
				'LeaseReassessmentService: failed to count prior events',
				['sourceLease' => $sourceLease, 'exception' => $e->getMessage()]
			);
			$count = 0;
		}//end try

		return sprintf('%s-reassess-%03d', $leaseNumber, ($count + 1));
	}//end nextReassessmentNumber()

	/**
	 * Fetch a lease and verify it belongs to the given administration (ADR-005).
	 *
	 * @param string $leaseContractId The LeaseContract id or slug.
	 * @param string $administrationId Administration scope.
	 *
	 * @return array<string,mixed>|null The lease, or null when not found / out of scope.
	 */
	private function fetchLease(string $leaseContractId, string $administrationId): ?array {
		return $this->leases()->lease(
			leaseContractId: $leaseContractId,
			administrationId: $administrationId,
			failure: 'LeaseReassessmentService: failed to read leases'
		);
	}//end fetchLease()

	/**
	 * Today's date in YYYY-MM-DD form, used for event-date stamping.
	 *
	 * @return string Today's date.
	 */
	private function today(): string {
		return date('Y-m-d');
	}//end today()

	/**
	 * Resolve OpenRegister's ObjectService lazily.
	 *
	 * @return object The ObjectService instance.
	 */
	private function objectService(): object {
		return $this->objectService;
	}//end objectService()

	/**
	 * The lease and event reads on the configured register.
	 *
	 * @return LeaseRecords The reader.
	 */
	private function leases(): LeaseRecords {
		return new LeaseRecords(objectService: $this->objectService, register: $this->register(), logger: $this->logger);
	}//end leases()

	/**
	 * Resolve the configured OpenRegister register slug, defaulting to 'shillinq'.
	 *
	 * @return string The register slug.
	 */
	private function register(): string {
		return RegisterSlug::fromConfig(config: $this->appConfig);
	}//end register()

	/**
	 * Best-effort decidesk webhook delivery for material reassessment events.
	 *
	 * Wired by the optional LeaseDecideskWebhookService injection: if the
	 * service is configured AND the persisted event has status
	 * `pending-approval`, fire the approval webhook. Any error inside the
	 * webhook layer is already swallowed and logged by the webhook
	 * service — this method must never raise to the caller because the
	 * persisted event is the source of truth (Task 8.2).
	 *
	 * @param array<string,mixed> $event The persisted LeaseReassessmentEvent row.
	 *
	 * @return void
	 */
	private function fireDecideskWebhook(array $event): void {
		if ($this->decideskWebhook === null) {
			return;
		}

		try {
			$this->decideskWebhook->deliver(event: $event);
		} catch (\Throwable $e) {
			// Defensive guard. Webhook service swallows its own errors.
			$this->logger->debug(
				'LeaseReassessmentService: decidesk webhook helper raised — suppressed',
				['message' => $e->getMessage()]
			);
		}

	}//end fireDecideskWebhook()
}//end class
