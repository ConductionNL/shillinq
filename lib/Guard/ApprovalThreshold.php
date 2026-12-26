<?php

/**
 * Approval Threshold
 *
 * The one rule both submission guards apply: a VatReturn or BcfClaim at or
 * below its `approvalThreshold`, or without one, may be submitted; above it
 * only once approved for exactly its current amount. The guard judges the
 * incoming data, whose state is already `submitted`, so it reads the approval
 * the server recorded rather than the state.
 *
 * @category Guard
 * @package  OCA\Shillinq\Guard
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/submission-approval-evidence/design.md#d3-the-guard-checks-the-recorded-amount
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Guard;

/**
 * Whether an amount may be submitted, given its threshold and approval.
 *
 * @spec openspec/changes/submission-approval-evidence/design.md#d3-the-guard-checks-the-recorded-amount
 */
final class ApprovalThreshold {

	/**
	 * Whether the object may be submitted.
	 *
	 * @param array<string, mixed> $subject     The VatReturn or BcfClaim.
	 * @param string               $amountField The field that holds its amount.
	 *
	 * @return bool True when it may be submitted.
	 *
	 * @spec openspec/changes/submission-approval-evidence/design.md#d3-the-guard-checks-the-recorded-amount
	 */
	public function allows(array $subject, string $amountField): bool {
		$threshold = ($subject['approvalThreshold'] ?? null);
		$amount    = (float)($subject[$amountField] ?? 0);
		if ($threshold === null || $amount <= (float)$threshold) {
			return true;
		}

		return $this->approvedFor(subject: $subject, amount: $amount);
	}//end allows()

	/**
	 * Whether the object carries a server-written approval of this amount.
	 *
	 * The guard sees the incoming data, whose state is already the target
	 * (`submitted`), so the evidence is the approval itself: only the approval
	 * stamps approvedBy and approvedAmount (design.md D2).
	 *
	 * @param array<string, mixed> $subject The VatReturn or BcfClaim.
	 * @param float                $amount  Its current amount.
	 *
	 * @return bool True when it is approved for exactly this amount.
	 *
	 * @spec openspec/changes/submission-approval-evidence/design.md#d3-the-guard-checks-the-recorded-amount
	 */
	private function approvedFor(array $subject, float $amount): bool {
		$approved   = ($subject['approvedAmount'] ?? null);
		$approvedBy = ($subject['approvedBy'] ?? null);
		if (is_string($approvedBy) === false || trim($approvedBy) === '' || is_numeric($approved) === false) {
			return false;
		}

		return abs((float)$approved - $amount) < 0.005;
	}//end approvedFor()
}//end class
