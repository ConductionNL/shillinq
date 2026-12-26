<?php

/**
 * VAT Submission Guard
 *
 * Lifecycle precondition for the VatReturn schema's `submit` transition
 * (draft -> submitted, lib/Settings/register.d/
 * add-shillinq-bookkeeping-operations.json, REQ-VBTW-006).
 *
 * shillinq#425: class did not exist prior to this change; the `submit`
 * transition hard-failed (RuntimeException from LifecycleGuardRegistry).
 * This was one of the two guards the initial (incorrect) triage flagged as
 * a possible silent financial-control bypass; confirmed instead to be a
 * hard-fail (see shillinq#425 investigation notes on
 * LifecycleGuardRegistry::resolve() / LifecycleValidationListener).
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
 * @spec openspec/changes/missing-lifecycle-guards/tasks.md#task-2
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Guard;

/**
 * Guards VatReturn `submit` and `submitApproved` (REQ-VBTW-006). A return at or below
 * its `approvalThreshold`, or without one, submits from draft. Above the
 * threshold it submits only once a controller approved it: the return is in
 * the `approved` state and the `approvedAmount` the server recorded on
 * approval equals the current `amount`, so a change after approval
 * needs a new approval. The approval fields are written by the server, never
 * by the client (design.md D2).
 *
 * @spec openspec/changes/submission-approval-evidence/design.md#d3-the-guard-checks-the-recorded-amount
 */
class VatSubmissionGuard {
	/**
	 * Precondition for `submit` and `submitApproved`.
	 *
	 * @param array<string, mixed> $return The VatReturn object being transitioned.
	 *
	 * @return bool True when the return may be submitted.
	 *
	 * @spec openspec/changes/submission-approval-evidence/design.md#d3-the-guard-checks-the-recorded-amount
	 */
	public function requireApproval(array $return): bool {
		return (new ApprovalThreshold())->allows(subject: $return, amountField: 'amount');
	}//end requireApproval()
}//end class
