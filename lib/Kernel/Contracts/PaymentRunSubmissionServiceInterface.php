<?php

/**
 * Contract of PaymentRunProviderSubmission
 *
 * The public surface of PaymentRunProviderSubmission that other components call, so they depend
 * on this contract instead of the implementation.
 *
 * @category  Kernel
 * @package   OCA\Shillinq\Kernel\Contracts
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/shillinq
 *
 * @spec exclude Structural contract, no functional requirement.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Kernel\Contracts;

/**
 * Contract of PaymentRunProviderSubmission.
 *
 * @category Kernel
 * @package  OCA\Shillinq\Kernel\Contracts
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/shillinq
 *
 * @spec exclude Structural contract, no functional requirement.
 */
interface PaymentRunSubmissionServiceInterface {

	/**
	 * The run with this id, or null when there is none.
	 *
	 * @param string $id The run's id or UUID.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/changes/fees-payments-and-the-contract-register/specs/fees-payments-and-the-contract-register/spec.md#requirement-req-fpcr-004-a-payment-run-is-submitted-to-a-provider
	 */
	public function find(string $id): ?array;

	/**
	 * Submit an approved run to a payment provider through integriq, record each line's result and move it to exported.
	 *
	 * @param array<string, mixed> $paymentRun The PaymentRun object array.
	 * @param string               $actor      The user who submits it.
	 * @param string|null          $sourceSlug The integriq payment source; null for the enabled one.
	 *
	 * @return array<string, mixed> `{providerSubmission, lifecycleState, paymentRun}`, or `{error, ...}`.
	 *
	 * @spec openspec/changes/fees-payments-and-the-contract-register/specs/fees-payments-and-the-contract-register/spec.md#requirement-req-fpcr-004-a-payment-run-is-submitted-to-a-provider
	 */
	public function submit(array $paymentRun, string $actor, ?string $sourceSlug = null): array;
}//end interface
