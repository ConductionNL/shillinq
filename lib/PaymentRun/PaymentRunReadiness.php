<?php

/**
 * Payment-run readiness
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * What a payment run must be before money leaves the administration, by any
 * route: approved, unchanged since approval (the approval lock's digest),
 * every line with a creditor IBAN, and no line paying a blocked invoice. The
 * bank file export and the provider submission both ask it, so a run one
 * route refuses the other refuses too.
 *
 * @category PaymentRun
 * @package  OCA\Shillinq\PaymentRun
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/payment-run-sepa-export/spec.md
 * @spec openspec/changes/fees-payments-and-the-contract-register/specs/fees-payments-and-the-contract-register/spec.md#requirement-req-fpcr-004-a-payment-run-is-submitted-to-a-provider
 */

declare(strict_types=1);

namespace OCA\Shillinq\PaymentRun;

use Psr\Log\LoggerInterface;

/**
 * Refuses a payment run money may not leave for.
 *
 * @spec openspec/changes/fees-payments-and-the-contract-register/specs/fees-payments-and-the-contract-register/spec.md#requirement-req-fpcr-004-a-payment-run-is-submitted-to-a-provider
 */
final class PaymentRunReadiness {

	/**
	 * The approval lock rules: the digest of a run's lines as approved. Stateless.
	 *
	 * @var PaymentRunApprovalLock
	 */
	private readonly PaymentRunApprovalLock $approvalLock;

	/**
	 * Constructor.
	 *
	 * @param PaymentBlockChecker $blockChecker Names blocked and disputed lines (REQ-BPR-005).
	 * @param LoggerInterface     $logger       Logs each refusal.
	 */
	public function __construct(
		private readonly PaymentBlockChecker $blockChecker,
		private readonly LoggerInterface $logger,
	) {
		$this->approvalLock = new PaymentRunApprovalLock();

	}//end __construct()

	/**
	 * Why money may not leave for the run, or null when it may: it must be
	 * approved, every line needs a creditor IBAN, and (REQ-BPR-005) a block
	 * set after approval stops the file before it is written.
	 *
	 * @param array<string, mixed> $paymentRun The PaymentRun object array.
	 *
	 * @return array<string, mixed>|null The refusal envelope, or null.
	 *
	 * @spec openspec/specs/payment-run-sepa-export/spec.md
	 * @spec openspec/changes/fees-payments-and-the-contract-register/specs/fees-payments-and-the-contract-register/spec.md#requirement-req-fpcr-004-a-payment-run-is-submitted-to-a-provider
	 */
	public function refusal(array $paymentRun): array|null {
		$state = (string)($paymentRun['lifecycleState'] ?? $paymentRun['status'] ?? '');
		if ($state !== 'approved') {
			$this->logger->warning('PaymentRunReadiness: run not approved', ['state' => $state]);
			return ['error' => 'not-approved', 'state' => $state];
		}

		if ($this->changedSinceApproval(paymentRun: $paymentRun) === true) {
			$this->logger->warning('PaymentRunReadiness: run differs from what was approved', ['runNumber' => ($paymentRun['runNumber'] ?? '')]);
			return ['error' => 'changed-after-approval'];
		}

		$missing = $this->linesMissingCreditorIban(paymentRun: $paymentRun);
		if ($missing !== []) {
			$this->logger->warning('PaymentRunReadiness: lines missing creditorIban', ['lines' => $missing]);
			return ['error' => 'missing-creditor-iban', 'lines' => $missing];
		}

		$blocked = $this->blockChecker->blockedLines(paymentRun: $paymentRun);
		if ($blocked !== []) {
			$this->logger->warning('PaymentRunReadiness: run pays a blocked invoice', ['invoices' => array_column($blocked, 'invoiceNumber')]);
			return ['error' => 'payment-blocked', 'blocked' => $blocked];
		}

		return null;
	}//end refusal()

	/**
	 * Return the 1-based indexes of lines that have no creditorIban.
	 *
	 * @param array<string, mixed> $paymentRun The PaymentRun object array.
	 *
	 * @return array<int, int>
	 */
	private function linesMissingCreditorIban(array $paymentRun): array {
		$lines = ($paymentRun['paymentLines'] ?? []);
		if (is_array($lines) === false) {
			return [];
		}

		$missing = [];
		$index = 0;
		foreach (array_values($lines) as $line) {
			$index++;
			$iban = '';
			if (is_array($line) === true) {
				$iban = trim((string)($line['creditorIban'] ?? ''));
			}

			if ($iban === '') {
				$missing[] = $index;
			}
		}

		return $missing;
	}//end linesMissingCreditorIban()

	/**
	 * Whether the run's lines differ from what was approved. A run approved
	 * before the approval lock stamped a digest has been frozen since, so the
	 * lines it holds are the approved ones.
	 *
	 * @param array<string, mixed> $paymentRun The PaymentRun object array.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/payment-run-four-eyes/spec.md
	 */
	private function changedSinceApproval(array $paymentRun): bool {
		if ($this->approvalLock->approvedBeforeLock(run: $paymentRun) === true) {
			$this->logger->info(
				'PaymentRunReadiness: run approved before the approval lock, exported without a digest',
				['runNumber' => ($paymentRun['runNumber'] ?? '')]
			);
			return false;
		}

		$approvedDigest = (string)($paymentRun['approvedLinesDigest'] ?? '');

		return $approvedDigest === '' || hash_equals($approvedDigest, $this->approvalLock->digest(run: $paymentRun)) === false;
	}//end changedSinceApproval()
}//end class
