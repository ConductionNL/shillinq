<?php

/**
 * Shillinq Deposit Reconciliation Service
 *
 * Idempotently reconciles a DepositPayment record with a payment outcome reported
 * by the gateway — via the webhook listener (REQ-DP-006) or the polling fallback
 * background job (REQ-DP-007). Both paths funnel through reconcile() so the
 * idempotency rule lives in exactly one place: an outcome is applied at most once.
 *
 * Per ADR-031 this is the single-method orchestration exception: the declarative
 * x-openregister-lifecycle on the DepositPayment schema owns the AR invoice / credit
 * note materialisation and notifications; this service only performs the idempotent
 * lookup-and-state-flip that an async, signature-verified caller requires.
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
 * @spec openspec/specs/bookings-deposits/spec.md (REQ-DP-006, REQ-DP-007, REQ-DP-011)
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Shillinq\Kernel\Contracts\DepositReconciliationServiceInterface;
use OCA\Shillinq\Service\External\DepositPayment\DepositPaymentAdapterInterface;
use OCA\Shillinq\Service\Lifecycle\ObjectTransitionRunner;
use OCA\Shillinq\Kernel\Model\DepositPaymentResult;
use OCA\Shillinq\Support\RegisterSlug;
use OCP\IAppConfig;
use Psr\Log\LoggerInterface;

/**
 * Idempotent reconciliation of DepositPayment records against gateway outcomes.
 *
 * @spec openspec/specs/bookings-deposits/spec.md (REQ-DP-006, REQ-DP-007)
 */
class DepositReconciliationService implements DepositReconciliationServiceInterface {

	/**
	 * Result: the outcome was applied (state changed).
	 *
	 * @var string
	 */
	public const RESULT_APPLIED = 'applied';

	/**
	 * Result: idempotent no-op — the deposit was already in the target state.
	 *
	 * @var string
	 */
	public const RESULT_NOOP = 'noop';

	/**
	 * Result: no DepositPayment matched the payment intent.
	 *
	 * @var string
	 */
	public const RESULT_NOT_FOUND = 'not-found';

	/**
	 * Target lifecycle state per outcome.
	 *
	 * @var array<string, string>
	 */
	private const TARGET_STATE = [
		self::OUTCOME_AUTHORIZED => 'authorized',
		self::OUTCOME_FAILED => 'failed',
		self::OUTCOME_VOIDED => 'voided',
	];

	/**
	 * States that are terminal/already-settled and must not be downgraded by a
	 * late or replayed webhook. Authorization, capture and void are sticky.
	 *
	 * @var array<string, array<string>>
	 */
	private const ALREADY_SETTLED = [
		self::OUTCOME_AUTHORIZED => ['authorized', 'captured', 'voided'],
		self::OUTCOME_FAILED => ['failed', 'authorized', 'captured', 'voided'],
		self::OUTCOME_VOIDED => ['voided'],
	];

	/**
	 * Constructor for DepositReconciliationService.
	 *
	 * @param IAppConfig $appConfig App config for the register slug.
	 * @param LoggerInterface $logger Logger.
	 * @param ObjectServiceInterface $objectService OpenRegister's object service, injected per ADR-083.
	 * @param ?DepositPaymentAdapterInterface $adapter Optional DepositPayment lifecycle
	 *                                                 adapter. When supplied, the scheduled
	 *                                                 polling workflow (REQ-DP-007) can call
	 *                                                 `pollPendingViaAdapter()` to project
	 *                                                 gateway status onto OUTCOME_* without
	 *                                                 the caller having to know about the
	 *                                                 adapter at all. Optional so existing
	 *                                                 call sites that pass an explicit
	 *                                                 `pollPending($callable)` still work.
	 * @param ?ObjectTransitionRunner $transitions Runs the BookingOrder `cancelUnpaid` transition when a
	 *                                             deposit fails (REQ-DP-004). Optional so call sites that
	 *                                             only reconcile deposits keep working; without it a failed
	 *                                             deposit leaves its order untouched.
	 *
	 * @return void
	 */
	public function __construct(
		private IAppConfig $appConfig,
		private LoggerInterface $logger,
		private readonly ObjectServiceInterface $objectService,
		private ?DepositPaymentAdapterInterface $adapter = null,
		private readonly ?ObjectTransitionRunner $transitions = null,
	) {
	}//end __construct()

	/**
	 * Reconcile a single DepositPayment against a reported outcome.
	 *
	 * Idempotent: if the deposit is already in (or beyond) the target state for the
	 * given outcome, the call is a no-op and no AR invoice/credit note is duplicated
	 * (REQ-DP-006). The lookup is by paymentIntentId, scoping the write to exactly
	 * the matched record (no IDOR — the gateway never supplies a record id).
	 *
	 * @param string $paymentIntentId The opaque gateway payment intent reference.
	 * @param string $outcome One of the OUTCOME_* constants.
	 * @param string $gateway The gateway slug ('mollie'|'stripe').
	 * @param array<string, string|null> $error Failure detail (REQ-DP-011): optional keys code (machine error code)
	 *                                         and message (human-readable error).
	 *
	 * @return string One of the RESULT_* constants.
	 *
	 * @spec openspec/specs/bookings-deposits/spec.md (REQ-DP-006, REQ-DP-011)
	 */
	public function reconcile(
		string $paymentIntentId,
		string $outcome,
		string $gateway,
		array $error = [],
	): string {
		$early = $this->earlyResult(paymentIntentId: $paymentIntentId, outcome: $outcome);
		if ($early !== null) {
			return $early;
		}

		$registerSlug = RegisterSlug::fromConfig(config: $this->appConfig);

		$deposit = $this->findDepositByIntent(registerSlug: $registerSlug, paymentIntentId: $paymentIntentId);
		$skip = $this->skipResult(deposit: $deposit, outcome: $outcome, gateway: $gateway);
		if ($skip !== null) {
			return $skip;
		}

		$deposit = $this->applyOutcome(
			deposit: $deposit,
			report: [
				'outcome' => $outcome,
				'gateway' => $gateway,
				'code' => ($error['code'] ?? null),
				'message' => ($error['message'] ?? null),
			]
		);

		$this->saveDeposit(registerSlug: $registerSlug, deposit: $deposit);

		if ($outcome === self::OUTCOME_FAILED) {
			$this->cancelUnpaidOrder(registerSlug: $registerSlug, deposit: $deposit);
		}

		return self::RESULT_APPLIED;
	}//end reconcile()

	/**
	 * Cancel the booking Order that waits on a deposit that has now failed (REQ-DP-004).
	 *
	 * Only an Order still in `pending_payment` moves, through its declared `cancelUnpaid`
	 * transition, which also sends the cancellation notice. The deposit is already saved,
	 * so a refused or failing transition is logged and never undoes the reconciliation.
	 *
	 * @param string               $registerSlug The register slug.
	 * @param array<string, mixed> $deposit      The failed deposit.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bookings-deposits/spec.md (REQ-DP-004)
	 */
	private function cancelUnpaidOrder(string $registerSlug, array $deposit): void {
		$orderRef = (string)($deposit['orderId'] ?? '');
		if ($orderRef === '' || $this->transitions === null) {
			return;
		}

		// An orderId is unique only within its administration, so scope the lookup to the
		// deposit's administration: RBAC is off here and must not reach another tenant's order.
		$filters        = ['orderId' => $orderRef, 'state' => 'pending_payment'];
		$administration = (string)($deposit['administrationId'] ?? '');
		if ($administration !== '') {
			$filters['administrationId'] = $administration;
		}

		$orders = $this->objectService
			->setRegister($registerSlug)
			->setSchema('BookingOrder')
			->findAll(
				config: [
					'filters' => $filters,
					'limit' => 1,
				],
				_rbac: false,
			);
		$uuid = (string)($orders[0]['id'] ?? ($orders[0]['@self']['id'] ?? ''));
		if ($uuid === '') {
			return;
		}

		try {
			$this->transitions->runAsSystem(objectId: $uuid, action: 'cancelUnpaid');
		} catch (\Throwable $e) {
			$this->logger->warning(
				'Shillinq: the order of a failed deposit could not be cancelled',
				['orderId' => $orderRef, 'exception' => $e->getMessage()]
			);
		}
	}//end cancelUnpaidOrder()

	/**
	 * The result for an unknown outcome or an empty intent id, or null to go on.
	 *
	 * @param string $paymentIntentId The opaque gateway payment intent reference.
	 * @param string $outcome         The reported outcome.
	 *
	 * @return string|null
	 */
	private function earlyResult(string $paymentIntentId, string $outcome): string|null {
		if (isset(self::TARGET_STATE[$outcome]) === false) {
			return self::RESULT_NOOP;
		}

		if ($paymentIntentId === '') {
			return self::RESULT_NOT_FOUND;
		}

		return null;
	}//end earlyResult()

	/**
	 * The result for a missing or already-settled deposit, or null to apply the outcome.
	 *
	 * @param array<string, mixed>|null $deposit The deposit, or null when none matched.
	 * @param string                    $outcome The reported outcome.
	 * @param string                    $gateway The gateway slug.
	 *
	 * @return string|null
	 */
	private function skipResult(array|null $deposit, string $outcome, string $gateway): string|null {
		if ($deposit === null) {
			return self::RESULT_NOT_FOUND;
		}

		$currentState = (string)($deposit['state'] ?? 'draft');

		// Idempotency / no-downgrade guard: if the deposit is already settled in a
		// way that supersedes this outcome, do nothing (REQ-DP-006).
		if ($this->isAlreadySettled(currentState: $currentState, outcome: $outcome, gateway: $gateway) === true) {
			return self::RESULT_NOOP;
		}

		return null;
	}//end skipResult()

	/**
	 * Whether the deposit is already settled in a way that supersedes the outcome (logged).
	 *
	 * @param string $currentState The deposit's state.
	 * @param string $outcome      The reported outcome.
	 * @param string $gateway      The gateway slug.
	 *
	 * @return bool
	 */
	private function isAlreadySettled(string $currentState, string $outcome, string $gateway): bool {
		if (in_array($currentState, self::ALREADY_SETTLED[$outcome], true) === true) {
			$this->logger->debug(
				'Shillinq: deposit webhook is an idempotent no-op',
				['gateway' => $gateway, 'currentState' => $currentState, 'outcome' => $outcome]
			);
			return true;
		}

		return false;
	}//end isAlreadySettled()

	/**
	 * Save a deposit without RBAC.
	 *
	 * @param string               $registerSlug The register slug.
	 * @param array<string, mixed> $deposit      The deposit.
	 *
	 * @return void
	 */
	private function saveDeposit(string $registerSlug, array $deposit): void {
		$this->objectService->saveObject(
			object: $deposit,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $registerSlug, schema: 'DepositPayment')),
			_rbac: false
		);
	}//end saveDeposit()

	/**
	 * The DepositPayment carrying this paymentIntentId, looked up without RBAC:
	 * gateway webhooks are authenticated by signature, not by a Nextcloud session.
	 *
	 * @param string $registerSlug    The register slug.
	 * @param string $paymentIntentId The gateway's payment intent id.
	 *
	 * @return array<string, mixed>|null The deposit, or null when none matches.
	 */
	private function findDepositByIntent(string $registerSlug, string $paymentIntentId): ?array {
		$matches = $this->objectService
			->setRegister($registerSlug)
			->setSchema('DepositPayment')
			->findAll(
				config: [
					'filters' => ['paymentIntentId' => $paymentIntentId],
					'limit' => 1,
				],
				_rbac: false,
			);

		if (empty($matches) === true) {
			return null;
		}

		return $matches[0];
	}//end findDepositByIntent()

	/**
	 * Stamp the reported outcome on the deposit: the target state, the gateway,
	 * the webhook time, and per outcome the authorized or voided time, or the
	 * failure code and message (REQ-DP-011: never raw card data).
	 *
	 * @param array<string, mixed> $deposit The deposit.
	 * @param array{outcome: string, gateway: string, code: string|null, message: string|null} $report Outcome, gateway, error code and message.
	 *
	 * @return array<string, mixed> The stamped deposit.
	 */
	private function applyOutcome(array $deposit, array $report): array {
		$outcome      = $report['outcome'];
		$gateway      = $report['gateway'];
		$errorCode    = $report['code'];
		$errorMessage = $report['message'];
		$deposit['state'] = self::TARGET_STATE[$outcome];
		$deposit['paymentGateway'] = $gateway;
		$deposit['lastWebhookAttempt'] = gmdate('Y-m-d\TH:i:s\Z');

		if ($outcome === self::OUTCOME_AUTHORIZED) {
			$deposit['authorizedAt'] = gmdate('Y-m-d\TH:i:s\Z');
		} elseif ($outcome === self::OUTCOME_VOIDED) {
			$deposit['voidedAt'] = gmdate('Y-m-d\TH:i:s\Z');
		} elseif ($outcome === self::OUTCOME_FAILED) {
			$deposit['lastErrorCode'] = ($errorCode ?? 'payment_failed');
			$deposit['lastErrorMessage'] = ($errorMessage ?? 'Payment failed at gateway.');
		}

		return $deposit;
	}//end applyOutcome()

	/**
	 * Polling fallback for missed webhooks (REQ-DP-007).
	 *
	 * Queries all DepositPayment records still in `pending` and reconciles each
	 * against the gateway status reported by $statusProvider. The provider is a
	 * callable so the live OpenConnector.getPaymentStatus() call can be injected at
	 * runtime and mocked in tests; it receives the paymentIntentId and MUST return
	 * one of the OUTCOME_* constants, or null/'' to leave the deposit pending.
	 *
	 * The actual scheduling is declared on the DepositPayment schema as an
	 * x-openregister-scheduled-workflow (ADR-031) — no app-local TimedJob exists.
	 *
	 * @param callable(string): ?string $statusProvider Maps a paymentIntentId to an OUTCOME_* or null.
	 *
	 * @return array{scanned: int, reconciled: int} Counters for observability.
	 *
	 * @spec openspec/specs/bookings-deposits/spec.md (REQ-DP-007)
	 */
	public function pollPending(callable $statusProvider): array {
		$registerSlug = RegisterSlug::fromConfig(config: $this->appConfig);

		$pageSize = 200;
		$page = 1;
		$scanned = 0;
		$reconciled = 0;
		$batchSize = 0;

		do {
			$batch = $this->pendingPage(registerSlug: $registerSlug, page: $page, pageSize: $pageSize);
			$batchSize = count($batch);

			foreach ($batch as $deposit) {
				$scanned++;
				if ($this->pollDeposit(deposit: $deposit, statusProvider: $statusProvider) === true) {
					$reconciled++;
				}
			}

			$page++;
		} while ($batchSize === $pageSize);

		return [
			'scanned' => $scanned,
			'reconciled' => $reconciled,
		];
	}//end pollPending()

	/**
	 * One page of pending DepositPayment records, read without RBAC.
	 *
	 * @param string $registerSlug The register slug.
	 * @param int    $page         The 1-based page.
	 * @param int    $pageSize     The page size.
	 *
	 * @return array<int, mixed>
	 */
	private function pendingPage(string $registerSlug, int $page, int $pageSize): array {
		return $this->objectService
			->setRegister($registerSlug)
			->setSchema('DepositPayment')
			->findAll(
				config: [
					'filters' => ['state' => 'pending'],
					'limit' => $pageSize,
					'offset' => (($page - 1) * $pageSize),
				],
				_rbac: false,
			);
	}//end pendingPage()

	/**
	 * Reconcile one pending deposit against the status its gateway reports.
	 *
	 * @param mixed    $deposit        The pending deposit.
	 * @param callable $statusProvider Maps a paymentIntentId to an OUTCOME_* or null.
	 *
	 * @return bool True when the outcome was applied.
	 */
	private function pollDeposit(mixed $deposit, callable $statusProvider): bool {
		$intentId = (string)($deposit['paymentIntentId'] ?? '');
		if ($intentId === '') {
			return false;
		}

		$outcome = $this->statusOf(intentId: $intentId, statusProvider: $statusProvider);
		if ($outcome === null || $outcome === '') {
			return false;
		}

		$result = $this->reconcile(
			paymentIntentId: $intentId,
			outcome: $outcome,
			gateway: (string)($deposit['paymentGateway'] ?? 'mollie'),
		);
		return $result === self::RESULT_APPLIED;
	}//end pollDeposit()

	/**
	 * The status the provider reports, or null (logged) when the lookup throws.
	 *
	 * @param string   $intentId       The paymentIntentId.
	 * @param callable $statusProvider Maps a paymentIntentId to an OUTCOME_* or null.
	 *
	 * @return mixed
	 */
	private function statusOf(string $intentId, callable $statusProvider): mixed {
		try {
			return $statusProvider($intentId);
		} catch (\Throwable $e) {
			$this->logger->warning(
				'Shillinq: deposit polling status lookup failed',
				['exception' => $e->getMessage()]
			);
			return null;
		}
	}//end statusOf()

	/**
	 * Adapter-backed polling fallback (REQ-DP-007).
	 *
	 * Convenience wrapper that synthesises the status-provider callable
	 * from the injected `DepositPaymentAdapterInterface`. The scheduled
	 * polling workflow (`shillinq-deposit-polling-fallback`) hits this
	 * method so the lifecycle code never sees a Mollie-vs-Stripe branch —
	 * the adapter projects the gateway's raw status onto the
	 * DepositPayment lifecycle state (`pending`, `authorized`, `failed`,
	 * `voided`) and this service maps that lifecycle state to one of the
	 * OUTCOME_* constants. Dormant adapter outcomes (the
	 * `LogDepositPaymentAdapter` synthetic `pending` / `PAYMENT_DEFERRED`
	 * envelope) leave the deposit pending — no premature lifecycle
	 * advancement.
	 *
	 * When no adapter is bound, the method returns a zeroed counter pair
	 * and logs a warning so the scheduled-workflow tick is observable
	 * even on tenants that have not yet configured a PSP.
	 *
	 * @return array{scanned: int, reconciled: int} Counters for observability.
	 *
	 * @spec openspec/specs/bookings-deposits/spec.md (REQ-DP-007)
	 */
	public function pollPendingViaAdapter(): array {
		if ($this->adapter === null) {
			$this->logger->warning(
				'Shillinq DepositReconciliationService::pollPendingViaAdapter() called without an adapter bound — '
				. 'returning empty counters. Configure DepositPaymentAdapterInterface in Application::register() to enable.'
			);
			return ['scanned' => 0, 'reconciled' => 0];
		}

		$adapter = $this->adapter;
		$logger = $this->logger;

		return $this->pollPending(
			statusProvider: static function (string $intentId) use ($adapter, $logger): ?string {
				try {
					$result = $adapter->fetchStatus($intentId, '');
				} catch (\Throwable $e) {
					$logger->warning(
						'Shillinq DepositPayment fetchStatus threw — skipping for this tick',
						['paymentIntentId' => $intentId, 'exception' => $e->getMessage()]
					);
					return null;
				}

				// Dormant adapter MUST NOT advance the lifecycle (per
				// LogDepositPaymentAdapter docblock + REQ-DP-007).
				if ($result->dormant === true) {
					return null;
				}

				return self::lifecycleStateToOutcome(result: $result);
			}
		);
	}//end pollPendingViaAdapter()

	/**
	 * Map a `DepositPaymentResult.lifecycleState` to one of the
	 * `OUTCOME_*` constants the reconcile loop understands.
	 *
	 * Pure mapping — no side effects — pulled out so the test surface can
	 * verify the projection contract independent of the adapter wiring.
	 *
	 * @param DepositPaymentResult $result The adapter result.
	 *
	 * @return ?string One of OUTCOME_AUTHORIZED / OUTCOME_FAILED /
	 *                 OUTCOME_VOIDED, or NULL when the lifecycle state
	 *                 does not warrant a reconciliation advance (e.g.
	 *                 `pending`, `draft`, `captured` — `captured` is
	 *                 covered by the AUTHORIZED → CAPTURED transition
	 *                 the lifecycle owns separately).
	 */
	public static function lifecycleStateToOutcome(DepositPaymentResult $result): ?string {
		return match ($result->lifecycleState) {
			'authorized', 'captured' => self::OUTCOME_AUTHORIZED,
			'failed' => self::OUTCOME_FAILED,
			'voided' => self::OUTCOME_VOIDED,
			default => null,
		};
	}//end lifecycleStateToOutcome()
}//end class
