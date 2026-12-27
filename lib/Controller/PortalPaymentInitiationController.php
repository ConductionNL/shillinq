<?php

/**
 * Shillinq Portal Payment Initiation Controller (portal-payment-initiation, A6 receiver).
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The receiving end of portaliq's server-to-server `pay` action forward
 * (ADR-046 contract v2, A6 — see `PortalContributionProvider`'s `customer`
 * manifest). The route is `#[PublicPage]` + `#[NoCSRFRequired]` because the
 * caller is portaliq's backend, not a browser: the `X-Portal-Subject`
 * assertion IS the authentication, verified by `PortalAssertionVerifier`
 * before anything else happens. There is deliberately NO Nextcloud-session
 * fallback — a logged-in admin without a valid assertion gets the same 401 as
 * anyone else, so there is exactly one auth path (ADR-005).
 *
 * Fail-closed ordering (mirrors the fleet-reference A6 receiver):
 *   verify (401) -> audience check (403) -> delegate to the session service,
 *   which derives ownership from the VERIFIED claims only, resolves the
 *   invoice, mints/reuses a PaymentRequest, drives the provider, and returns
 *   one of four uniform outcomes this controller maps to a response.
 *
 * @category Controller
 * @package  OCA\Shillinq\Controller
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/portal-payment-initiation/spec.md (REQ-SPPI-002)
 */

declare(strict_types=1);

namespace OCA\Shillinq\Controller;

use OCA\Shillinq\Kernel\AppIdentity;
use OCA\Shillinq\Kernel\Contracts\PortalAssertionVerifierInterface;
use OCA\Shillinq\Kernel\Contracts\PortalPaymentSessionServiceInterface;
use OCA\Shillinq\Kernel\Model\PortalPaymentSessionResult;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\AnonRateLimit;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Receives portaliq's forwarded `pay` action and mints an iDEAL checkout
 * session for the asserted subject's own invoice.
 *
 * @spec openspec/specs/portal-payment-initiation/spec.md (REQ-SPPI-002)
 * @spec openspec/specs/platform-properties/spec.md#REQ-PLAT-001
 */
class PortalPaymentInitiationController extends Controller {
	/**
	 * The audiences this receiver serves: customers, and parents paying a
	 * school contribution (REQ-SCON-010), and employers paying an invoice
	 * billed to their organisation (REQ-SPC-023). Any other audience is refused before
	 * any OpenRegister read (REQ-SPPI-002).
	 *
	 * @var array<int, string>
	 */
	private const PAYING_AUDIENCES = ['customer', 'parent', 'employer'];

	/**
	 * Residents and businesses: they pay only a payment request, the leges
	 * their own portal application raised (leges-at-intake 2.2).
	 *
	 * @var array<int, string>
	 */
	private const APPLICANT_AUDIENCES = ['citizen', 'business'];

	/**
	 * Constructor.
	 *
	 * @param IRequest $request The request object.
	 * @param PortalAssertionVerifierInterface $verifier Verifies the X-Portal-Subject assertion.
	 * @param PortalPaymentSessionServiceInterface $sessionService Resolves ownership + mints the payment session.
	 * @param LoggerInterface $logger The logger.
	 */
	public function __construct(
		IRequest $request,
		private readonly PortalAssertionVerifierInterface $verifier,
		private readonly PortalPaymentSessionServiceInterface $sessionService,
		private readonly LoggerInterface $logger,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * Initiate (or reuse) an iDEAL payment session for the subject's own
	 * open AR invoice.
	 *
	 * Declared in `PortalContributionProvider` as endpoint-forward action
	 * `pay`; portaliq forwards `POST /apps/shillinq/api/portal/payments/initiate`
	 * with the portal client's JSON body `{"invoiceId": "<uuid-or-slug>"}` and
	 * the signed assertion header. A `requestPayments` row sends
	 * `{"paymentRequestId": "<uuid>"}` instead (action `pay-request`), for a
	 * payment request that stands without an invoice (REQ-SPPI-008).
	 *
	 * portaliq's guest page sends `{"payToken": "<token>"}` from an invoice's
	 * signed pay link instead, with no assertion header: the token is then the
	 * credential, and a paid invoice answers 200 `{status: "paid"}` with no
	 * checkout (REQ-RPL-006).
	 *
	 * Response contract: 200 `{checkoutUrl}` on success; 401 missing/invalid
	 * assertion; 403 wrong audience OR the target is foreign-owned,
	 * non-payable, non-existent or malformed (identical response — no
	 * existence oracle, REQ-SPPI-003); 503 `{status: "deferred"}` when the
	 * bound provider is dormant; 502 on a downstream/OpenRegister/PSP
	 * failure, never leaking raw exception text.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/portal-payment-initiation/spec.md (REQ-SPPI-002)
	 * @spec openspec/changes/arinvoice-lines-and-portal-amounts/specs/portal-payment-initiation/spec.md (REQ-SPPI-008)
	 * Rate limit: citizen-facing, and it starts a payment. Tighter than the
	 * receivers because a human clicks this, and each call creates a payment
	 * intent at the provider — real work, and real cost, per request.
	 */
	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 20, period: 60)]
	public function initiate(): JSONResponse {
		$assertion = (string)$this->request->getHeader(PortalAssertionVerifierInterface::HEADER);

		$guest = $this->guestAnswer(assertion: $assertion);
		if ($guest !== null) {
			return $guest;
		}

		// 1. Verify — the assertion is the credential of a subject (fail-closed 401).
		$claims = $this->verifier->verify($assertion);
		if ($claims === null) {
			return new JSONResponse(['error' => 'unauthorized'], Http::STATUS_UNAUTHORIZED);
		}

		// 2. Audience gate, before any OpenRegister read (REQ-SPPI-002).
		$audience = (string)($claims['audience'] ?? '');
		$refused  = $this->audienceRefusal(audience: $audience);
		if ($refused !== null) {
			return $refused;
		}

		$target  = $this->target();
		$refused = $this->targetRefusal(audience: $audience, target: $target);
		if ($refused !== null) {
			return $refused;
		}

		return $this->sessionAnswer(claims: $claims, target: $target);
	}//end initiate()

	/**
	 * The answer for a guest who sends no subject assertion but a signed pay link, else null.
	 *
	 * Portaliq's guest page forwards the signed pay link of an invoice; that
	 * token is the credential, verified by the session service before any
	 * read (REQ-RPL-006).
	 *
	 * @param string $assertion The portal assertion header, '' for a guest.
	 *
	 * @return JSONResponse|null
	 */
	private function guestAnswer(string $assertion): ?JSONResponse {
		if ($assertion !== '') {
			return null;
		}

		$payToken = $this->request->getParam('payToken');
		if (is_string($payToken) === true && $payToken !== '') {
			return $this->payTokenAnswer(token: $payToken);
		}

		return null;
	}//end guestAnswer()

	/**
	 * The 403 for an audience that may not pay at all, else null.
	 *
	 * @param string $audience The asserted audience.
	 *
	 * @return JSONResponse|null
	 */
	private function audienceRefusal(string $audience): JSONResponse|null {
		if (in_array($audience, self::APPLICANT_AUDIENCES, true) === false && in_array($audience, self::PAYING_AUDIENCES, true) === false) {
			return new JSONResponse(['error' => 'forbidden'], Http::STATUS_FORBIDDEN);
		}

		return null;
	}//end audienceRefusal()

	/**
	 * The 403 for a resident or business that names anything but a payment request, else null.
	 *
	 * The leges their own application raised are the only thing they pay
	 * (leges-at-intake 2.2).
	 *
	 * @param string                   $audience The asserted audience.
	 * @param array{0:string,1:string} $target   The target the body names.
	 *
	 * @return JSONResponse|null
	 */
	private function targetRefusal(string $audience, array $target): JSONResponse|null {
		if ($target[0] !== 'request' && in_array($audience, self::APPLICANT_AUDIENCES, true) === true) {
			return new JSONResponse(['error' => 'forbidden'], Http::STATUS_FORBIDDEN);
		}

		return null;
	}//end targetRefusal()

	/**
	 * The target the body names, read before the session starts: the invoice
	 * id when one is sent (a non-string counts as absent), else a payment
	 * request that stands without an invoice (REQ-SPPI-008).
	 *
	 * @return array{0:string,1:string} 'invoice' or 'request', and the id ('' when neither is sent).
	 *
	 * @spec openspec/changes/arinvoice-lines-and-portal-amounts/specs/portal-payment-initiation/spec.md (REQ-SPPI-008)
	 */
	private function target(): array {
		$invoiceId = $this->request->getParam('invoiceId');
		if (is_string($invoiceId) === false) {
			$invoiceId = '';
		}

		$paymentRequestId = $this->request->getParam('paymentRequestId');
		if ($invoiceId === '' && is_string($paymentRequestId) === true && $paymentRequestId !== '') {
			return ['request', $paymentRequestId];
		}

		return ['invoice', $invoiceId];
	}//end target()

	/**
	 * Start the session and answer its outcome, or the logged 502.
	 *
	 * Never leaks internals from a #[PublicPage] endpoint (ADR-005).
	 *
	 * @param array<string, mixed>     $claims The verified assertion claims.
	 * @param array{0:string,1:string} $target The target from target().
	 *
	 * @return JSONResponse
	 */
	private function sessionAnswer(array $claims, array $target): JSONResponse {
		try {
			$result = $this->startSession(claims: $claims, target: $target);
		} catch (Throwable $e) {
			$this->logger->error(
				'Shillinq: portal payment initiation controller caught an unexpected failure',
				['exception' => $e->getMessage()]
			);
			return new JSONResponse(['error' => 'downstream_error'], Http::STATUS_BAD_GATEWAY);
		}

		return self::outcomeResponse(result: $result);
	}//end sessionAnswer()

	/**
	 * Open the checkout a signed pay link names, or the logged 502.
	 *
	 * @param string $token The pay token.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/archive/2026-12-26-receivables-payment-links/tasks.md#task-3.1
	 */
	private function payTokenAnswer(string $token): JSONResponse {
		try {
			$result = $this->sessionService->initiateForPayToken(token: $token);
		} catch (Throwable $e) {
			$this->logger->error(
				'Shillinq: portal payment initiation controller caught an unexpected failure',
				['exception' => $e->getMessage()]
			);
			return new JSONResponse(['error' => 'downstream_error'], Http::STATUS_BAD_GATEWAY);
		}

		return self::outcomeResponse(result: $result);
	}//end payTokenAnswer()

	/**
	 * The answer for a session outcome; anything unknown is the uniform 403.
	 *
	 * @param PortalPaymentSessionResult $result The outcome.
	 *
	 * @return JSONResponse
	 */
	private static function outcomeResponse(PortalPaymentSessionResult $result): JSONResponse {
		return match ($result->status) {
			'ok' => new JSONResponse(['checkoutUrl' => $result->checkoutUrl]),
			'paid' => new JSONResponse(['status' => 'paid', 'message' => 'This invoice has been paid.']),
			'deferred' => new JSONResponse(['status' => 'deferred'], Http::STATUS_SERVICE_UNAVAILABLE),
			'downstream_error' => new JSONResponse(['error' => 'downstream_error'], Http::STATUS_BAD_GATEWAY),
			default => new JSONResponse(['error' => 'forbidden'], Http::STATUS_FORBIDDEN),
		};
	}//end outcomeResponse()

	/**
	 * Start the session for the target: an invoice, or a payment request without an invoice.
	 *
	 * @param array<string, mixed>     $claims The verified assertion claims.
	 * @param array{0:string,1:string} $target The target from target().
	 *
	 * @return PortalPaymentSessionResult
	 *
	 * @spec openspec/changes/arinvoice-lines-and-portal-amounts/specs/portal-payment-initiation/spec.md (REQ-SPPI-008)
	 */
	private function startSession(array $claims, array $target): PortalPaymentSessionResult {
		if ($target[0] === 'request') {
			return $this->sessionService->initiateForRequest(claims: $claims, target: $target[1]);
		}

		return $this->sessionService->initiate(claims: $claims, target: $target[1]);
	}//end startSession()
}//end class
