<?php

/**
 * Purchase Order Controller
 *
 * Server-authoritative API for the 3-way-match Purchase Order sub-ledger.
 * Implements member 02 of the bookkeeping-purchase-order-3way chain: it exposes
 * the PO create, read, send-transition and approval-chain-preview endpoints over
 * the PurchaseOrderService. Every endpoint is #[NoAdminRequired] (admin posture
 * is the NC SecurityMiddleware default — controllers without the attribute are
 * admin-only, see [[nc-security-defaults]]); a manual user-session guard rejects
 * anonymous callers and the administration scope is validated via
 * AdministrationContextService so cross-tenant access is masked as 404
 * (ADR-005 IDOR-safe). No stack traces are returned to the client.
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
 * @spec openspec/specs/bookkeeping-purchase-order-core/spec.md
 * @spec openspec/specs/bookkeeping-purchase-order-3way/spec.md#req-po3w-002
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Controller;

use OCA\Shillinq\Support\Cents;
use OCA\Shillinq\Kernel\AppIdentity;
use OCA\Shillinq\Kernel\Contracts\AdministrationContextServiceInterface;
use OCA\Shillinq\Kernel\Contracts\PurchaseOrderServiceInterface;
use OCA\Shillinq\Service\PurchaseOrderApprovalTiers;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * Purchase-order REST endpoints (create / preview / send-transition).
 *
 * @spec openspec/specs/bookkeeping-purchase-order-core/spec.md
 */
class PurchaseOrderController extends Controller {
	/**
	 * Short-slug identifier pattern shared by every scope parameter (path/query).
	 *
	 * @var string
	 */
	private const ID_PATTERN = '/^[A-Za-z0-9_.\\-]{1,64}$/';

	/**
	 * Constructor.
	 *
	 * @param IRequest $request The request object.
	 * @param PurchaseOrderServiceInterface $purchaseOrderService The PO service (server-authoritative).
	 * @param AdministrationContextServiceInterface $administrationContext IDOR + tenant scope.
	 * @param IUserSession $userSession User session guard.
	 * @param LoggerInterface $logger Logger (no stack traces to client).
	 * @param IL10N $l10n Translation service for error-response messages (ADR-050).
	 * @param PurchaseOrderApprovalTiers $approvalTiers The approver tiers the schema declares.
	 *
	 * @return void
	 */
	public function __construct(
		IRequest $request,
		private readonly PurchaseOrderServiceInterface $purchaseOrderService,
		private readonly AdministrationContextServiceInterface $administrationContext,
		private readonly IUserSession $userSession,
		private readonly LoggerInterface $logger,
		private readonly IL10N $l10n,
		private readonly PurchaseOrderApprovalTiers $approvalTiers = new PurchaseOrderApprovalTiers(),
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);

	}//end __construct()

	/**
	 * Create a purchase order in draft, routed to its approvers.
	 *
	 * POST /api/purchase-orders
	 * Body: administrationId, supplierId, costCenter, projectCode (optional),
	 *       currency (optional, default EUR), lines: [{ productCode, quantity,
	 *       unitPrice, vatRate, glAccount, lineNumber? }, ...], notes (optional).
	 *
	 * @return JSONResponse 201 with the persisted PurchaseOrder; 400 on validation;
	 *                      401 anonymous; 404 on cross-tenant; 500 without stack trace.
	 *
	 * @spec openspec/specs/bookkeeping-purchase-order-core/spec.md
	 * @spec openspec/changes/security-endpoint-guards/specs/security-endpoint-guards/spec.md#req-001
	 * @e2e exclude API-only endpoint, no UI surface (security-endpoint-guards)
	 */
	#[NoAdminRequired]
	public function create(): JSONResponse {
		if ($this->userSession->getUser() === null) {
			return new JSONResponse(['error' => 'Not logged in'], Http::STATUS_UNAUTHORIZED);
		}

		$administrationId = $this->scopeParam(name: 'administrationId');
		// IDOR check — mask cross-tenant as 404 (ADR-005).
		$refusal = $this->administrationRefusal(administrationId: $administrationId, notFound: 'Administration not found');
		if ($refusal !== null) {
			return $refusal;
		}

		return $this->created(administrationId: $administrationId);
	}//end create()

	/**
	 * Create the purchase order from the posted form.
	 *
	 * @param string $administrationId The authorised administration.
	 *
	 * @return JSONResponse 201 with the order, 400 on a validation refusal, or a logged 500.
	 *
	 * @spec openspec/specs/bookkeeping-purchase-order-core/spec.md
	 */
	private function created(string $administrationId): JSONResponse {
		$payload = $this->orderPayload();

		try {
			$po = $this->purchaseOrderService->createPurchaseOrder(
				administrationId: $administrationId,
				payload: $payload
			);
		} catch (\RuntimeException $e) {
			return $this->creationRejected(administrationId: $administrationId, e: $e);
		} catch (\Throwable $e) {
			return $this->creationFailed(administrationId: $administrationId, e: $e);
		}

		return new JSONResponse($po, Http::STATUS_CREATED);
	}//end created()

	/**
	 * The posted purchase order form, with the framework agreement a call-off
	 * draws on and the requisition it fulfils.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/archive/2026-11-26-purchasing-call-offs-and-reorder-proposals/specs/procurement-governance/spec.md (REQ-PG-005)
	 */
	private function orderPayload(): array {
		return [
			'supplierId' => trim((string)$this->request->getParam('supplierId', '')),
			'costCenter' => trim((string)$this->request->getParam('costCenter', '')),
			'projectCode' => trim((string)$this->request->getParam('projectCode', '')),
			'currency' => trim((string)$this->request->getParam('currency', 'EUR')),
			'lines' => (array)$this->request->getParam('lines', []),
			'notes' => (string)$this->request->getParam('notes', ''),
			'frameworkAgreementId' => trim((string)$this->request->getParam('frameworkAgreementId', '')),
			'requisitionId' => trim((string)$this->request->getParam('requisitionId', '')),
		];
	}//end orderPayload()

	/**
	 * Log a refused creation and answer 400 without the exception.
	 *
	 * @param string            $administrationId The administration.
	 * @param \RuntimeException $e                The refusal.
	 *
	 * @return JSONResponse
	 */
	private function creationRejected(string $administrationId, \RuntimeException $e): JSONResponse {
		$this->logger->error(
			'PurchaseOrderController: purchase order creation rejected',
			['administrationId' => $administrationId, 'exception' => $e->getMessage()]
		);
		return new JSONResponse(
			[
				'message' => $this->l10n->t('Unable to create purchase order — check the required fields'),
				'error' => 'purchase-order-create-invalid',
			],
			Http::STATUS_BAD_REQUEST
		);
	}//end creationRejected()

	/**
	 * Log a failed creation and answer 500 without a stack trace.
	 *
	 * @param string     $administrationId The administration.
	 * @param \Throwable $e                The failure.
	 *
	 * @return JSONResponse
	 */
	private function creationFailed(string $administrationId, \Throwable $e): JSONResponse {
		$this->logger->error(
			'PurchaseOrderController: failed to create purchase order',
			['administrationId' => $administrationId, 'exception' => $e->getMessage()]
		);
		return new JSONResponse(
			[
				'message' => $this->l10n->t('Unable to create purchase order'),
				'error' => 'purchase-order-create-failed',
			],
			Http::STATUS_INTERNAL_SERVER_ERROR
		);
	}//end creationFailed()

	/**
	 * Preview the approvers a given amount will need.
	 *
	 * GET /api/purchase-orders/approval-chain?amount=18500
	 * Useful for the PO form: the Vue layer renders the chip set as the user
	 * types. The amount is in euro and server-validated; non-numeric or
	 * non-positive values return an empty chain. The roles come from the tiers
	 * the PurchaseOrder schema declares for OpenRegister's approval chain
	 * (REQ-PAD-001), so the preview and the real steps never disagree.
	 *
	 * @return JSONResponse 200 with {chain: [...]} ; 401 anonymous.
	 *
	 * @spec openspec/changes/archive/2026-11-30-purchasing-approval-delegation/tasks.md#task-1.3
	 *
	 * @no-admin-idor-exempt Stateless policy calculator — reads no storage and takes no
	 *     object reference. The only input is a numeric amount; it goes to
	 *     PurchaseOrderApprovalTiers::rolesFor(), which compares the amount in cents
	 *     against the tiers in the shipped schema fragment and returns role NAMES
	 *     (teamleider / facility_manager / procurement_manager) with an order index. No
	 *     ObjectService call, no mapper, no PurchaseOrder is loaded, and no administration
	 *     appears in the call at all — the neighbouring create() and send() methods, which
	 *     DO reach storage, carry the canAccess() 404-masking guard. The response reveals
	 *     only the app-global approval thresholds, which are the same for every tenant and
	 *     are documented in the spec; substituting any amount reaches no one else's data.
	 *     Verify by reading lib/Service/PurchaseOrderApprovalTiers.php::rolesFor().
	 */
	#[NoAdminRequired]
	public function previewApprovalChain(): JSONResponse {
		if ($this->userSession->getUser() === null) {
			return new JSONResponse(['error' => 'Not logged in'], Http::STATUS_UNAUTHORIZED);
		}

		$amount = (float)$this->request->getParam('amount', 0);
		if ($amount < 0.0) {
			$amount = 0.0;
		}

		$chain = $this->approvalTiers->rolesFor(cents: Cents::fromAmount(amount: $amount));

		return new JSONResponse(['chain' => $chain], Http::STATUS_OK);
	}//end previewApprovalChain()

	/**
	 * Which dispatch channels can take an order, and why one cannot.
	 *
	 * GET /api/purchase-orders/dispatch-channels
	 * The detail page disables a channel that is not there and shows the
	 * reason, instead of offering a send that would only be logged.
	 *
	 * @return JSONResponse 200 with {peppol: {available, reason}, email: {available, reason}}; 401 anonymous.
	 *
	 * @spec openspec/changes/archive/2026-11-24-purchasing-order-dispatch-and-receipt/tasks.md#task-3.2
	 *
	 * @no-admin-idor-exempt Instance-wide capability read — takes no object reference
	 *     and reads no storage: it reports whether a Peppol adapter and a mail channel
	 *     are bound (PurchaseOrderService::dispatchChannels()), which is the same for
	 *     every tenant. Verify by reading that method.
	 */
	#[NoAdminRequired]
	public function dispatchChannels(): JSONResponse {
		if ($this->userSession->getUser() === null) {
			return new JSONResponse(['error' => 'Not logged in'], Http::STATUS_UNAUTHORIZED);
		}

		return new JSONResponse($this->purchaseOrderService->dispatchChannels(), Http::STATUS_OK);
	}//end dispatchChannels()

	/**
	 * Attempt to advance a purchase order's lifecycle to "sent".
	 *
	 * POST /api/purchase-orders/{id}/send
	 * Body: administrationId.
	 * Server refuses the transition until OpenRegister's approval chain has
	 * approved the order (REQ-PO3W-001 send-block, REQ-PAD-001). The Vue layer
	 * never grants the transition.
	 *
	 * @param string $id The PO id (path parameter).
	 *
	 * @return JSONResponse 200 with the updated PO; 400 on validation; 401
	 *                      anonymous; 404 on cross-tenant / missing PO; 409 when
	 *                      the order is not approved; 500 without stack trace.
	 *
	 * @spec openspec/specs/bookkeeping-purchase-order-core/spec.md
	 */
	#[NoAdminRequired]
	public function send(string $id): JSONResponse {
		$transition = $this->orderTransition(id: $id, transition: 'send');
		if ($transition instanceof JSONResponse) {
			return $transition;
		}

		return $this->transitioned(
			transition: $transition,
			act: fn (): array => $this->purchaseOrderService->markSent(
				administrationId: $transition->administrationId,
				purchaseOrderId: $transition->purchaseOrderId
			)
		);
	}//end send()

	/**
	 * Transmit an approved PO to its supplier via Peppol BIS Ordering 3.0.
	 *
	 * POST /api/purchase-orders/{id}/transmit/peppol
	 * Body: administrationId.
	 * Server enforces the approval-complete precondition (REQ-PO3W-001 send-block)
	 * and routes the document through the openconnector Peppol Access Point. On
	 * success the response carries the updated PO with `peppolMessageId` +
	 * `peppolSentAt`; when the supplier is not Peppol-registered the server
	 * automatically falls back to PDF + email and records
	 * `peppolFallbackReason` (REQ-PO3W-002 D2 — graceful, never silent).
	 *
	 * @param string $id The PO id (path parameter).
	 *
	 * @return JSONResponse 200 with the updated PO; 400 on validation; 401
	 *                      anonymous; 404 on cross-tenant / missing PO; 409 when
	 *                      the order is not approved; 500 without stack trace.
	 *
	 * @spec openspec/specs/bookkeeping-purchase-order-3way/spec.md#req-po3w-002
	 */
	#[NoAdminRequired]
	public function transmitPeppol(string $id): JSONResponse {
		$transition = $this->orderTransition(id: $id, transition: 'peppol');
		if ($transition instanceof JSONResponse) {
			return $transition;
		}

		return $this->transitioned(
			transition: $transition,
			act: fn (): array => $this->purchaseOrderService->sendToPeppol(
				administrationId: $transition->administrationId,
				purchaseOrderId: $transition->purchaseOrderId
			)
		);
	}//end transmitPeppol()

	/**
	 * Transmit an approved PO to its supplier via PDF + email fallback.
	 *
	 * POST /api/purchase-orders/{id}/transmit/email
	 * Body: administrationId, fallbackReason (optional).
	 * The fallbackReason audits why the operator chose the manual path; an empty
	 * value defaults to `manual_pdf_email_fallback`. Server-side guarantees
	 * are identical to the Peppol path (approval-complete precondition + IDOR).
	 *
	 * @param string $id The PO id (path parameter).
	 *
	 * @return JSONResponse 200 with the updated PO; 400 on validation; 401
	 *                      anonymous; 404 on cross-tenant / missing PO; 409 when
	 *                      the order is not approved; 500 without stack trace.
	 *
	 * @spec openspec/specs/bookkeeping-purchase-order-3way/spec.md#req-po3w-002
	 */
	#[NoAdminRequired]
	public function transmitEmail(string $id): JSONResponse {
		$transition = $this->orderTransition(id: $id, transition: 'email');
		if ($transition instanceof JSONResponse) {
			return $transition;
		}

		return $this->transitioned(
			transition: $transition,
			act: fn (): array => $this->purchaseOrderService->sendToPDFEmail(
				administrationId: $transition->administrationId,
				purchaseOrderId: $transition->purchaseOrderId,
				fallbackReason: trim((string)$this->request->getParam('fallbackReason', ''))
			)
		);
	}//end transmitEmail()

	/**
	 * Read and validate a scope parameter, returning '' when blank/malformed.
	 *
	 * @param string $name Parameter name (body for POST / query for GET).
	 *
	 * @return string The validated value or '' (blank/malformed).
	 */
	private function scopeParam(string $name): string {
		$value = trim((string)$this->request->getParam($name, ''));
		if ($value === '' || preg_match(self::ID_PATTERN, $value) !== 1) {
			return '';
		}

		return $value;
	}//end scopeParam()

	/**
	 * The authorised transition, or the refusal: 401 anonymous, 400 on a
	 * malformed id or without a well-formed administration, a masked 404
	 * outside the administration — in that order.
	 *
	 * @param string $id         The purchase order id.
	 * @param string $transition send, peppol or email.
	 *
	 * @return PurchaseOrderTransition|JSONResponse
	 *
	 * @spec openspec/specs/bookkeeping-purchase-order-3way/spec.md#req-po3w-002
	 */
	private function orderTransition(string $id, string $transition): PurchaseOrderTransition|JSONResponse {
		if ($this->userSession->getUser() === null) {
			return new JSONResponse(['error' => 'Not logged in'], Http::STATUS_UNAUTHORIZED);
		}

		if (preg_match(self::ID_PATTERN, $id) !== 1) {
			return new JSONResponse(['error' => 'Invalid purchase order id'], Http::STATUS_BAD_REQUEST);
		}

		$administrationId = $this->scopeParam(name: 'administrationId');
		return $this->administrationRefusal(administrationId: $administrationId, notFound: 'Purchase order not found')
			?? new PurchaseOrderTransition(purchaseOrderId: $id, administrationId: $administrationId, transition: $transition);
	}//end orderTransition()

	/**
	 * The 400 without a well-formed administration, or the masked 404 when the
	 * caller may not access it (ADR-005).
	 *
	 * @param string $administrationId The validated administration ('' when blank or malformed).
	 * @param string $notFound         The 404 error, naming what is masked.
	 *
	 * @return JSONResponse|null The refusal, or null.
	 *
	 * @spec openspec/specs/bookkeeping-purchase-order-3way/spec.md#req-po3w-002
	 */
	private function administrationRefusal(string $administrationId, string $notFound): ?JSONResponse {
		if ($administrationId === '') {
			return new JSONResponse(['error' => 'administrationId is required'], Http::STATUS_BAD_REQUEST);
		}

		if ($this->administrationContext->canAccess(administrationId: $administrationId) === false) {
			return new JSONResponse(['error' => $notFound], Http::STATUS_NOT_FOUND);
		}

		return null;
	}//end administrationRefusal()

	/**
	 * Make the transition: 200 with the order; a refusal is 404 when the order
	 * is missing and 409 otherwise (an incomplete chain); any other failure a
	 * logged 500.
	 *
	 * @param PurchaseOrderTransition $transition The authorised transition.
	 * @param callable                $act        The service call making it.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/bookkeeping-purchase-order-3way/spec.md#req-po3w-002
	 */
	private function transitioned(PurchaseOrderTransition $transition, callable $act): JSONResponse {
		try {
			$po = $act();
		} catch (\RuntimeException $e) {
			// Distinguish missing PO (404) from incomplete chain (409).
			$message = $e->getMessage();
			if (str_contains($message, 'not found') === true) {
				return new JSONResponse(['error' => $message], Http::STATUS_NOT_FOUND);
			}

			return new JSONResponse(['error' => $message], Http::STATUS_CONFLICT);
		} catch (\Throwable $e) {
			$this->logger->error($transition->failureLog(), $transition->logContext(exception: $e));
			return new JSONResponse(['error' => $transition->failureError()], Http::STATUS_INTERNAL_SERVER_ERROR);
		}

		return new JSONResponse($po, Http::STATUS_OK);
	}//end transitioned()
}//end class
