<?php

/**
 * Shillinq PaymentRunSubmissionController
 *
 * POST /api/v1/payment-runs/{id}/submit: submit an approved payment run to a
 * payment provider through integriq, beside the bank file export. Guarded
 * like the export: a signed-in caller of the run's administration; a run the
 * caller may not see answers 404.
 *
 * @category Controller
 * @package  OCA\Shillinq\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/fees-payments-and-the-contract-register/specs/fees-payments-and-the-contract-register/spec.md#requirement-req-fpcr-004-a-payment-run-is-submitted-to-a-provider
 */

declare(strict_types=1);

namespace OCA\Shillinq\Controller;

use OCA\Shillinq\Kernel\AppIdentity;
use OCA\Shillinq\Kernel\Contracts\AdministrationContextServiceInterface;
use OCA\Shillinq\Kernel\Contracts\PaymentRunSubmissionServiceInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * HTTP API for submitting a payment run to a provider.
 *
 * @spec openspec/changes/fees-payments-and-the-contract-register/specs/fees-payments-and-the-contract-register/spec.md#requirement-req-fpcr-004-a-payment-run-is-submitted-to-a-provider
 */
class PaymentRunSubmissionController extends Controller {

	/**
	 * The errors that mean the run is in the wrong state for a submission.
	 *
	 * @var list<string>
	 */
	private const CONFLICTS = ['not-approved', 'already-submitted', 'changed-after-approval'];

	/**
	 * Constructor.
	 *
	 * @param IRequest                              $request               The request.
	 * @param PaymentRunSubmissionServiceInterface  $submissions           Finds and submits the run.
	 * @param AdministrationContextServiceInterface $administrationContext The caller and their administrations (ADR-005 guard).
	 * @param LoggerInterface                       $logger                Logs an unexpected failure.
	 */
	public function __construct(
		IRequest $request,
		private readonly PaymentRunSubmissionServiceInterface $submissions,
		private readonly AdministrationContextServiceInterface $administrationContext,
		private readonly LoggerInterface $logger,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * Submit the run (POST /api/v1/payment-runs/{id}/submit, optional `sourceSlug`).
	 *
	 * 200 with the submission; 401 signed out; 404 for a run the caller may not
	 * see; 409 when the run is not approved as it stands or was submitted
	 * before (naming the first); 422 for any other refusal, the provider's included.
	 *
	 * @param string $id The PaymentRun id or UUID.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/fees-payments-and-the-contract-register/specs/fees-payments-and-the-contract-register/spec.md#requirement-req-fpcr-004-a-payment-run-is-submitted-to-a-provider
	 * @e2e exclude API-only endpoint; its board ShBetaalrun is not built yet
	 */
	#[NoAdminRequired]
	public function submit(string $id): JSONResponse {
		$actor = (string)$this->administrationContext->currentUserId();
		if ($actor === '') {
			return new JSONResponse(['error' => 'Not logged in'], Http::STATUS_UNAUTHORIZED);
		}

		try {
			$run = $this->accessibleRun(id: $id);
			if ($run === null) {
				return new JSONResponse(['error' => 'Not found'], Http::STATUS_NOT_FOUND);
			}

			$result = $this->submissions->submit(paymentRun: $run, actor: $actor, sourceSlug: $this->sourceSlug());
		} catch (Throwable $e) {
			$this->logger->error('PaymentRunSubmissionController: submission failed', ['exception' => $e->getMessage()]);
			return new JSONResponse(['error' => 'Internal error'], Http::STATUS_INTERNAL_SERVER_ERROR);
		}

		return new JSONResponse($result, $this->statusOf(result: $result));
	}//end submit()

	/**
	 * The run the caller may act on, or null: not found, or outside the
	 * caller's administrations (masked as not found, ADR-005).
	 *
	 * @param string $id The PaymentRun id or UUID.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @throws Throwable When the run cannot be read; submit() answers that with a logged 500.
	 *
	 * @spec openspec/changes/fees-payments-and-the-contract-register/specs/fees-payments-and-the-contract-register/spec.md#requirement-req-fpcr-004-a-payment-run-is-submitted-to-a-provider
	 */
	private function accessibleRun(string $id): ?array {
		$run = $this->submissions->find(id: $id);
		if ($run === null || $this->administrationContext->canAccess(administrationId: (string)($run['administrationId'] ?? '')) === false) {
			return null;
		}

		return $run;
	}//end accessibleRun()

	/**
	 * The payment source the caller named, or null for integriq's enabled one.
	 *
	 * @return string|null
	 */
	private function sourceSlug(): ?string {
		$slug = trim((string)$this->request->getParam('sourceSlug', ''));
		if ($slug === '') {
			return null;
		}

		return $slug;
	}//end sourceSlug()

	/**
	 * The HTTP status of a submission result.
	 *
	 * @param array<string, mixed> $result The service result.
	 *
	 * @return int
	 */
	private function statusOf(array $result): int {
		if (isset($result['error']) === false) {
			return Http::STATUS_OK;
		}

		if (in_array($result['error'], self::CONFLICTS, true) === true) {
			return Http::STATUS_CONFLICT;
		}

		return Http::STATUS_UNPROCESSABLE_ENTITY;
	}//end statusOf()
}//end class
