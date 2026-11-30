<?php

/**
 * Payment-run provider submission
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The second route for an approved payment run, beside the pain.001 bank
 * file: the run is submitted as one batch of credit transfers to a payment
 * provider through integriq, and each line's own result comes back. The run
 * must be ready exactly as for the file (approved, unchanged since approval,
 * every line with a creditor IBAN, nothing blocked) and pass the export
 * transition's duplicate guard before anything is sent. A run is submitted
 * once: a second submission is refused, naming the first. A refused line is
 * recorded with the provider's reason and leaves the other lines accepted.
 *
 * Each line is sent under the EndToEndId the pain.001 file gives it
 * (`<runNumber>-<line>`), so the statement reconciliation matches either
 * route the same way. The results live in `providerSubmission`, not on the
 * lines: the lines are frozen from approval on.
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
 * @spec openspec/changes/fees-payments-and-the-contract-register/specs/fees-payments-and-the-contract-register/spec.md#requirement-req-fpcr-004-a-payment-run-is-submitted-to-a-provider
 */

declare(strict_types=1);

namespace OCA\Shillinq\PaymentRun;

use OCA\Shillinq\Kernel\Contracts\PaymentRunSubmissionServiceInterface;
use OCA\Shillinq\Lifecycle\PaymentRunDuplicateGuard;
use OCA\Shillinq\Service\External\Integriq\IntegriqPaymentBatchAdapter;

/**
 * Submits an approved payment run to a provider through integriq.
 *
 * @spec openspec/changes/fees-payments-and-the-contract-register/specs/fees-payments-and-the-contract-register/spec.md#requirement-req-fpcr-004-a-payment-run-is-submitted-to-a-provider
 */
class PaymentRunProviderSubmission implements PaymentRunSubmissionServiceInterface {

	/**
	 * Constructor.
	 *
	 * @param PaymentRunReadiness         $readiness      What the run must be before money leaves.
	 * @param PaymentRunDuplicateGuard    $duplicateGuard The export transition's guard, asked before sending.
	 * @param IntegriqPaymentBatchAdapter $batches        Submits the batch through integriq.
	 * @param PaymentRunStore             $runs           Finds the run and stores it with its submission.
	 */
	public function __construct(
		private readonly PaymentRunReadiness $readiness,
		private readonly PaymentRunDuplicateGuard $duplicateGuard,
		private readonly IntegriqPaymentBatchAdapter $batches,
		private readonly PaymentRunStore $runs,
	) {
	}//end __construct()

	/**
	 * The run with this id, or null when there is none.
	 *
	 * @param string $id The run's id or UUID.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/changes/fees-payments-and-the-contract-register/specs/fees-payments-and-the-contract-register/spec.md#requirement-req-fpcr-004-a-payment-run-is-submitted-to-a-provider
	 */
	public function find(string $id): ?array {
		return $this->runs->find(id: $id);
	}//end find()

	/**
	 * Submit the run, record each line's result and move it to exported.
	 *
	 * @param array<string, mixed> $paymentRun The PaymentRun object array.
	 * @param string               $actor      The user who submits it.
	 * @param string|null          $sourceSlug The integriq payment source; null for the enabled one.
	 *
	 * @return array<string, mixed> `{providerSubmission, lifecycleState, paymentRun}`, or `{error, ...}`.
	 *
	 * @spec openspec/changes/fees-payments-and-the-contract-register/specs/fees-payments-and-the-contract-register/spec.md#requirement-req-fpcr-004-a-payment-run-is-submitted-to-a-provider
	 */
	public function submit(array $paymentRun, string $actor, ?string $sourceSlug = null): array {
		$refusal = $this->refusalBeforeSending(paymentRun: $paymentRun, actor: $actor);
		if ($refusal !== null) {
			return $refusal;
		}

		$answer = $this->batches->submit(batch: $this->batchOf(paymentRun: $paymentRun, sourceSlug: $sourceSlug));
		if (isset($answer['refusal']) === true) {
			return ['error' => 'provider-refused'] + $answer['refusal'];
		}

		$submission = $this->submissionOf(result: $answer['result'], actor: $actor, sourceSlug: $sourceSlug);
		if ($submission['acceptedCount'] === 0) {
			// Nothing left the administration: the run stays approved, so its bank file can still be made.
			return ['error' => 'all-lines-refused', 'lines' => $submission['lines']];
		}

		return $this->recorded(paymentRun: $paymentRun, submission: $submission);
	}//end submit()

	/**
	 * Why nothing may be sent for the run, or null when it may: submitted
	 * before (named), not ready as for the file, lines on more than one
	 * execution date, or refused by the export transition's duplicate guard.
	 *
	 * @param array<string, mixed> $paymentRun The PaymentRun object array.
	 * @param string               $actor      The user who submits it.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/changes/fees-payments-and-the-contract-register/specs/fees-payments-and-the-contract-register/spec.md#requirement-req-fpcr-004-a-payment-run-is-submitted-to-a-provider
	 */
	private function refusalBeforeSending(array $paymentRun, string $actor): ?array {
		$first = ($paymentRun['providerSubmission'] ?? null);
		if (is_array($first) === true && (string)($first['providerBatchId'] ?? '') !== '') {
			return [
				'error' => 'already-submitted',
				'providerBatchId' => (string)$first['providerBatchId'],
				'submittedAt' => (string)($first['submittedAt'] ?? ''),
				'submittedBy' => (string)($first['submittedBy'] ?? ''),
			];
		}

		$notReady = $this->readiness->refusal(paymentRun: $paymentRun);
		if ($notReady !== null) {
			return $notReady;
		}

		$dates = array_unique(
			array_map(fn (array $line): string => $this->lineDate(paymentRun: $paymentRun, line: $line), $this->lines(paymentRun: $paymentRun))
		);
		if (count($dates) > 1) {
			return ['error' => 'mixed-execution-dates', 'dates' => array_values($dates)];
		}

		$guard = $this->duplicateGuard->check(object: $paymentRun, action: 'export', userId: $actor);
		if ($guard->isAllowed() === false) {
			return ['error' => 'export-refused', 'reason' => (string)$guard->getMessage()];
		}

		return null;
	}//end refusalBeforeSending()

	/**
	 * The batch envelope integriq takes, one line per payment line under its EndToEndId.
	 *
	 * @param array<string, mixed> $paymentRun The PaymentRun object array.
	 * @param string|null          $sourceSlug The payment source, when one is named.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/fees-payments-and-the-contract-register/specs/fees-payments-and-the-contract-register/spec.md#requirement-req-fpcr-004-a-payment-run-is-submitted-to-a-provider
	 */
	private function batchOf(array $paymentRun, ?string $sourceSlug): array {
		$currency = (string)($paymentRun['currency'] ?? 'EUR');
		$lines    = [];
		foreach ($this->lines(paymentRun: $paymentRun) as $index => $line) {
			$ref     = $this->lineRef(paymentRun: $paymentRun, index: ($index + 1));
			$lines[] = [
				'lineRef' => $ref,
				'endToEndId' => $ref,
				'amount' => ['value' => number_format(round((float)($line['amount'] ?? 0), 2), 2, '.', ''), 'currency' => $currency],
				'creditorName' => (string)($line['payeeName'] ?? $line['payeeId'] ?? ''),
				'creditorIban' => (string)($line['creditorIban'] ?? ''),
				'creditorBic' => (string)($line['creditorBic'] ?? ''),
				'remittanceInformation' => (string)($line['remittanceInfo'] ?? ''),
			];
		}

		$batch = [
			'batchRef' => (string)($paymentRun['id'] ?? $paymentRun['uuid'] ?? $paymentRun['runNumber'] ?? ''),
			'debtorIban' => (string)($paymentRun['debtorAccountIban'] ?? ''),
			'executionDate' => $this->lineDate(paymentRun: $paymentRun, line: ($this->lines(paymentRun: $paymentRun)[0] ?? [])),
			'lines' => $lines,
			'correlationId' => (string)($paymentRun['runNumber'] ?? ''),
		];
		if ($sourceSlug !== null && $sourceSlug !== '') {
			$batch['sourceSlug'] = $sourceSlug;
		}

		return $batch;
	}//end batchOf()

	/**
	 * The submission as recorded on the run: the provider's batch, who and
	 * when, and one result per line with the counts.
	 *
	 * @param array<string, mixed> $result     Integriq's answer.
	 * @param string               $actor      The user who submitted it.
	 * @param string|null          $sourceSlug The payment source, when one was named.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/fees-payments-and-the-contract-register/specs/fees-payments-and-the-contract-register/spec.md#requirement-req-fpcr-004-a-payment-run-is-submitted-to-a-provider
	 */
	private function submissionOf(array $result, string $actor, ?string $sourceSlug): array {
		$lines = [];
		foreach ((array)$result['lines'] as $line) {
			$lines[] = [
				'lineRef' => (string)($line['lineRef'] ?? ''),
				'providerPaymentId' => (string)($line['providerPaymentId'] ?? ''),
				'status' => (string)($line['status'] ?? ''),
				'reason' => (string)($line['reason'] ?? ''),
			];
		}

		$accepted = count(array_filter($lines, static fn (array $line): bool => $line['status'] === 'accepted'));

		return [
			'providerBatchId' => (string)($result['providerBatchId'] ?? ''),
			'provider' => (string)($result['provider'] ?? ''),
			'sourceSlug' => (string)$sourceSlug,
			'dormant' => (bool)($result['dormant'] ?? false),
			'submittedAt' => gmdate('Y-m-d\TH:i:s\Z'),
			'submittedBy' => $actor,
			'acceptedCount' => $accepted,
			'refusedCount' => (count($lines) - $accepted),
			'lines' => $lines,
		];
	}//end submissionOf()

	/**
	 * Store the submission on the run and request approved → exported. When
	 * the store fails after the provider took the batch, the answer still
	 * carries the submission, so nobody submits it again blind.
	 *
	 * @param array<string, mixed> $paymentRun The PaymentRun object array.
	 * @param array<string, mixed> $submission The submission.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/fees-payments-and-the-contract-register/specs/fees-payments-and-the-contract-register/spec.md#requirement-req-fpcr-004-a-payment-run-is-submitted-to-a-provider
	 */
	private function recorded(array $paymentRun, array $submission): array {
		$update = array_merge(
			$paymentRun,
			[
				'providerSubmission' => $submission,
				'exportedAt' => $submission['submittedAt'],
				'lifecycleState' => 'exported',
				'status' => 'exported',
			]
		);

		$outcome = $this->runs->save(run: $update);
		if (isset($outcome['run']) === false) {
			return ['error' => 'submitted-not-recorded', 'reason' => (string)($outcome['reason'] ?? ''), 'providerSubmission' => $submission];
		}

		$run = $outcome['run'];

		return [
			'providerSubmission' => $submission,
			'lifecycleState' => (string)($run['lifecycleState'] ?? 'exported'),
			'paymentRun' => $run,
		];
	}//end recorded()

	/**
	 * The run's payment lines as a list of arrays.
	 *
	 * @param array<string, mixed> $paymentRun The PaymentRun object array.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function lines(array $paymentRun): array {
		$lines = ($paymentRun['paymentLines'] ?? []);
		if (is_array($lines) === false) {
			return [];
		}

		return array_values(array_filter($lines, 'is_array'));
	}//end lines()

	/**
	 * The day a line leaves the bank: its own requested date, else the run's.
	 *
	 * @param array<string, mixed> $paymentRun The PaymentRun object array.
	 * @param array<string, mixed> $line       The payment line.
	 *
	 * @return string
	 */
	private function lineDate(array $paymentRun, array $line): string {
		$date = trim((string)($line['requestedExecutionDate'] ?? ''));
		if ($date === '') {
			$date = (string)($paymentRun['executionDate'] ?? '');
		}

		return substr($date, 0, 10);
	}//end lineDate()

	/**
	 * The EndToEndId the pain.001 file gives a line: `<runNumber>-<line>`, `PR-<line>` without a number.
	 *
	 * @param array<string, mixed> $paymentRun The PaymentRun object array.
	 * @param int                  $index      The 1-based line index.
	 *
	 * @return string
	 */
	private function lineRef(array $paymentRun, int $index): string {
		$stem = (string)($paymentRun['runNumber'] ?? '');
		if ($stem === '') {
			$stem = 'PR';
		}

		return $stem . '-' . $index;
	}//end lineRef()
}//end class
