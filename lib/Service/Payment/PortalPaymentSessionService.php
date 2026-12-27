<?php

/**
 * Portal Payment Session Service (portal-payment-initiation).
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The imperative half of the subject-initiated pay-now flow (design.md "The
 * initiation chain"). Given a VERIFIED assertion's claims and a client-chosen
 * opaque target id, this service:
 *
 *   1. resolves the subject's `customerMasterId` scope claim server-side
 *      (PortalSubjectResolver, shared with the decline receiver) by
 *      reading portaliq's OWN `portalAccount` register the same way
 *      portaliq's `PortalObjectReader::resolveClaim()` does (design.md Open
 *      Q1) — the frozen A6 assertion carries only `sub`/`audience`/
 *      `organisation`/`trust`/`jti`, never an app-specific scope claim, so
 *      the receiver must derive it itself, exactly as every scopeClaim
 *      collection read already requires portaliq-side;
 *   2. resolves the target `ARInvoice` — id/slug match AND
 *      `customerId === customerMasterId` AND a payable `state` — via
 *      OpenRegister, REQ-SPPI-003;
 *   3. mints or reuses a pending `PaymentRequest` for that invoice, with the
 *      amount/currency read from the SERVER invoice (REQ-SPPI-004);
 *   4. drives `PaymentProviderInterface::createSession()` with `method:
 *      'ideal'` and persists the returned `paymentIntentId`.
 *
 * FAIL-CLOSED CONVENTION (deliberate, apply-time decision): any OpenRegister
 * or PSP call that THROWS collapses to `downstream_error` (502, REQ-SPPI-002);
 * any call that SUCCEEDS but yields no usable claim/invoice collapses to the
 * SAME uniform `forbidden` (403) result whether the target is foreign-owned,
 * non-payable, non-existent, or malformed — no existence oracle
 * (REQ-SPPI-003). Portal reads/writes bypass NC per-user RBAC/multitenancy
 * (`_rbac: false, _multitenancy: false`) exactly like the fleet-reference A6
 * receiver (petstore's PortalActionController) — portal subjects are not
 * Nextcloud users; the ownership checks in this class ARE the security
 * boundary (ADR-005).
 *
 * @category Service
 * @package  OCA\Shillinq\Service\Payment
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/portal-payment-initiation/spec.md (REQ-SPPI-002, REQ-SPPI-003, REQ-SPPI-004)
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service\Payment;

use OCA\Shillinq\Kernel\AppIdentity;
use OCA\Shillinq\Kernel\Contracts\PortalPaymentSessionServiceInterface;
use OCA\Shillinq\Portal\PortalSubjectResolver;
use OCP\IAppConfig;
use OCP\IURLGenerator;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;
use OCA\Shillinq\Kernel\Model\PortalPaymentSessionResult;

/**
 * Resolves ownership + mints an iDEAL payment session for a verified portal
 * subject.
 *
 * @spec openspec/specs/portal-payment-initiation/spec.md (REQ-SPPI-002, REQ-SPPI-003, REQ-SPPI-004)
 *
 * @SuppressWarnings(PHPMD.CyclomaticComplexity) -- one fail-closed guard per
 * step of the ownership chain (ADR-005); collapsing them would trade
 * auditability for a score.
 */
class PortalPaymentSessionService implements PortalPaymentSessionServiceInterface {
	/**
	 * OpenRegister's object service, resolved lazily by FQCN so shillinq
	 * keeps its existing zero-compile-time-coupling convention.
	 */
	private const OBJECT_SERVICE = 'OCA\\OpenRegister\\Service\\ObjectService';

	/**
	 * The audiences this flow serves: customers, and parents paying a school
	 * contribution (REQ-SCON-010), and employers paying an invoice billed to
	 * their organisation (REQ-SPC-023). Any other assertion is refused upstream by
	 * the controller, and the service re-checks defensively.
	 *
	 * @var array<int, string>
	 */
	private const PAYING_AUDIENCES = ['customer', 'parent', 'employer'];

	/**
	 * The audiences that pay only the leges their own portal application
	 * raised: residents and businesses. They have no customer; a request is
	 * theirs by its `portalSubject` (leges-at-intake 2.2), and they never pay
	 * an invoice through this flow.
	 *
	 * @var array<int, string>
	 */
	private const APPLICANT_AUDIENCES = ['citizen', 'business'];

	/**
	 * The webhook route name (shillinq.paymentRequestWebhook.handle) — an
	 * absolute URL is built from it for the PSP's async callback.
	 */
	private const WEBHOOK_ROUTE = 'shillinq.paymentRequestWebhook.handle';

	/**
	 * The gateway slug this flow always mints for (Mollie iDEAL, REQ-SPPI-001).
	 */
	private const GATEWAY = 'mollie';

	/**
	 * App-config key for the portaliq-owned return URL (design.md Open Q3).
	 * Never sourced from the client body.
	 */
	private const CONFIG_REDIRECT_URL = 'portal_payment_redirect_url';

	/**
	 * ARInvoice states that mean the invoice needs no more payment: the pay
	 * link answers paid and opens no checkout (REQ-RPL-004).
	 *
	 * @var array<int, string>
	 */
	private const SETTLED_STATES = ['paid', 'written-off', 'credited', 'cancelled'];

	/**
	 * Construct the service.
	 *
	 * @param ContainerInterface $container DI container — OpenRegister's ObjectService is
	 *                                      fetched lazily.
	 * @param PaymentProviderInterface $provider The bound payment-provider port.
	 * @param IURLGenerator $urlGenerator Builds the webhook + default redirect URL.
	 * @param IAppConfig $appConfig App config for the redirect-URL override.
	 * @param LoggerInterface $logger Logger (never receives PSP/PII detail).
	 * @param PortalSubjectResolver $subjects The ownership chain shared with the decline receiver.
	 * @param PayLinkService|null $payLinks Verifies the signed pay link of an invoice; without it no pay token is accepted.
	 * @param PaymentRecords $records The record rules and the payment request and invoice reads and writes.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly PaymentProviderInterface $provider,
		private readonly IURLGenerator $urlGenerator,
		private readonly IAppConfig $appConfig,
		private readonly LoggerInterface $logger,
		private readonly PortalSubjectResolver $subjects = new PortalSubjectResolver(),
		private readonly ?PayLinkService $payLinks = null,
		private readonly PaymentRecords $records = new PaymentRecords(),
	) {
	}//end __construct()

	/**
	 * Initiate (or reuse) a payment session for the subject's own invoice.
	 *
	 * @param array<string, mixed> $claims The VERIFIED assertion claims (never trust unverified input).
	 * @param string $target The client-supplied opaque invoice id/slug.
	 *
	 * @return PortalPaymentSessionResult
	 *
	 * @spec openspec/specs/portal-payment-initiation/spec.md (REQ-SPPI-002, REQ-SPPI-003, REQ-SPPI-004)
	 * @spec openspec/changes/extracurricular-fee-to-shillinq/specs/school-contributions/spec.md (REQ-SCON-010)
	 */
	public function initiate(array $claims, string $target): PortalPaymentSessionResult {
		return $this->openSession(claims: $claims, target: new PortalPaymentTarget(id: $target, kind: PortalPaymentTarget::INVOICE));
	}//end initiate()

	/**
	 * Initiate a payment session for the subject's own payment request that
	 * stands without an invoice, such as leges on a case (REQ-SOPR-005). The
	 * request's own amount is charged; nothing is minted.
	 *
	 * @param array<string, mixed> $claims The VERIFIED assertion claims.
	 * @param string $target The client-supplied opaque payment request id.
	 *
	 * @return PortalPaymentSessionResult
	 *
	 * @spec openspec/changes/arinvoice-lines-and-portal-amounts/specs/portal-payment-initiation/spec.md (REQ-SPPI-008)
	 */
	public function initiateForRequest(array $claims, string $target): PortalPaymentSessionResult {
		return $this->openSession(claims: $claims, target: new PortalPaymentTarget(id: $target, kind: PortalPaymentTarget::REQUEST));
	}//end initiateForRequest()

	/**
	 * Open the checkout for the invoice a signed pay link names, forwarded by
	 * portaliq's guest page (REQ-RPL-006). The token is the credential: a
	 * token that does not verify, a rotated one, an invoice that is missing
	 * or of another administration, and an invoice that cannot be paid all
	 * get the same forbidden. A paid invoice answers paid and opens nothing;
	 * an unexpired checkout of the pending request is reused, else a new one
	 * is created for the invoice (REQ-RPL-004).
	 *
	 * @param string $token The pay token from the invoice's pay link.
	 *
	 * @return PortalPaymentSessionResult
	 *
	 * @spec openspec/changes/archive/2026-12-26-receivables-payment-links/tasks.md#task-3.1
	 * @spec openspec/changes/archive/2026-12-26-receivables-payment-links/specs/portal-payment-initiation/spec.md#requirement-a-signed-pay-link-is-accepted-from-the-portals-guest-page-req-rpl-006
	 */
	public function initiateForPayToken(string $token): PortalPaymentSessionResult {
		$signed = null;
		if ($this->payLinks !== null) {
			$signed = $this->payLinks->verify(token: $token);
		}

		if ($signed === null) {
			return PortalPaymentSessionResult::forbidden();
		}

		$objectService = $this->objectServiceOrNull();
		if ($objectService === null) {
			return PortalPaymentSessionResult::downstreamError();
		}

		try {
			return $this->payTokenChain(objectService: $objectService, signed: $signed);
		} catch (Throwable $e) {
			$this->logDownstreamFailure(step: 'pay-link-chain-failed', exception: $e);
			return PortalPaymentSessionResult::downstreamError();
		}
	}//end initiateForPayToken()

	/**
	 * The signed invoice's answer: paid, forbidden, a reused checkout or a new one.
	 *
	 * @param object $objectService OpenRegister's ObjectService.
	 * @param array{administrationId: string, invoiceId: string} $signed What the token was signed for.
	 *
	 * @return PortalPaymentSessionResult
	 *
	 * @spec openspec/changes/archive/2026-12-26-receivables-payment-links/tasks.md#task-3.1
	 */
	private function payTokenChain(object $objectService, array $signed): PortalPaymentSessionResult {
		$lookup  = new PaymentTargetLookup(objectService: $objectService, targetId: $signed['invoiceId'], kind: PortalPaymentTarget::INVOICE);
		$invoice = $this->records->invoiceById(lookup: $lookup);
		if ($invoice === null || (string)($invoice['administrationId'] ?? '') !== $signed['administrationId']) {
			return PortalPaymentSessionResult::forbidden();
		}

		$invoice = $this->records->withTargetId(record: $invoice, targetId: $signed['invoiceId']);
		$state   = (string)($invoice['lifecycleState'] ?? ($invoice['state'] ?? ''));
		if (in_array($state, self::SETTLED_STATES, true) === true) {
			return PortalPaymentSessionResult::paid();
		}

		if (in_array($state, PaymentRecords::PAYABLE_STATES, true) === false) {
			return PortalPaymentSessionResult::forbidden();
		}

		$paymentRequest = $this->records->mintOrReusePaymentRequest(objectService: $objectService, invoice: $invoice, gateway: self::GATEWAY);
		$liveCheckout   = self::unexpiredCheckout(paymentRequest: $paymentRequest);
		if ($liveCheckout !== null) {
			return PortalPaymentSessionResult::success(checkoutUrl: $liveCheckout);
		}

		$session = $this->provider->createSession($this->buildSessionRequest(invoice: $invoice, paymentRequest: $paymentRequest));
		$this->records->persistPaymentIntentId(
			objectService: $objectService,
			paymentRequest: $paymentRequest,
			paymentIntentId: $session->paymentIntentId,
			session: $session,
		);
		if ($session->dormant === true) {
			return PortalPaymentSessionResult::deferred();
		}

		return PortalPaymentSessionResult::success(checkoutUrl: $session->checkoutUrl);
	}//end payTokenChain()

	/**
	 * The request's stored checkout link while it can still be used, else null.
	 *
	 * @param array<string, mixed> $paymentRequest The pending PaymentRequest.
	 *
	 * @return string|null
	 *
	 * @spec openspec/changes/archive/2026-12-26-receivables-payment-links/tasks.md#task-3.1
	 */
	private static function unexpiredCheckout(array $paymentRequest): ?string {
		$link      = (string)($paymentRequest['paymentLink'] ?? '');
		$expiresAt = strtotime((string)($paymentRequest['checkoutExpiresAt'] ?? ''));
		if ($link === '' || preg_match('#^https://#i', $link) !== 1 || $expiresAt === false || $expiresAt <= time()) {
			return null;
		}

		return $link;
	}//end unexpiredCheckout()

	/**
	 * The chain both targets share: the target shape, the audience, the
	 * subject's customer, the target-specific preparation, the provider call
	 * and the saved intent id.
	 *
	 * @param array<string, mixed> $claims The VERIFIED assertion claims.
	 * @param PortalPaymentTarget $target The client-supplied target and its kind.
	 *
	 * @return PortalPaymentSessionResult
	 *
	 * @spec openspec/specs/portal-payment-initiation/spec.md (REQ-SPPI-002, REQ-SPPI-003)
	 */
	private function openSession(array $claims, PortalPaymentTarget $target): PortalPaymentSessionResult {
		$targetId = trim($target->id);
		if ($this->subjects->isOpaqueId(target: $targetId) === false) {
			return PortalPaymentSessionResult::forbidden();
		}

		if (self::mayPay(audience: (string)($claims['audience'] ?? ''), kind: $target->kind) === false) {
			return PortalPaymentSessionResult::forbidden();
		}

		$objectService = $this->objectServiceOrNull();
		if ($objectService === null) {
			return PortalPaymentSessionResult::downstreamError();
		}

		$lookup = new PaymentTargetLookup(objectService: $objectService, targetId: $targetId, kind: $target->kind);
		return $this->initiationChain(claims: $claims, lookup: $lookup);
	}//end openSession()

	/**
	 * Whether the audience may pay this kind of target: a paying audience any
	 * target, a resident or business only a payment request.
	 *
	 * @param string $audience The verified audience.
	 * @param string $kind The target kind.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/archive/2026-12-07-leges-at-intake/tasks.md#task-2.2
	 */
	private static function mayPay(string $audience, string $kind): bool {
		if (in_array($audience, self::PAYING_AUDIENCES, true) === true) {
			return true;
		}

		return $kind === PortalPaymentTarget::REQUEST && in_array($audience, self::APPLICANT_AUDIENCES, true) === true;
	}//end mayPay()

	/**
	 * OpenRegister's object service; null (logged) when it cannot be resolved.
	 *
	 * @return object|null
	 */
	private function objectServiceOrNull(): ?object {
		try {
			return $this->container->get(self::OBJECT_SERVICE);
		} catch (Throwable $e) {
			$this->logDownstreamFailure(step: 'object-service-unavailable', exception: $e);
			return null;
		}
	}//end objectServiceOrNull()

	/**
	 * Run the ownership chain and the provider call, and map the outcome to a result.
	 *
	 * @param array<string, mixed> $claims The VERIFIED assertion claims.
	 * @param PaymentTargetLookup $lookup The target lookup.
	 *
	 * @return PortalPaymentSessionResult
	 */
	private function initiationChain(array $claims, PaymentTargetLookup $lookup): PortalPaymentSessionResult {
		try {
			$session = $this->openProviderSession(claims: $claims, lookup: $lookup);
		} catch (Throwable $e) {
			$this->logDownstreamFailure(step: 'initiation-chain-failed', exception: $e);
			return PortalPaymentSessionResult::downstreamError();
		}

		if ($session === null) {
			return PortalPaymentSessionResult::forbidden();
		}

		if ($session->dormant === true) {
			return PortalPaymentSessionResult::deferred();
		}

		return PortalPaymentSessionResult::success(checkoutUrl: $session->checkoutUrl);
	}//end initiationChain()

	/**
	 * Prepare the subject's owned, payable target, open the provider session and save its intent id.
	 *
	 * @param array<string, mixed> $claims The VERIFIED assertion claims.
	 * @param PaymentTargetLookup $lookup The target lookup.
	 *
	 * @return PaymentSessionResult|null Null when the subject may not pay this target.
	 */
	private function openProviderSession(array $claims, PaymentTargetLookup $lookup): ?PaymentSessionResult {
		$prepared = $this->preparedFor(claims: $claims, lookup: $lookup);
		if ($prepared === null) {
			return null;
		}

		$session = $this->provider->createSession($prepared['session']);
		$this->records->persistPaymentIntentId(
			objectService: $lookup->objectService,
			paymentRequest: $prepared['request'],
			paymentIntentId: $session->paymentIntentId,
			session: $session,
		);
		return $session;
	}//end openProviderSession()

	/**
	 * The subject's customer and, for it, the owned payable target.
	 *
	 * @param array<string, mixed> $claims The VERIFIED assertion claims.
	 * @param PaymentTargetLookup $lookup The target lookup.
	 *
	 * @return array{request: array<string, mixed>, session: PaymentSessionRequest}|null Null when not payable by this subject.
	 */
	private function preparedFor(array $claims, PaymentTargetLookup $lookup): ?array {
		if ((string)($claims['audience'] ?? '') === 'employer') {
			return $this->preparedForCompany(claims: $claims, lookup: $lookup);
		}

		if (in_array((string)($claims['audience'] ?? ''), self::APPLICANT_AUDIENCES, true) === true) {
			return $this->prepareApplicantRequest(lookup: $lookup, subjectRef: (string)($claims['sub'] ?? ''));
		}

		$customerMasterId = $this->subjects->customerMasterId(
			objectService: $lookup->objectService,
			subjectRef: (string)($claims['sub'] ?? ''),
			audience: (string)($claims['audience'] ?? ''),
		);
		if ($customerMasterId === null) {
			return null;
		}

		return $this->prepareTarget(lookup: $lookup, customerMasterId: $customerMasterId);
	}//end preparedFor()

	/**
	 * An employer pays for the company its session signs in for: the target
	 * must belong to one of the customers registered under the assertion's
	 * `kvk` claim. Without that claim nothing is payable (REQ-SPC-023).
	 *
	 * @param array<string, mixed> $claims The VERIFIED assertion claims.
	 * @param PaymentTargetLookup $lookup The target lookup.
	 *
	 * @return array{request: array<string, mixed>, session: PaymentSessionRequest}|null Null when not payable by this company.
	 *
	 * @spec openspec/changes/archive/2026-11-29-portal-employer-invoices/tasks.md#task-3-the-employers-invoices-follow-the-session-company
	 */
	private function preparedForCompany(array $claims, PaymentTargetLookup $lookup): ?array {
		$customers = $this->subjects->customerMasterIdsForCompany(objectService: $lookup->objectService, kvk: ($claims['kvk'] ?? null));
		foreach ($customers as $customerMasterId) {
			$prepared = $this->prepareTarget(lookup: $lookup, customerMasterId: $customerMasterId);
			if ($prepared !== null) {
				return $prepared;
			}
		}

		return null;
	}//end preparedForCompany()

	/**
	 * The target-specific preparation: a payment request without an invoice, or an invoice.
	 *
	 * @param PaymentTargetLookup $lookup The target lookup.
	 * @param string $customerMasterId The verified owner.
	 *
	 * @return array{request: array<string, mixed>, session: PaymentSessionRequest}|null Null when not payable by this subject.
	 */
	private function prepareTarget(PaymentTargetLookup $lookup, string $customerMasterId): ?array {
		if ($lookup->kind === PortalPaymentTarget::REQUEST) {
			return $this->prepareRequest(lookup: $lookup, customerMasterId: $customerMasterId);
		}

		return $this->prepareInvoice(lookup: $lookup, customerMasterId: $customerMasterId);
	}//end prepareTarget()

	/**
	 * The invoice target: the owned payable invoice, its minted or reused
	 * request, and the session for the invoice amount.
	 *
	 * @param PaymentTargetLookup $lookup The target lookup (the opaque invoice id or slug).
	 * @param string $customerMasterId The verified owner.
	 *
	 * @return array{request: array<string, mixed>, session: PaymentSessionRequest}|null Null when not payable by this subject.
	 *
	 * @spec openspec/specs/portal-payment-initiation/spec.md (REQ-SPPI-003, REQ-SPPI-004)
	 */
	private function prepareInvoice(PaymentTargetLookup $lookup, string $customerMasterId): ?array {
		$invoice = $this->records->findOwnedPayableInvoice(lookup: $lookup, customerMasterId: $customerMasterId);
		if ($invoice === null) {
			return null;
		}

		$paymentRequest = $this->records->mintOrReusePaymentRequest(objectService: $lookup->objectService, invoice: $invoice, gateway: self::GATEWAY);

		return [
			'request' => $paymentRequest,
			'session' => $this->buildSessionRequest(invoice: $invoice, paymentRequest: $paymentRequest),
		];
	}//end prepareInvoice()

	/**
	 * The request target: the subject's own pending request without an
	 * invoice, and the session for its own amount (REQ-SOPR-005).
	 *
	 * A foreign, invoice-backed, settled or missing request collapses to the
	 * same null (no existence oracle).
	 *
	 * @param PaymentTargetLookup $lookup The target lookup (the opaque payment request id).
	 * @param string $customerMasterId The verified owner.
	 *
	 * @return array{request: array<string, mixed>, session: PaymentSessionRequest}|null Null when not payable by this subject.
	 *
	 * @throws RuntimeException When the request carries no chargeable amount.
	 *
	 * @spec openspec/changes/arinvoice-lines-and-portal-amounts/specs/portal-payment-initiation/spec.md (REQ-SPPI-008)
	 */
	private function prepareRequest(PaymentTargetLookup $lookup, string $customerMasterId): ?array {
		$request = $this->records->loadPaymentRequest(lookup: $lookup);
		if ($request === null || $this->records->isPayableRequestOf(request: $request, customerMasterId: $customerMasterId) === false) {
			return null;
		}

		return [
			'request' => $request,
			'session' => $this->requestSession(request: $request),
		];
	}//end prepareRequest()

	/**
	 * A resident's or business's own pending leges request without an
	 * invoice: its `portalSubject` is the verified subject. Anything else is
	 * the same null, so a forward never pays another applicant's request.
	 *
	 * @param PaymentTargetLookup $lookup The target lookup (the opaque payment request id).
	 * @param string $subjectRef The verified assertion's `sub`.
	 *
	 * @return array{request: array<string, mixed>, session: PaymentSessionRequest}|null Null when not payable by this subject.
	 *
	 * @throws RuntimeException When the request carries no chargeable amount.
	 *
	 * @spec openspec/changes/archive/2026-12-07-leges-at-intake/tasks.md#task-2.2
	 */
	private function prepareApplicantRequest(PaymentTargetLookup $lookup, string $subjectRef): ?array {
		$request = $this->records->loadPaymentRequest(lookup: $lookup);
		if ($request === null
			|| $subjectRef === ''
			|| (string)($request['portalSubject'] ?? '') !== $subjectRef
			|| (string)($request['invoiceReference'] ?? '') !== ''
			|| (string)($request['state'] ?? '') !== 'pending'
		) {
			return null;
		}

		return [
			'request' => $request,
			'session' => $this->requestSession(request: $request),
		];
	}//end prepareApplicantRequest()

	/**
	 * The provider session for a request without an invoice: its own amount.
	 *
	 * @param array<string, mixed> $request The payable PaymentRequest.
	 *
	 * @return PaymentSessionRequest
	 *
	 * @throws RuntimeException When the request carries no chargeable amount.
	 */
	private function requestSession(array $request): PaymentSessionRequest {
		return new PaymentSessionRequest(
			amount: $this->records->chargeableAmount(request: $request),
			currency: (string)($request['currency'] ?? 'EUR'),
			description: $this->records->requestDescription(request: $request),
			redirectUrl: $this->resolveRedirectUrl(),
			webhookUrl: $this->urlGenerator->linkToRouteAbsolute(self::WEBHOOK_ROUTE, ['gateway' => self::GATEWAY]),
			method: 'ideal',
			metadata: $this->records->requestMetadata(request: $request),
		);
	}//end requestSession()

	/**
	 * Build the provider-facing session request — amount/currency/description
	 * come from the SERVER invoice + PaymentRequest, never the client body
	 * (REQ-SPPI-004); the webhook URL is the existing shared, signature-gated
	 * endpoint (REQ-APL-004); the redirect URL is config-sourced (design.md
	 * Open Q3 — portaliq's return-URL contract is not part of the frozen
	 * assertion, so it is never accepted from the client).
	 *
	 * @param array<string, mixed> $invoice The owned, payable ARInvoice row.
	 * @param array<string, mixed> $paymentRequest The minted/reused PaymentRequest row.
	 *
	 * @return PaymentSessionRequest
	 *
	 * @spec openspec/specs/portal-payment-initiation/spec.md (REQ-SPPI-001, REQ-SPPI-004)
	 */
	private function buildSessionRequest(array $invoice, array $paymentRequest): PaymentSessionRequest {
		$invoiceKey = (string)($paymentRequest['invoiceReference'] ?? ($invoice['id'] ?? ''));
		$reference = (string)($invoice['invoiceNumber'] ?? $invoiceKey);

		return new PaymentSessionRequest(
			amount: (float)($paymentRequest['amount'] ?? ($invoice['totalAmount'] ?? 0.0)),
			currency: (string)($paymentRequest['currency'] ?? ($invoice['currency'] ?? 'EUR')),
			description: 'Invoice ' . $reference,
			redirectUrl: $this->resolveRedirectUrl(),
			webhookUrl: $this->urlGenerator->linkToRouteAbsolute(self::WEBHOOK_ROUTE, ['gateway' => self::GATEWAY]),
			method: 'ideal',
			metadata: [
				'invoiceId' => $invoiceKey,
				'administrationId' => (string)($invoice['administrationId'] ?? ''),
				'correlationId' => (string)($paymentRequest['id'] ?? ''),
			],
		);
	}//end buildSessionRequest()

	/**
	 * Resolve the payer return URL — a portaliq-owned config value if set,
	 * otherwise the instance root. NEVER sourced from the client body
	 * (design.md Open Q3).
	 *
	 * @return string
	 */
	private function resolveRedirectUrl(): string {
		$configured = $this->appConfig->getValueString(AppIdentity::APP_ID, self::CONFIG_REDIRECT_URL, '');
		if ($configured !== '') {
			return $configured;
		}

		return $this->urlGenerator->getAbsoluteURL('/');
	}//end resolveRedirectUrl()

	/**
	 * Log a downstream failure without leaking exception internals to the
	 * caller (ADR-005) — debug detail stays in the log only.
	 *
	 * @param string $step Which step of the chain failed.
	 * @param Throwable $exception The caught exception.
	 *
	 * @return void
	 */
	private function logDownstreamFailure(string $step, Throwable $exception): void {
		$this->logger->error(
			'Shillinq: portal payment initiation failed',
			['step' => $step, 'exception' => $exception->getMessage()]
		);
	}//end logDownstreamFailure()
}//end class
