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
 * @spec openspec/changes/archive/2026-07-13-missing-lifecycle-guards/tasks.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Guard;

use OCA\Shillinq\Kernel\Contracts\VatPositionServiceInterface;
use Psr\Log\LoggerInterface;

/**
 * Guards VatReturn `submit` and `submitApproved` (REQ-VBTW-006). A return at or below
 * its `approvalThreshold`, or without one, submits from draft. Above the
 * threshold it submits only once a controller approved it: the return is in
 * the `approved` state and the `approvedAmount` the server recorded on
 * approval equals the current `amount`, so a change after approval
 * needs a new approval. The approval fields are written by the server, never
 * by the client (design.md D2).
 *
 * The amount the threshold judges is the payable amount recomputed from the
 * ledger, never the written `amount` (REQ-VBTW-006), so lowering `amount`
 * cannot skip the approval. It fails closed: when the amount cannot be
 * computed, the return is not submitted.
 *
 * @spec openspec/changes/submission-approval-evidence/design.md#d3-the-guard-checks-the-recorded-amount
 * @spec openspec/changes/vat-threshold-on-computed-amount/specs/bookkeeping-vat-btw-filing/spec.md
 */
class VatSubmissionGuard {
	/**
	 * Construct the guard.
	 *
	 * @param VatPositionServiceInterface $returns Recomputes the amount from the ledger.
	 * @param LoggerInterface  $logger  Logs a refusal caused by an amount that cannot be computed.
	 */
	public function __construct(
		private readonly VatPositionServiceInterface $returns,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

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
		// No threshold means no approval is needed, so the amount is not computed.
		if (($return['approvalThreshold'] ?? null) === null) {
			return true;
		}

		$computed = $this->computedAmount(return: $return);
		if ($computed === null) {
			return false;
		}

		return (new ApprovalThreshold())->allows(subject: array_merge($return, ['amount' => $computed]), amountField: 'amount');
	}//end requireApproval()

	/**
	 * The amount the ledger computes for a return, or null when it cannot (fail-closed).
	 *
	 * @param array<string, mixed> $return The VatReturn data.
	 *
	 * @return float|null The payable amount, null when the ledger fails or has none.
	 */
	private function computedAmount(array $return): ?float {
		try {
			return $this->returns->payableOf(return: $return);
		} catch (\Throwable $e) {
			$this->logger->error(
				'VatSubmissionGuard: the return amount could not be computed, denying submit (fail-closed)',
				['exception' => $e->getMessage()]
			);
			return null;
		}
	}//end computedAmount()
}//end class
