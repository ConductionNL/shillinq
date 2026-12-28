<?php

/**
 * BCF Submission Guard
 *
 * Lifecycle precondition for the BcfClaim schema's `submit` transition
 * (draft -> submitted, lib/Settings/register.d/
 * add-shillinq-bookkeeping-operations.json, REQ-BCF-009).
 *
 * shillinq#425: class did not exist prior to this change; the `submit`
 * transition hard-failed (RuntimeException from LifecycleGuardRegistry).
 * This was the second guard the initial (incorrect) triage flagged as a
 * possible silent financial-control bypass; confirmed instead to be a
 * hard-fail (see shillinq#425 investigation notes).
 *
 * @category Lifecycle
 * @package  OCA\Shillinq\Guard
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-07-13-missing-lifecycle-guards/tasks.md#task-2
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Guard;

/**
 * The approval-threshold rule for a BcfClaim (REQ-BCF-009). The lifecycle names
 * BcfClaimGuard::canSubmit on `submit` and `submitApproved`, because the
 * bookkeeping-bcf-vat-compensation fragment defines BcfClaim's `submit` too and
 * its guard wins the fragment merge; BcfClaimGuard applies this same rule to the
 * total it recomputes from the ledger. A claim at or below
 * its `approvalThreshold`, or without one, submits from draft. Above the
 * threshold it submits only once a controller approved it: the claim is in
 * the `approved` state and the `approvedAmount` the server recorded on
 * approval equals the current `totalClaimAmount`, so a change after approval
 * needs a new approval. The approval fields are written by the server, never
 * by the client (design.md D2).
 *
 * @spec openspec/changes/submission-approval-evidence/design.md#d3-the-guard-checks-the-recorded-amount
 */
class BcfSubmissionGuard {
	/**
	 * Precondition for `submit` and `submitApproved`.
	 *
	 * @param array<string, mixed> $claim The BcfClaim object being transitioned.
	 *
	 * @return bool True when the claim may be submitted.
	 *
	 * @spec openspec/changes/submission-approval-evidence/design.md#d3-the-guard-checks-the-recorded-amount
	 */
	public function requireApproval(array $claim): bool {
		return (new ApprovalThreshold())->allows(subject: $claim, amountField: 'totalClaimAmount');
	}//end requireApproval()
}//end class
