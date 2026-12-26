<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

/**
 * Shillinq Payment Reconciliation Service (shared deposits + invoice payment links)
 *
 * Idempotently reconciles a payment record against an outcome reported by the
 * gateway — via the shared webhook controller (REQ-APL-004) or the polling
 * fallback for missed webhooks. This is the GENERALIZED superset of
 * DepositReconciliationService: it resolves the record by paymentIntentId across
 * BOTH the PaymentRequest schema (AR invoice payment links) AND the
 * DepositPayment schema (booking deposits), applying the idempotent state flip
 * through one code path (REQ-APL-004 "ONE shared surface — never a fork").
 *
 * On capture of a PaymentRequest the linked ARInvoice is settled through its
 * existing matchPaid lifecycle transition (AR core REQ-AR-004 owns GL settlement
 * posting — this service posts nothing). If that settlement is impossible the
 * request enters captured_unapplied — surfaced, never silently dropped
 * (REQ-APL-005).
 *
 * Per ADR-031 this is the single-method orchestration exception: the declarative
 * x-openregister-lifecycle / -notifications on the schemas own the business
 * outcomes; this service only performs the idempotent, signature-gated
 * lookup-and-state-flip that an async caller requires. It mirrors
 * DepositReconciliationService's idempotency + fail-closed structure exactly.
 *
 * NOTE (consolidation): DepositReconciliationService is intentionally left
 * untouched so the proven deposits path does not regress. This service is the
 * invoice-capable shared superset that coexists with it; a future change merges
 * the two onto this single path once both have soaked. Neither stores any PCI
 * data — only opaque references (REQ-APL-001 / REQ-DP-001).
 *
 * portal-payment-initiation (REQ-SPPI-005) adds one scalar write on the same
 * capture path: a subject-safe `confirmationSummary` on the PaymentRequest, so
 * a debtor who paid through the portal's subject-initiated `pay` action sees a
 * plain-language receipt through the existing read-only `paymentRequests`
 * portal collection — no dedicated inbox schema, no new orchestration path.
 *
 * @category Service
 * @package  OCA\Shillinq\Service
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/ar-invoice-payment-links/specs/ar-invoice-payment-links/spec.md (REQ-APL-004, REQ-APL-005, REQ-APL-006)
 * @spec openspec/specs/portal-payment-initiation/spec.md (REQ-SPPI-005)
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service;

use InvalidArgumentException;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Shillinq\Kernel\Contracts\PaymentReconciliationServiceInterface;
use OCA\Shillinq\Service\Lifecycle\ObjectTransitionRunner;
use OCA\Shillinq\Service\Payout\CaptureBookingService;
use OCA\Shillinq\Service\Payout\CounterSaleSettlement;
use OCA\Shillinq\Support\ReadsRegisterSlug;
use OCA\Shillinq\Util\ObjectIdentifier;
use OCP\IAppConfig;
use Psr\Container\ContainerInterface;
use JsonSerializable;
use Psr\Log\LoggerInterface;

/**
 * Idempotent reconciliation of PaymentRequest AND DepositPayment records against
 * gateway outcomes through one shared code path.
 *
 * @spec openspec/changes/ar-invoice-payment-links/specs/ar-invoice-payment-links/spec.md (REQ-APL-004, REQ-APL-005)
 *
 * @SuppressWarnings(PHPMD.CyclomaticComplexity) Pre-existing debt (issue
 *     #506): inherent branch complexity in this domain logic; deferred
 *     pending a dedicated refactor.
 *
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) Matching, settling and reversing a payment share one reconciliation state.
 */
class PaymentReconciliationService implements PaymentReconciliationServiceInterface {

	use ReadsRegisterSlug;

	/**
	 * Result: the outcome was applied (state changed).
	 *
	 * @var string
	 */
	public const RESULT_APPLIED = 'applied';

	/**
	 * Result: the capture applied but the invoice could not be settled — the
	 * request entered captured_unapplied (REQ-APL-005 exception path).
	 *
	 * @var string
	 */
	public const RESULT_UNAPPLIED = 'captured-unapplied';

	/**
	 * Result: idempotent no-op — the record was already in (or beyond) the
	 * target state.
	 *
	 * @var string
	 */
	public const RESULT_NOOP = 'noop';

	/**
	 * Result: no record matched the payment intent in either schema.
	 *
	 * @var string
	 */
	public const RESULT_NOT_FOUND = 'not-found';

	/**
	 * The PaymentRequest schema slug (AR invoice payment links).
	 *
	 * @var string
	 */
	private const SCHEMA_PAYMENT_REQUEST = 'PaymentRequest';

	/**
	 * The DepositPayment schema slug (booking deposits) — resolved through the
	 * SAME path so deposits and invoice links share one reconciliation surface.
	 *
	 * @var string
	 */
	private const SCHEMA_DEPOSIT_PAYMENT = 'DepositPayment';

	/**
	 * Schemas this shared service resolves a payment intent against, in order.
	 * PaymentRequest first (this change's record type), then DepositPayment.
	 *
	 * @var array<int, string>
	 */
	private const SCHEMAS = [
		self::SCHEMA_PAYMENT_REQUEST,
		self::SCHEMA_DEPOSIT_PAYMENT,
	];

	/**
	 * Target lifecycle state per outcome.
	 *
	 * @var array<string, string>
	 */
	private const TARGET_STATE = [
		self::OUTCOME_AUTHORIZED => 'authorized',
		self::OUTCOME_CAPTURED => 'captured',
		self::OUTCOME_FAILED => 'failed',
		self::OUTCOME_VOIDED => 'voided',
	];

	/**
	 * States that are terminal/already-settled and must not be downgraded by a
	 * late or replayed webhook. captured / captured_unapplied / voided are
	 * sticky; a replayed capture on an already-captured record is a no-op
	 * (REQ-APL-004 idempotency).
	 *
	 * @var array<string, array<int, string>>
	 */
	private const ALREADY_SETTLED = [
		self::OUTCOME_AUTHORIZED => ['authorized', 'captured', 'captured_unapplied', 'voided'],
		self::OUTCOME_CAPTURED => ['captured', 'captured_unapplied', 'voided'],
		self::OUTCOME_FAILED => ['failed', 'authorized', 'captured', 'captured_unapplied', 'voided'],
		self::OUTCOME_VOIDED => ['captured', 'captured_unapplied', 'voided'],
	];

	/**
	 * Constructor for PaymentReconciliationService.
	 *
	 * @param ContainerInterface $container DI container — OR's ObjectService is fetched lazily.
	 * @param IAppConfig $appConfig App config for the register slug.
	 * @param LoggerInterface $logger Logger (never receives raw payment data).
	 * @param ObjectServiceInterface $objectService OpenRegister's object service, injected per ADR-083.
	 * @param ?PaymentRevenueAccountResolver $revenueAccounts Resolves the revenue account for a settlement, absent when nothing maps one.
	 * @param ?PaymentSettlementService $settlements Stamps the settled edge; built on demand when absent.
	 * @param ?ObjectTransitionRunner $transitions Posts the receipt's journal entry; built on demand when absent.
	 * @param ?CaptureBookingService $captureBooking Books the capture of a paid invoice; built on demand when absent.
	 * @param ?CounterSaleSettlement $counterSales Issues a captured counter sale and cancels a failed one; built on demand when absent.
	 *
	 * @return void
	 */
	public function __construct(
		private ContainerInterface $container,
		private IAppConfig $appConfig,
		private LoggerInterface $logger,
		private readonly ObjectServiceInterface $objectService,
		private readonly ?PaymentRevenueAccountResolver $revenueAccounts = null,
		private readonly ?PaymentSettlementService $settlements = null,
		private readonly ?ObjectTransitionRunner $transitions = null,
		private readonly ?CaptureBookingService $captureBooking = null,
		private readonly ?CounterSaleSettlement $counterSales = null,
	) {
	}//end __construct()

	/**
	 * The transition runner, built on demand so the callers that constructed
	 * this service before the receipt moved to a journal entry keep working.
	 *
	 * @return ObjectTransitionRunner The runner.
	 */
	private function transitions(): ObjectTransitionRunner {
		return ($this->transitions ?? new ObjectTransitionRunner(container: $this->container));
	}//end transitions()

	/**
	 * The settlement service, built on demand so the callers that constructed
	 * this service before `extracurricular-fee-to-shillinq` keep working.
	 *
	 * @return PaymentSettlementService The service.
	 */
	private function settlements(): PaymentSettlementService {
		return ($this->settlements ?? new PaymentSettlementService());
	}//end settlements()

	/**
	 * The capture booking, built on demand so the callers that constructed
	 * this service before `receivables-provider-payouts` keep working.
	 *
	 * @return CaptureBookingService The service.
	 *
	 * @spec openspec/changes/archive/2026-11-24-receivables-provider-payouts/tasks.md#task-2.3
	 */
	private function captureBooking(): CaptureBookingService {
		return ($this->captureBooking ?? new CaptureBookingService(
			objectService: $this->objectService,
			appConfig: $this->appConfig,
			transitions: $this->transitions(),
			logger: $this->logger,
			revenueAccounts: $this->revenueAccounts(),
		));
	}//end captureBooking()

	/**
	 * The counter-sale step of a payment outcome, built on demand when absent.
	 *
	 * @return CounterSaleSettlement
	 *
	 * @spec openspec/changes/archive/2026-11-24-receivables-provider-payouts/tasks.md#task-3.2
	 */
	private function counterSales(): CounterSaleSettlement {
		return ($this->counterSales ?? new CounterSaleSettlement(
			objectService: $this->objectService,
			transitions: $this->transitions(),
			logger: $this->logger,
		));
	}//end counterSales()

	/**
	 * The revenue-account mapping, resolved lazily so the existing callers that
	 * built this service before `case-payment-requests` keep working.
	 *
	 * @return PaymentRevenueAccountResolver The resolver.
	 */
	private function revenueAccounts(): PaymentRevenueAccountResolver {
		return ($this->revenueAccounts ?? new PaymentRevenueAccountResolver(appConfig: $this->appConfig));
	}//end revenueAccounts()

	/**
	 * Reconcile a single payment record against a reported outcome.
	 *
	 * Resolves the record by paymentIntentId across BOTH the PaymentRequest and
	 * DepositPayment schemas (REQ-APL-004). Idempotent: if the record is already
	 * in (or beyond) the target state, the call is a no-op and no invoice is
	 * settled twice (REQ-APL-004 replay safety). The lookup is by
	 * paymentIntentId, scoping the write to exactly the matched record (no IDOR —
	 * the gateway never supplies a record id). On capture of a PaymentRequest
	 * the linked ARInvoice is settled through its existing lifecycle; if that is
	 * impossible the request lands in captured_unapplied (REQ-APL-005).
	 *
	 * @param string $gateway The gateway slug ('mollie'|'stripe').
	 * @param array<string, mixed> $event Normalised event with at least
	 *                                    'paymentIntentId' and 'outcome'; optional
	 *                                    'errorCode', 'errorMessage',
	 *                                    'settlementReference', 'gatewayFeeAmount'.
	 *
	 * @return array{result: string, schema: ?string} Result constant + which schema matched (or null).
	 *
	 * @spec openspec/changes/ar-invoice-payment-links/specs/ar-invoice-payment-links/spec.md (REQ-APL-004, REQ-APL-005, REQ-APL-006)
	 * @spec openspec/specs/portal-payment-initiation/spec.md (REQ-SPPI-005)
	 */
	public function reconcile(string $gateway, array $event): array {
		$paymentIntentId = (string)($event['paymentIntentId'] ?? '');
		$outcome = (string)($event['outcome'] ?? '');

		$earlyResult = $this->eventEarlyResult(outcome: $outcome, paymentIntentId: $paymentIntentId);
		if ($earlyResult !== null) {
			return ['result' => $earlyResult, 'schema' => null];
		}

		$registerSlug = $this->getRegisterSlug();

		[$record, $schema] = $this->findRecordByIntent(registerSlug: $registerSlug, paymentIntentId: $paymentIntentId);
		if ($record === null || $schema === null) {
			return ['result' => self::RESULT_NOT_FOUND, 'schema' => null];
		}

		$currentState = (string)($record['state'] ?? 'pending');

		// Idempotency / no-downgrade guard: a replayed or late webhook on an
		// already-settled record does nothing (REQ-APL-004 replay safety).
		if (in_array($currentState, self::ALREADY_SETTLED[$outcome], true) === true) {
			$this->logger->debug(
				'Shillinq: payment webhook is an idempotent no-op',
				['gateway' => $gateway, 'schema' => $schema, 'currentState' => $currentState, 'outcome' => $outcome]
			);
			return ['result' => self::RESULT_NOOP, 'schema' => $schema];
		}

		$record['paymentGateway'] = $gateway;
		$record = $this->applyOutcome(record: $record, event: $event);

		// A counter sale whose payment failed or was voided booked nothing: cancel its draft (REQ-RPPO-006).
		if (($outcome === self::OUTCOME_FAILED || $outcome === self::OUTCOME_VOIDED) && $schema === self::SCHEMA_PAYMENT_REQUEST) {
			$this->counterSales()->cancelOnFailure(registerSlug: $registerSlug, request: $record);
		}

		[$record, $result] = $this->settleWhenCapturedRequest(
			record: $record,
			matched: ['registerSlug' => $registerSlug, 'outcome' => $outcome, 'schema' => $schema]
		);

		$this->objectService->saveObject(
			object: $record,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $registerSlug, schema: $schema)),
			_rbac: false
		);

		return ['result' => $result, 'schema' => $schema];
	}//end reconcile()

	/**
	 * The result for an event that needs no record lookup, or null when it does.
	 *
	 * @param string $outcome The event outcome.
	 * @param string $paymentIntentId The event paymentIntentId.
	 *
	 * @return string|null RESULT_NOOP for an unknown outcome, RESULT_NOT_FOUND without an intent id, else null.
	 *
	 * @spec openspec/changes/ar-invoice-payment-links/specs/ar-invoice-payment-links/spec.md (REQ-APL-005)
	 */
	private function eventEarlyResult(string $outcome, string $paymentIntentId): string|null {
		if (isset(self::TARGET_STATE[$outcome]) === false) {
			return self::RESULT_NOOP;
		}

		if ($paymentIntentId === '') {
			return self::RESULT_NOT_FOUND;
		}

		return null;
	}//end eventEarlyResult()

	/**
	 * Settle the linked invoice when a PaymentRequest is captured; any other
	 * record is simply applied.
	 *
	 * @param array<string, mixed>                                      $record The record with the outcome applied.
	 * @param array{registerSlug: string, outcome: string, schema: string} $matched The register slug, the event outcome and the matched schema.
	 *
	 * @return array{0: array<string, mixed>, 1: string} The record and the result constant.
	 *
	 * @spec openspec/changes/ar-invoice-payment-links/specs/ar-invoice-payment-links/spec.md (REQ-APL-005)
	 */
	private function settleWhenCapturedRequest(array $record, array $matched): array {
		$result = self::RESULT_APPLIED;
		if ($matched['outcome'] === self::OUTCOME_CAPTURED && $matched['schema'] === self::SCHEMA_PAYMENT_REQUEST) {
			[$record, $result] = $this->settleCapturedRequest(registerSlug: $matched['registerSlug'], record: $record);
		}

		return [$record, $result];
	}//end settleWhenCapturedRequest()

	/**
	 * Find the payment record carrying this paymentIntentId, PaymentRequest
	 * first, then DepositPayment (REQ-APL-004). The lookup is by intent id only,
	 * so the write is scoped to exactly the matched record.
	 *
	 * @param string $registerSlug    The register slug.
	 * @param string $paymentIntentId The gateway's payment intent id.
	 *
	 * @return array{0: ?array<string, mixed>, 1: ?string} The record and its schema, or two nulls.
	 */
	private function findRecordByIntent(string $registerSlug, string $paymentIntentId): array {
		foreach (self::SCHEMAS as $candidateSchema) {
			$matches = $this->objectService
				->setRegister($registerSlug)
				->setSchema($candidateSchema)
				->findAll(
					config: [
						'filters' => ['paymentIntentId' => $paymentIntentId],
						'limit' => 1,
					],
					// Callers are verified gateway webhooks and integriq events, not a user
					// session: neither the session's rights nor its organisation apply.
					_rbac: false,
					_multitenancy: false,
				);

			if (empty($matches) === false) {
				return [self::recordData(row: $matches[0]), $candidateSchema];
			}
		}

		return [null, null];
	}//end findRecordByIntent()

	/**
	 * A found row as the record array the outcome is applied to: OpenRegister
	 * returns an ObjectEntity, whose serialised form carries the id and the
	 * fields; its `@self` metadata is not written back.
	 *
	 * @param mixed $row The row findAll() returned.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/archive/2026-11-29-sandbox-payments-switch/tasks.md#task-3
	 */
	private static function recordData(mixed $row): array {
		if ($row instanceof JsonSerializable) {
			$row = $row->jsonSerialize();
		}

		if (is_array($row) === false) {
			return [];
		}

		unset($row['@self']);
		return $row;
	}//end recordData()

	/**
	 * Stamp the reported outcome on the record: the target state, the gateway,
	 * and per outcome the capture time, settlement reference and fee, or the
	 * operator-readable failure reason (never raw card data, REQ-APL-001).
	 *
	 * @param array<string, mixed> $record The payment record, stamped with its gateway.
	 * @param array<string, mixed> $event  The normalised event, with its known `outcome`.
	 *
	 * @return array<string, mixed> The stamped record.
	 */
	private function applyOutcome(array $record, array $event): array {
		$outcome = (string)($event['outcome'] ?? '');
		$record['state'] = self::TARGET_STATE[$outcome];

		if ($outcome === self::OUTCOME_CAPTURED) {
			$record['capturedAt'] = gmdate('Y-m-d\TH:i:s\Z');
			if (isset($event['settlementReference']) === true) {
				$record['settlementReference'] = (string)$event['settlementReference'];
			}

			if (isset($event['gatewayFeeAmount']) === true) {
				$record['gatewayFeeAmount'] = (float)$event['gatewayFeeAmount'];
			}
		} elseif ($outcome === self::OUTCOME_FAILED) {
			$record['failureReason'] = (string)($event['errorMessage'] ?? 'Payment failed at gateway.');
		}

		return $record;
	}//end applyOutcome()

	/**
	 * Settle a captured PaymentRequest.
	 *
	 * A request with an invoice behind it settles that invoice through its
	 * existing lifecycle, whatever its subjectKind: a school contribution stands
	 * on an object AND on its invoice, and the invoice already carries the
	 * revenue, so booking the object receipt as well would book the income twice
	 * (REQ-SCON-006). A request on an object without an invoice has its receipt
	 * booked by Shillinq against the account mapped to the request type (ADR-107
	 * / REQ-SOPR-002). When either is impossible the request lands in
	 * captured_unapplied — surfaced, never silently dropped (REQ-APL-005).
	 * DepositPayment capture is not handled here: its own lifecycle owns AR
	 * materialisation.
	 *
	 * @param string               $registerSlug The register slug.
	 * @param array<string, mixed> $record       The captured PaymentRequest.
	 *
	 * @return array{0: array<string, mixed>, 1: string} The request to save and the reconcile result.
	 */
	private function settleCapturedRequest(string $registerSlug, array $record): array {
		$hasInvoice = ((string)($record['invoiceReference'] ?? '') !== '');
		if ((string)($record['subjectKind'] ?? 'invoice') === 'object' && $hasInvoice === false) {
			$refusal = $this->bookObjectReceipt(registerSlug: $registerSlug, request: $record);
			if ($refusal !== null) {
				$record['state'] = 'captured_unapplied';
				$record['failureReason'] = $refusal;
				return [$record, self::RESULT_UNAPPLIED];
			}

			$record['confirmationSummary'] = $this->buildObjectConfirmationSummary(request: $record);
			$record = $this->settlements()->stampSettled(request: $record, settledAt: (string)$record['capturedAt'], via: 'provider');
			return [$record, self::RESULT_APPLIED];
		}

		$settledInvoice = $this->settleLinkedInvoice(registerSlug: $registerSlug, request: $record);
		if ($settledInvoice === null) {
			$record['state'] = 'captured_unapplied';
			return [$record, self::RESULT_UNAPPLIED];
		}

		// Write a subject-safe confirmation the debtor reads through the
		// existing read-only paymentRequests portal collection — no
		// dedicated inbox schema (portal-payment-initiation REQ-SPPI-005).
		$record['confirmationSummary'] = $this->buildConfirmationSummary(invoice: $settledInvoice, request: $record);
		$record = $this->settlements()->stampSettled(request: $record, settledAt: (string)$record['capturedAt'], via: 'provider');

		return [$record, self::RESULT_APPLIED];
	}//end settleCapturedRequest()

	/**
	 * Settle the ARInvoice linked to a captured PaymentRequest through the AR
	 * lifecycle (REQ-APL-005). AR core's matchPaid transition owns GL settlement
	 * posting, dunning stop, and ageing — this method posts nothing; it triggers
	 * the transition with the PaymentRequest as payment evidence.
	 *
	 * Returns null (so the caller sets captured_unapplied) when the invoice is
	 * missing or already in a non-settleable state (paid / written-off / voided /
	 * credited) — REQ-APL-005's "capture against an already-settled invoice
	 * becomes an exception, not a silent drop". On success, returns the
	 * just-settled invoice so the caller can compose the portal-payment-initiation
	 * REQ-SPPI-005 confirmation summary (invoiceNumber) without a second read.
	 *
	 * @param string $registerSlug The register slug.
	 * @param array<string, mixed> $request The captured PaymentRequest record.
	 *
	 * @return array<string, mixed>|null The settled ARInvoice, or null to route to captured_unapplied.
	 *
	 * @spec openspec/changes/ar-invoice-payment-links/specs/ar-invoice-payment-links/spec.md (REQ-APL-005)
	 */
	private function settleLinkedInvoice(string $registerSlug, array $request): ?array {
		$invoiceRef = (string)($request['invoiceReference'] ?? '');
		if ($invoiceRef === '') {
			$this->logger->warning('Shillinq: captured PaymentRequest has no invoiceReference; routing to captured_unapplied');
			return null;
		}

		try {
			// The by-id arm was findAll(['filters' => ['id' => …]]), which
			// matches NOTHING — `filters` addresses JSON properties and the
			// entity's `id` is not one — so every reference fell through to
			// the slug arm and an invoice referenced by uuid never reconciled.
			$invoices = $this->findLinkedInvoices(registerSlug: $registerSlug, invoiceRef: $invoiceRef);

			// A counter sale is a draft until its payment is captured: issue it first (REQ-RPPO-006).
			if (is_array($invoices[0] ?? null) === true) {
				$invoices[0] = $this->counterSales()->issueOnCapture(registerSlug: $registerSlug, invoice: $invoices[0]);
			}

			$invoice = $this->settleableInvoice(invoices: $invoices, invoiceRef: $invoiceRef);
			if ($invoice === null) {
				return null;
			}

			$invoice = $this->markInvoicePaid(invoice: $invoice, request: $request);

			$this->objectService->saveObject(
				object: $invoice,
				options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $registerSlug, schema: 'ARInvoice')),
				_rbac: false
			);

			// Book the capture: debit clearing, credit debtors, so the clearing
			// account holds what the provider holds until its payout
			// (receivables-provider-payouts D3, REQ-RPPO-003). Fail-soft inside.
			$this->captureBooking()->book(registerSlug: $registerSlug, request: $request, invoice: $invoice);

			// Post the realised FX gain/loss when the invoice was issued in a
			// foreign currency and settles at a different rate (REQ-MC-010).
			// Fail-open: a realised-FX resolution gap never un-settles a paid
			// invoice — the payment stands, the FX leg is logged and skipped.
			$this->postRealisedFxOnSettlement(invoice: $invoice, request: $request);

			return $invoice;
		} catch (\Throwable $e) {
			// Never silently drop a captured payment (REQ-APL-005). Routing to
			// captured_unapplied surfaces the exception for operator action.
			$this->logger->error(
				'Shillinq: ARInvoice settlement for a captured payment failed; routing to captured_unapplied',
				['invoiceReference' => $invoiceRef, 'exception' => $e->getMessage()]
			);
			return null;
		}//end try
	}//end settleLinkedInvoice()

	/**
	 * Look an ARInvoice up by id, falling back to its slug.
	 *
	 * @param string $registerSlug The register slug.
	 * @param string $invoiceRef The PaymentRequest's invoiceReference.
	 *
	 * @return mixed The matching invoices (empty when none).
	 *
	 * @spec openspec/changes/ar-invoice-payment-links/specs/ar-invoice-payment-links/spec.md (REQ-APL-005)
	 */
	private function findLinkedInvoices(string $registerSlug, string $invoiceRef): mixed {
		// The by-id arm was findAll(['filters' => ['id' => …]]), which
		// matches NOTHING — `filters` addresses JSON properties and the
		// entity's `id` is not one — so every reference fell through to
		// the slug arm and an invoice referenced by uuid never reconciled.
		$byId = ObjectIdentifier::findOne(
			scoped: $this->objectService
				->setRegister($registerSlug)
				->setSchema('ARInvoice'),
			id: $invoiceRef,
			scope: ['_rbac' => false]
		);
		$invoices = [];
		if ($byId !== null) {
			$invoices = [$byId];
		}

		if (empty($invoices) === true) {
			$invoices = $this->objectService
				->setRegister($registerSlug)
				->setSchema('ARInvoice')
				->findAll(
					config: [
						'filters' => ['slug' => $invoiceRef],
						'limit' => 1,
					],
					_rbac: false,
				);
		}

		return $invoices;
	}//end findLinkedInvoices()

	/**
	 * Return the first invoice when it can still be settled; log and return
	 * null when there is none or it is in a non-settleable state.
	 *
	 * @param mixed $invoices The invoices found for the reference.
	 * @param string $invoiceRef The PaymentRequest's invoiceReference.
	 *
	 * @return array<string, mixed>|null The settleable invoice, or null.
	 *
	 * @spec openspec/changes/ar-invoice-payment-links/specs/ar-invoice-payment-links/spec.md (REQ-APL-005)
	 */
	private function settleableInvoice(mixed $invoices, string $invoiceRef): array|null {
		if (empty($invoices) === true) {
			$this->logger->warning(
				'Shillinq: captured PaymentRequest references an unknown ARInvoice; routing to captured_unapplied',
				['invoiceReference' => $invoiceRef]
			);
			return null;
		}

		$invoice = $invoices[0];

		// ARInvoice's lifecycle field is `lifecycleState`. This read used to
		// take `state`, a property ARInvoice does not declare, so a real
		// issued invoice read as '' and every capture against it landed in
		// captured_unapplied (REQ-SCON-006).
		$invoiceState = (string)($invoice['lifecycleState'] ?? ($invoice['state'] ?? ''));

		// The AR matchPaid transition only fires from issued / partially-paid
		// / overdue. Any other state (already paid, written-off, voided,
		// disputed) means we cannot settle — surface as an exception.
		if (in_array($invoiceState, ['issued', 'partially-paid', 'overdue'], true) === false) {
			$this->logger->info(
				'Shillinq: ARInvoice is not in a settleable state for the captured payment; routing to captured_unapplied',
				['invoiceReference' => $invoiceRef, 'invoiceState' => $invoiceState]
			);
			return null;
		}

		return $invoice;
	}//end settleableInvoice()

	/**
	 * Trigger the existing AR lifecycle transition to paid, with the
	 * PaymentRequest as payment evidence. AR core owns the GL posting.
	 *
	 * @param array<string, mixed> $invoice The settleable ARInvoice.
	 * @param array<string, mixed> $request The captured PaymentRequest record.
	 *
	 * @return array<string, mixed> The invoice marked paid.
	 *
	 * @spec openspec/changes/ar-invoice-payment-links/specs/ar-invoice-payment-links/spec.md (REQ-APL-005)
	 */
	private function markInvoicePaid(array $invoice, array $request): array {
		$invoice['lifecycleState'] = 'paid';
		if (array_key_exists('state', $invoice) === true) {
			$invoice['state'] = 'paid';
		}

		$invoice['paymentEvidenceRef'] = (string)($request['paymentIntentId'] ?? '');
		$invoice['settlementReference'] = (string)($request['settlementReference'] ?? '');

		return $invoice;
	}//end markInvoicePaid()

	/**
	 * Compose the subject-safe settlement confirmation (portal-payment-initiation,
	 * REQ-SPPI-005) — a plain-language receipt the debtor reads through the
	 * existing read-only paymentRequests portal collection. Never includes any
	 * internal/PCI detail — only the invoice's own human-readable number, the
	 * capture date and the opaque settlement/payment reference.
	 *
	 * @param array<string, mixed> $invoice The just-settled ARInvoice (state=paid).
	 * @param array<string, mixed> $request The captured PaymentRequest record.
	 *
	 * @return string The confirmation summary.
	 *
	 * @spec openspec/specs/portal-payment-initiation/spec.md (REQ-SPPI-005)
	 */
	private function buildConfirmationSummary(array $invoice, array $request): string {
		$invoiceNumber = (string)($invoice['invoiceNumber'] ?? ($request['invoiceReference'] ?? ''));

		$capturedAt = (string)($request['capturedAt'] ?? '');
		$date = gmdate('Y-m-d');
		if ($capturedAt !== '') {
			$date = substr($capturedAt, 0, 10);
		}

		$reference = (string)($request['settlementReference'] ?? ($request['paymentIntentId'] ?? ''));

		return sprintf('Invoice %s paid on %s, reference %s.', $invoiceNumber, $date, $reference);
	}//end buildConfirmationSummary()

	/**
	 * Book the receipt for a captured request that stands on an object.
	 *
	 * Posts ONE JournalEntry with two lines through its declared `postDirect`
	 * transition: a credit on the revenue account mapped to the request type,
	 * and a debit on the clearing account the money arrived through. Posting
	 * materialises the GLTransaction and its GLLines, the way every posting in
	 * shillinq does; a GLTransaction saved with inline lines is refused by the
	 * register, whose `lines` holds GLLine uuids. The subject travels in the
	 * description of the entry and of both lines, so the posting still says
	 * which case was paid for long after the request itself has been archived.
	 *
	 * Returns null when the receipt is booked, or a reason when it is not. An
	 * unmapped request type is the reason that matters: it names the type, so an
	 * administrator can add the mapping and replay, rather than hunting for a
	 * receipt that landed on a guessed account (REQ-SOPR-002).
	 *
	 * @param string $registerSlug The register slug.
	 * @param array<string, mixed> $request The captured PaymentRequest, by value.
	 *
	 * @return string|null Null on success, or the refusal reason.
	 *
	 * @spec openspec/changes/case-payment-requests/specs/object-payment-requests/spec.md (REQ-SOPR-002)
	 */
	private function bookObjectReceipt(string $registerSlug, array &$request): ?string {
		$requestType = (string)($request['requestType'] ?? '');
		if ($requestType === '') {
			return 'This payment request stands on an object but names no requestType, so no revenue account can be resolved.';
		}

		$account = $this->revenueAccounts()->resolve(requestType: $requestType);
		if ($account === null) {
			return sprintf(
				'No revenue account is mapped for request type "%s"; add it to paymentRevenueAccounts and replay the capture.',
				$requestType
			);
		}

		$amount = (float)($request['amount'] ?? 0);
		if ($amount <= 0.0) {
			return 'This payment request carries no amount above zero, so there is nothing to book.';
		}

		$request['revenueAccount'] = $account;

		return $this->bookMappedReceipt(registerSlug: $registerSlug, request: $request);
	}//end bookObjectReceipt()

	/**
	 * Book a receipt whose request carries its revenue account, refusing when no clearing account is configured.
	 *
	 * A refused request is left without the revenue account stamp.
	 *
	 * @param string               $registerSlug The register slug.
	 * @param array<string, mixed> $request      The captured PaymentRequest, stamped with its revenueAccount.
	 *
	 * @return string|null Null on success, or the refusal reason.
	 *
	 * @spec openspec/changes/case-payment-requests/specs/object-payment-requests/spec.md (REQ-SOPR-002)
	 */
	private function bookMappedReceipt(string $registerSlug, array &$request): ?string {
		try {
			$clearing = $this->revenueAccounts()->requireClearing();
		} catch (InvalidArgumentException $e) {
			unset($request['revenueAccount']);
			return $e->getMessage();
		}

		$journal = $this->buildReceiptJournal(request: $request, clearing: $clearing);

		return $this->postReceiptJournal(registerSlug: $registerSlug, journal: $journal, requestType: (string)($request['requestType'] ?? ''));
	}//end bookMappedReceipt()

	/**
	 * Build the two-line receipt JournalEntry for a captured object request.
	 *
	 * @param array<string, mixed> $request  The captured PaymentRequest, stamped with the revenueAccount mapped to its requestType.
	 * @param string               $clearing The configured clearing account the receipt is debited to.
	 *
	 * @return array<string, mixed> The draft JournalEntry.
	 *
	 * @spec openspec/changes/case-payment-requests/specs/object-payment-requests/spec.md (REQ-SOPR-002)
	 */
	private function buildReceiptJournal(array $request, string $clearing): array {
		$subject = [];
		if (is_array($request['subject'] ?? null) === true) {
			$subject = (array)$request['subject'];
		}

		$memo = $this->describeSubject(subject: $subject, requestType: (string)($request['requestType'] ?? ''));
		$capturedAt = (string)($request['capturedAt'] ?? gmdate('Y-m-d\TH:i:s\Z'));
		$postingDate = substr($capturedAt, 0, 10);

		$journal = [
			'journalNumber' => sprintf('PR-%s', (string)($request['paymentIntentId'] ?? $postingDate)),
			'entryDate' => $postingDate,
			'description' => $memo,
			'journalType' => 'manual',
			'approvalState' => 'not-required',
			'administrationId' => (string)($request['administrationId'] ?? ''),
			'state' => 'draft',
			'lines' => [
				[
					'accountNumber' => $clearing,
					'side' => 'debit',
					'amount' => (float)($request['amount'] ?? 0),
					'description' => $memo,
				],
				[
					'accountNumber' => (string)$request['revenueAccount'],
					'side' => 'credit',
					'amount' => (float)($request['amount'] ?? 0),
					'description' => $memo,
				],
			],
		];

		return $journal;
	}//end buildReceiptJournal()

	/**
	 * Save the receipt JournalEntry and post it through `postDirect`.
	 *
	 * @param string $registerSlug The register slug.
	 * @param array<string, mixed> $journal The draft JournalEntry.
	 * @param string $requestType The request type (for the error log).
	 *
	 * @return string|null Null on success, or the refusal reason.
	 *
	 * @spec openspec/changes/case-payment-requests/specs/object-payment-requests/spec.md (REQ-SOPR-002)
	 */
	private function postReceiptJournal(string $registerSlug, array $journal, string $requestType): string|null {
		try {
			$saved = $this->objectService->saveObject(
				object: $journal,
				options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $registerSlug, schema: 'JournalEntry')),
				_rbac: false
			);
			$journalId = ObjectIdentifier::resolve(saved: $saved);
			if ($journalId === '') {
				return 'The receipt could not be posted: the journal entry was saved without an id.';
			}

			$this->transitions()->run(objectId: $journalId, action: 'postDirect');
		} catch (\Throwable $e) {
			$this->logger->error(
				'Shillinq: could not post the receipt for a captured object payment request',
				['requestType' => $requestType, 'exception' => $e->getMessage()]
			);
			return sprintf('The receipt could not be posted: %s', $e->getMessage());
		}

		return null;
	}//end postReceiptJournal()

	/**
	 * A one-line, subject-safe receipt for a captured object request.
	 *
	 * @param array<string, mixed> $request The captured PaymentRequest.
	 *
	 * @return string The confirmation summary.
	 *
	 * @spec openspec/changes/case-payment-requests/specs/object-payment-requests/spec.md (REQ-SOPR-002)
	 */
	private function buildObjectConfirmationSummary(array $request): string {
		$capturedAt = (string)($request['capturedAt'] ?? '');
		$date = substr($capturedAt, 0, 10);
		if ($capturedAt === '') {
			$date = gmdate('Y-m-d');
		}

		$subject = [];
		if (is_array($request['subject'] ?? null) === true) {
			$subject = (array)$request['subject'];
		}

		$reference = (string)($request['settlementReference'] ?? ($request['paymentIntentId'] ?? ''));
		$what = (string)($request['description'] ?? $this->describeSubject(
			subject: $subject,
			requestType: (string)($request['requestType'] ?? 'other'),
		));

		return sprintf('%s paid on %s, reference %s.', $what, $date, $reference);
	}//end buildObjectConfirmationSummary()

	/**
	 * Name the subject of an object request in one readable phrase.
	 *
	 * @param array<string, mixed> $subject The semantic reference (ADR-048).
	 * @param string $requestType The request type.
	 *
	 * @return string The phrase.
	 */
	private function describeSubject(array $subject, string $requestType): string {
		$type = (string)($subject['type'] ?? 'object');
		$id = (string)($subject['id'] ?? '');

		if ($id === '') {
			return sprintf('%s on a %s', $requestType, $type);
		}

		return sprintf('%s on %s %s', $requestType, $type, $id);
	}//end describeSubject()

	/**
	 * Post the settlement-time realised FX gain/loss for a just-paid ARInvoice
	 * through RealisedFxSettlementService (REQ-MC-010). The settlement rate is
	 * taken from the PaymentRequest when the gateway reported one
	 * (`settlementFxRate`), otherwise the service resolves it from the FxRate
	 * register at the payment date. Fail-open: any failure is logged and
	 * swallowed so a foreign-currency invoice still settles.
	 *
	 * @param array<string, mixed> $invoice The ARInvoice that was just marked paid.
	 * @param array<string, mixed> $request The captured PaymentRequest (may carry settlementFxRate/capturedAt).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bookkeeping-multi-currency/spec.md (REQ-MC-010)
	 */
	private function postRealisedFxOnSettlement(array $invoice, array $request): void {
		try {
			$service = $this->container->get('OCA\Shillinq\Service\Treasury\RealisedFxSettlementService');

			$settlementRate = null;
			if (isset($request['settlementFxRate']) === true && (float)$request['settlementFxRate'] > 0.0) {
				$settlementRate = (float)$request['settlementFxRate'];
			}

			$settlementDate = null;
			if (isset($request['capturedAt']) === true && (string)$request['capturedAt'] !== '') {
				$settlementDate = substr((string)$request['capturedAt'], 0, 10);
			}

			$service->postRealisedFxOnSettlement(
				invoice: $invoice,
				settlementRate: $settlementRate,
				settlementDate: $settlementDate,
			);
		} catch (\Throwable $e) {
			$this->logger->warning(
				'Shillinq: realised-FX posting on settlement failed (payment still settled)',
				['exception' => $e->getMessage()]
			);
		}//end try

	}//end postRealisedFxOnSettlement()

	/**
	 * Polling fallback for missed webhooks (REQ-APL-004 polling fallback).
	 *
	 * Queries all PaymentRequest AND DepositPayment records still in `pending`
	 * (the same shared service — no second job) and reconciles each against the
	 * gateway status reported by $statusProvider. The provider is a callable so
	 * the live OpenConnector.getPaymentStatus() call can be injected at runtime
	 * and mocked in tests; it receives the paymentIntentId and MUST return one of
	 * the OUTCOME_* constants, or null/'' to leave the record pending.
	 *
	 * The actual scheduling is declared on the schemas as an
	 * x-openregister-scheduled-workflow (ADR-031) — no app-local TimedJob exists.
	 *
	 * @param callable(string): ?string $statusProvider Maps a paymentIntentId to an OUTCOME_* or null.
	 *
	 * @return array{scanned: int, reconciled: int} Counters for observability.
	 *
	 * @spec openspec/changes/ar-invoice-payment-links/specs/ar-invoice-payment-links/spec.md (REQ-APL-004)
	 */
	public function pollPending(callable $statusProvider): array {
		$scanned = 0;
		$reconciled = 0;

		foreach (self::SCHEMAS as $schema) {
			$counters = $this->pollSchema(schema: $schema, statusProvider: $statusProvider);
			$scanned += $counters['scanned'];
			$reconciled += $counters['reconciled'];
		}

		return [
			'scanned' => $scanned,
			'reconciled' => $reconciled,
		];
	}//end pollPending()

	/**
	 * Page through one schema's pending records and reconcile each.
	 *
	 * @param string   $schema         The schema to poll, in the configured register.
	 * @param callable $statusProvider Maps a paymentIntentId to an OUTCOME_* or null.
	 *
	 * @return array{scanned: int, reconciled: int} The counters for this schema.
	 */
	private function pollSchema(string $schema, callable $statusProvider): array {
		$pageSize = 200;
		$page = 1;
		$scanned = 0;
		$reconciled = 0;

		do {
			$batch = $this->objectService
				->setRegister($this->getRegisterSlug())
				->setSchema($schema)
				->findAll(
					config: [
						'filters' => ['state' => 'pending'],
						'limit' => $pageSize,
						'offset' => (($page - 1) * $pageSize),
					],
					_rbac: false,
				);
			$batchSize = count($batch);

			foreach ($batch as $record) {
				$scanned++;
				if ($this->pollRecord(record: $record, statusProvider: $statusProvider) === true) {
					$reconciled++;
				}
			}

			$page++;
		} while ($batchSize === $pageSize);

		return ['scanned' => $scanned, 'reconciled' => $reconciled];
	}//end pollSchema()

	/**
	 * Ask the gateway for one pending record's status and reconcile it.
	 *
	 * A record without an intent id, a failing status lookup (logged) or an
	 * empty outcome leaves the record pending.
	 *
	 * @param array<string, mixed> $record         The pending record.
	 * @param callable             $statusProvider Maps a paymentIntentId to an OUTCOME_* or null.
	 *
	 * @return bool Whether the record was applied or became unapplied.
	 */
	private function pollRecord(array $record, callable $statusProvider): bool {
		$intentId = (string)($record['paymentIntentId'] ?? '');
		if ($intentId === '') {
			return false;
		}

		$outcome = $this->lookupPollOutcome(intentId: $intentId, statusProvider: $statusProvider);

		if ($outcome === null || $outcome === '') {
			return false;
		}

		$result = $this->reconcile(
			gateway: (string)($record['paymentGateway'] ?? 'mollie'),
			event: [
				'paymentIntentId' => $intentId,
				'outcome' => $outcome,
			],
		);

		return ($result['result'] === self::RESULT_APPLIED || $result['result'] === self::RESULT_UNAPPLIED);
	}//end pollRecord()

	/**
	 * Ask the status provider for an intent's outcome; a failing lookup is logged and yields null.
	 *
	 * @param string   $intentId       The paymentIntentId.
	 * @param callable $statusProvider Maps a paymentIntentId to an OUTCOME_* or null.
	 *
	 * @return mixed The provider's outcome, or null when the lookup failed.
	 */
	private function lookupPollOutcome(string $intentId, callable $statusProvider): mixed {
		try {
			return $statusProvider($intentId);
		} catch (\Throwable $e) {
			$this->logger->warning(
				'Shillinq: payment polling status lookup failed',
				['exception' => $e->getMessage()]
			);
			return null;
		}
	}//end lookupPollOutcome()
}//end class
