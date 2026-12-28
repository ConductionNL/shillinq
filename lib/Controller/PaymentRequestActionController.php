<?php

/**
 * Payment Request Action Controller
 *
 * The two things a handler does from the payment-requests panel on a case:
 * send the payment link to the debtor, and record that the money arrived
 * another way. Both run in shillinq's own DI context, which is the point of
 * the render-surface half being shillinq's rather than the case app's.
 *
 * Both are gated on `payment.administer`, and both refuse before they touch
 * anything: a handler who may see a case is not automatically a handler who
 * may settle its money.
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
 * @spec openspec/changes/case-payment-requests/specs/object-payment-requests/spec.md (REQ-SOPR-004)
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Controller;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Shillinq\Kernel\Contracts\FeeScheduleServiceInterface;
use OCA\Shillinq\Kernel\Contracts\PaymentActionAuthorizerInterface;
use OCA\Shillinq\Kernel\Contracts\PaymentRequestLeafProviderInterface;
use OCA\Shillinq\Kernel\Contracts\PaymentSettlementServiceInterface;
use OCA\Shillinq\Kernel\Exception\PaymentSettlementRefusedException;
use OCA\Shillinq\Util\ObjectIdentifier;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IAppConfig;
use OCP\IRequest;
use OCP\Mail\IMailer;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectRef;

/**
 * Sends a payment link and records a settlement by other means.
 *
 * @spec openspec/changes/case-payment-requests/specs/object-payment-requests/spec.md (REQ-SOPR-004)
 */
class PaymentRequestActionController extends Controller {
	/**
	 * The schema holding payment requests.
	 *
	 * @var string
	 */
	private const SCHEMA = 'PaymentRequest';

	/**
	 * Constructor.
	 *
	 * @param string $appName The app id.
	 * @param IRequest $request The request.
	 * @param ObjectServiceInterface $objectService OpenRegister's object service.
	 * @param PaymentActionAuthorizerInterface $authorizer The payment action matrix.
	 * @param IMailer $mailer Nextcloud's mailer.
	 * @param IAppConfig $appConfig App config, for the register slug.
	 * @param LoggerInterface $logger Logger.
	 * @param FeeScheduleServiceInterface $feeSchedules The published fees.
	 * @param PaymentRequestLeafProviderInterface $leaf The leaf that appends the request.
	 * @param PaymentSettlementServiceInterface $settlements Money that arrived another way.
	 *
	 * @return void
	 */
	public function __construct(
		string $appName,
		IRequest $request,
		private readonly ObjectServiceInterface $objectService,
		private readonly PaymentActionAuthorizerInterface $authorizer,
		private readonly IMailer $mailer,
		private readonly IAppConfig $appConfig,
		private readonly LoggerInterface $logger,
		private readonly FeeScheduleServiceInterface $feeSchedules,
		private readonly PaymentRequestLeafProviderInterface $leaf,
		private readonly PaymentSettlementServiceInterface $settlements,
	) {
		parent::__construct(appName: $appName, request: $request);
	}//end __construct()

	/**
	 * Mail the payment link to the debtor and record when it was sent.
	 *
	 * @param string $id The payment request id.
	 *
	 * @return JSONResponse The outcome.
	 *
	 * @spec openspec/changes/case-payment-requests/specs/object-payment-requests/spec.md (REQ-SOPR-004)
	 */
	#[NoAdminRequired]
	public function send(string $id): JSONResponse {
		if ($this->authorizer->may(PaymentActionAuthorizerInterface::ACTION_ADMINISTER) === false) {
			return new JSONResponse(['error' => 'Sending a payment link needs the payment.administer action.'], Http::STATUS_FORBIDDEN);
		}

		$request = $this->loadRequest(id: $id);
		if ($request === null) {
			return new JSONResponse(['error' => 'No payment request with that id.'], Http::STATUS_NOT_FOUND);
		}

		$refusal = $this->sendRefusal(request: $request) ?? $this->mailLink(request: $request);
		if ($refusal !== null) {
			return $refusal;
		}

		$request['linkSentAt'] = gmdate('Y-m-d\TH:i:s\Z');
		$this->saveRequest(request: $request);

		return new JSONResponse(['sent' => true, 'linkSentAt' => $request['linkSentAt']]);
	}//end send()

	/**
	 * Refuse to send a link for a request without a debtor email or payment link.
	 *
	 * @param array<string, mixed> $request The payment request.
	 *
	 * @return JSONResponse|null The refusal, or null when the link can be sent.
	 */
	private function sendRefusal(array $request): JSONResponse|null {
		$email = (string)($request['debtor']['email'] ?? '');
		if ($email === '') {
			return new JSONResponse(['error' => 'This request has no debtor email to send the link to.'], Http::STATUS_BAD_REQUEST);
		}

		$link = (string)($request['paymentLink'] ?? '');
		if ($link === '') {
			return new JSONResponse(['error' => 'This request has no payment link; only a pending request carries one.'], Http::STATUS_BAD_REQUEST);
		}

		return null;
	}//end sendRefusal()

	/**
	 * Mail the payment link to the debtor.
	 *
	 * @param array<string, mixed> $request The payment request (has a debtor email and a link).
	 *
	 * @return JSONResponse|null The failure, or null when the mail was sent.
	 */
	private function mailLink(array $request): JSONResponse|null {
		$email = (string)($request['debtor']['email'] ?? '');
		try {
			$message = $this->mailer->createMessage();
			$message->setTo([$email]);
			$message->setSubject('Your payment request');
			$message->setPlainBody($this->linkMailBody(request: $request));
			$this->mailer->send($message);
		} catch (\Throwable $e) {
			$this->logger->error('Shillinq: could not send a payment link', ['exception' => $e->getMessage()]);
			return new JSONResponse(['error' => 'The payment link could not be sent.'], Http::STATUS_INTERNAL_SERVER_ERROR);
		}

		return null;
	}//end mailLink()

	/**
	 * The plain-text body of the payment-link mail.
	 *
	 * @param array<string, mixed> $request The payment request.
	 *
	 * @return string
	 */
	private function linkMailBody(array $request): string {
		return sprintf(
			"%s\n\nAmount: %s %s\nPay here: %s\n",
			(string)($request['description'] ?? 'A payment has been requested.'),
			(string)($request['currency'] ?? 'EUR'),
			number_format((float)($request['amount'] ?? 0), 2, ',', '.'),
			(string)($request['paymentLink'] ?? '')
		);
	}//end linkMailBody()

	/**
	 * Save a payment request back to shillinq's register.
	 *
	 * @param array<string, mixed> $request The payment request.
	 *
	 * @return void
	 *
	 * @throws \Exception When OpenRegister refuses the save; the caller's response is not sent.
	 */
	private function saveRequest(array $request): void {
		$this->objectService->saveObject(
			object: $request,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $this->registerSlug(), schema: self::SCHEMA))
		);
	}//end saveRequest()

	/**
	 * Record that the money arrived another way: at the counter in cash or by
	 * pin, by bank transfer, or that the fee was waived.
	 *
	 * The record is APPENDED. The provider's own state is left exactly where it
	 * was, so a capture that lands afterwards is still readable and the request
	 * reports an overpayment instead of one record quietly replacing the other
	 * and the refund never happening (REQ-FPCR-003).
	 *
	 * @param string $id The payment request id.
	 * @param string $settlementReference The evidence a bank reconciliation will match on.
	 * @param string $method How the money arrived: cash, pin, bank-transfer, waived or other.
	 * @param float $amount How much arrived; the request's own amount when zero.
	 * @param string $reason Why, which a waiver needs.
	 *
	 * @return JSONResponse The derived report, or the refusal.
	 *
	 * @spec openspec/changes/case-payment-requests/specs/object-payment-requests/spec.md (REQ-SOPR-004)
	 * @spec openspec/specs/fees-payments-and-the-contract-register/spec.md (REQ-FPCR-003)
	 * @spec openspec/changes/extracurricular-fee-to-shillinq/specs/school-contributions/spec.md (REQ-SCON-009)
	 */
	#[NoAdminRequired]
	public function settle(
		string $id,
		string $settlementReference = '',
		string $method = 'other',
		float $amount = 0.0,
		string $reason = '',
	): JSONResponse {
		if ($this->authorizer->may(PaymentActionAuthorizerInterface::ACTION_ADMINISTER) === false) {
			return new JSONResponse(['error' => 'Settling a payment request needs the payment.administer action.'], Http::STATUS_FORBIDDEN);
		}

		$request = $this->loadRequest(id: $id);
		if ($request === null) {
			return new JSONResponse(['error' => 'No payment request with that id.'], Http::STATUS_NOT_FOUND);
		}

		// Omitting the amount means "the whole of what this request asks for".
		// When the request's own amount cannot be read, there is no whole to
		// settle, and the old cast turned that into a counter payment of 0.00
		// signed by a named clerk: a record saying money arrived for nothing.
		$ownAmount = $this->settlements->amountOf(request: $request);
		if ($this->cannotFallBack(amount: $amount, ownAmount: $ownAmount) === true) {
			return $this->noReadableAmount();
		}

		$settlementAmount = $this->settlementAmount(amount: $amount, ownAmount: $ownAmount);
		$input = ['method' => $method, 'amount' => $settlementAmount, 'reference' => $settlementReference, 'reason' => $reason];
		$settlement = $this->buildSettlement(input: $input);
		if ($settlement instanceof JSONResponse) {
			return $settlement;
		}

		return $this->recordSettlement(request: $request, settlement: $settlement);
	}//end settle()

	/**
	 * Whether the amount is omitted while the request's own amount cannot be read.
	 *
	 * @param float      $amount    The amount given; zero when omitted.
	 * @param float|null $ownAmount The request's own amount.
	 *
	 * @return bool
	 */
	private function cannotFallBack(float $amount, float|null $ownAmount): bool {
		return ($amount <= 0.0 && $ownAmount === null);
	}//end cannotFallBack()

	/**
	 * The refusal for a settlement that cannot fall back to the request's amount.
	 *
	 * @return JSONResponse
	 */
	private function noReadableAmount(): JSONResponse {
		return new JSONResponse(
			[
				'error' => 'This payment request carries no amount that can be read, so a settlement '
					.'cannot fall back to it. Record the amount that actually arrived.',
			],
			Http::STATUS_BAD_REQUEST
		);
	}//end noReadableAmount()

	/**
	 * The amount a settlement records: the given amount, else the request's own.
	 *
	 * @param float      $amount    The amount given; zero when omitted.
	 * @param float|null $ownAmount The request's own amount.
	 *
	 * @return float|null
	 */
	private function settlementAmount(float $amount, float|null $ownAmount): float|null {
		$settlementAmount = $ownAmount;
		if ($amount > 0.0) {
			$settlementAmount = $amount;
		}

		return $settlementAmount;
	}//end settlementAmount()

	/**
	 * Build the settlement record, the refusal when its input is invalid, or a logged 500.
	 *
	 * @param array<string, mixed> $input The settlement's method, amount, reference and reason.
	 *
	 * @return array<string, mixed>|JSONResponse
	 */
	private function buildSettlement(array $input): array|JSONResponse {
		try {
			$settlement = $this->settlements->build(
				input: $input,
				actor: $this->authorizer->callerId(),
			);
		} catch (PaymentSettlementRefusedException $refusal) {
			// Only the service's own refusals, worded for the caller, reach the response (REQ-003).
			return new JSONResponse(['message' => $refusal->getMessage(), 'error' => $refusal->slug], Http::STATUS_BAD_REQUEST);
		} catch (\Throwable $e) {
			$this->logger->error('PaymentRequestActionController: building the settlement failed', ['exception' => $e->getMessage()]);
			return new JSONResponse(['error' => 'The settlement could not be recorded.'], Http::STATUS_INTERNAL_SERVER_ERROR);
		}

		return $settlement;
	}//end buildSettlement()

	/**
	 * Append the settlement to the request, stamp it settled and save it.
	 *
	 * @param array<string, mixed> $request    The payment request.
	 * @param array<string, mixed> $settlement The settlement record.
	 *
	 * @return JSONResponse The derived report.
	 */
	private function recordSettlement(array $request, array $settlement): JSONResponse {
		$request = $this->settlements->append(request: $request, settlement: $settlement);

		// The settled edge the owning app of a contribution listens for, in the
		// same save as the settlement that completed the request (REQ-SCON-009).
		$request = $this->settlements->stampSettled(
			request: $request,
			settledAt: (string)$settlement['settledAt'],
			via: (string)$settlement['method'],
		);

		$this->saveRequest(request: $request);

		return new JSONResponse(
			['settled' => true, 'settlement' => $settlement, 'report' => $this->settlements->report($request)]
		);
	}//end recordSettlement()

	/**
	 * Load one payment request by id.
	 *
	 * @param string $id The request id.
	 *
	 * Read by uuid through the schema-scoped find(), not a findAll() filter on
	 * `id`: OpenRegister matches no row for that filter, so on a live instance
	 * every send and settle of a request the leaf had just created answered
	 * "No payment request with that id".
	 *
	 * @return array<string, mixed>|null The request, or null when there is none.
	 *
	 * @spec openspec/changes/case-payment-requests/specs/object-payment-requests/spec.md (REQ-SOPR-004)
	 */
	private function loadRequest(string $id): ?array {
		$scoped = $this->objectService
			->setRegister($this->registerSlug())
			->setSchema(self::SCHEMA);

		return ObjectIdentifier::findOne(scoped: $scoped, id: $id);
	}//end loadRequest()

	/**
	 * The register slug holding shillinq's own objects.
	 *
	 * @return string The slug.
	 */
	private function registerSlug(): string {
		$register = $this->appConfig->getValueString('shillinq', 'register', 'shillinq');
		if ($register === '') {
			// An admin who blanks the setting must not silently point every
			// read and write at the empty register. Fall back to the default.
			return 'shillinq';
		}

		return $register;
	}//end registerSlug()
	/**
	 * Raise a leges request on an object for the fee its type has published.
	 *
	 * The desk half of REQ-SOPR-008: a clerk who has just created a case at the
	 * counter sees the amount and raises the request in one action, rather than
	 * looking the tariff up in a verordening and typing it in. The amount is
	 * therefore never taken from the request body; it comes from the schedule.
	 *
	 * @param string $register The object's register slug.
	 * @param string $schema The object's schema slug.
	 * @param string $objectId The object's id.
	 * @param string $intakeChannel Where the application came in; `desk` by default.
	 *
	 * @return JSONResponse The created request, or the refusal.
	 *
	 * @spec openspec/specs/object-payment-requests/spec.md (REQ-SOPR-008)
	 */
	#[NoAdminRequired]
	public function raiseLeges(
		string $register = '',
		string $schema = '',
		string $objectId = '',
		string $intakeChannel = 'desk',
	): JSONResponse {
		if ($this->missingTarget(register: $register, schema: $schema, objectId: $objectId) === true) {
			return new JSONResponse(['error' => 'Name the register, the schema and the object to raise the fee on.'], Http::STATUS_BAD_REQUEST);
		}

		$object = $this->loadObject(register: $register, schema: $schema, objectId: $objectId);
		if ($object === null) {
			return new JSONResponse(['error' => 'No such object.'], Http::STATUS_NOT_FOUND);
		}

		$target = ['register' => $register, 'schema' => $schema, 'objectId' => $objectId, 'intakeChannel' => $intakeChannel];
		$fee    = $this->legesFee(target: $target, object: $object);
		if ($fee instanceof JSONResponse) {
			return $fee;
		}

		return $this->createLeges(target: $target, fee: $fee);
	}//end raiseLeges()

	/**
	 * Whether the register, the schema or the object id is missing.
	 *
	 * @param string $register The object's register slug.
	 * @param string $schema   The object's schema slug.
	 * @param string $objectId The object's id.
	 *
	 * @return bool
	 */
	private function missingTarget(string $register, string $schema, string $objectId): bool {
		return ($register === '' || $schema === '' || $objectId === '');
	}//end missingTarget()

	/**
	 * The fee the object's type has published, or the refusal when there is none with an amount.
	 *
	 * @param array<string, string> $target The object's address. Keys: register, schema (slugs), intakeChannel.
	 * @param array<string, mixed>  $object The object.
	 *
	 * @return array<string, mixed>|JSONResponse
	 */
	private function legesFee(array $target, array $object): array|JSONResponse {
		$fee = $this->feeSchedules->resolveForObject(
			register: $target['register'],
			schema: $target['schema'],
			object: $object,
			context: ['intakeChannel' => $target['intakeChannel']],
		);

		if ($fee === null) {
			return new JSONResponse(['error' => 'This type has no published fee, so there is nothing to raise.'], Http::STATUS_NOT_FOUND);
		}

		$amount = ($fee['amount'] ?? null);
		if (is_numeric($amount) === false || (float)$amount <= 0.0) {
			return new JSONResponse(
				['error' => 'A fee is published for this type but no amount can be read for it.'],
				Http::STATUS_CONFLICT
			);
		}

		return $fee;
	}//end legesFee()

	/**
	 * Create the leges request for the published fee.
	 *
	 * @param array<string, string> $target The object's address. Keys: register, schema (slugs), objectId.
	 * @param array<string, mixed>  $fee    The published fee (has a positive amount).
	 *
	 * @return JSONResponse The created request, or the refusal.
	 */
	private function createLeges(array $target, array $fee): JSONResponse {
		$register = $target['register'];
		$schema   = $target['schema'];
		$objectId = $target['objectId'];
		$amount   = ($fee['amount'] ?? null);
		try {
			$created = $this->leaf->create(ref: new ObjectRef(register: $register, schema: $schema, id: $objectId), payload: [
					'requestType' => 'leges',
					'amount' => (float)$amount,
					'currency' => (string)($fee['currency'] ?? 'EUR'),
					'description' => $this->describeFee(fee: $fee),
					'legalBasis' => ($fee['legalBasis'] ?? null),
				]);
		} catch (\Throwable $e) {
			return $this->legesFailure(failure: $e);
		}

		return new JSONResponse(['request' => $created, 'fee' => $fee]);
	}//end createLeges()

	/**
	 * The answer to a leges request that could not be created: logged, with a fixed sentence and slug.
	 *
	 * The exception text can name storage internals, so it is logged and never answered (REQ-003).
	 *
	 * @param \Throwable $failure The failure.
	 *
	 * @return JSONResponse The fixed answer, with the status createFailureStatus() picks.
	 */
	private function legesFailure(\Throwable $failure): JSONResponse {
		$this->logger->error('PaymentRequestActionController: creating the leges request failed', ['exception' => $failure]);
		return new JSONResponse(
			['message' => 'The leges request could not be created.', 'error' => 'leges-create-failed'],
			$this->createFailureStatus(e: $failure)
		);
	}//end legesFailure()

	/**
	 * The status for a failed create: 403 when the leaf refused it, else 409.
	 *
	 * @param \Throwable $e The failure.
	 *
	 * @return int
	 */
	private function createFailureStatus(\Throwable $e): int {
		$status = Http::STATUS_CONFLICT;
		if (str_contains($e->getMessage(), '403') === true) {
			$status = Http::STATUS_FORBIDDEN;
		}

		return $status;
	}//end createFailureStatus()

	/**
	 * Read one object of any register and schema.
	 *
	 * @param string $register The register slug.
	 * @param string $schema The schema slug.
	 * @param string $objectId The object id.
	 *
	 * Read by uuid through the schema-scoped find(), as in loadRequest(). A
	 * register or schema this instance does not have is no such object either
	 * (OpenRegister throws DoesNotExistException for it, which answered 500).
	 *
	 * @return array<string, mixed>|null The object, or null.
	 *
	 * @spec openspec/changes/case-payment-requests/specs/object-payment-requests/spec.md (REQ-SOPR-004)
	 * @spec openspec/changes/archive/2026-12-07-leges-at-intake/tasks.md#task-4.2
	 */
	private function loadObject(string $register, string $schema, string $objectId): ?array {
		$scoped = ObjectIdentifier::scopedTo(objectService: $this->objectService, register: $register, schema: $schema);
		if ($scoped === null) {
			return null;
		}

		return ObjectIdentifier::findOne(scoped: $scoped, id: $objectId);
	}//end loadObject()

	/**
	 * The sentence a citizen reads on the checkout, naming the regulation the fee
	 * is published in where the schedule says so.
	 *
	 * @param array<string, mixed> $fee The resolved schedule.
	 *
	 * @return string The description.
	 *
	 * @spec openspec/specs/object-payment-requests/spec.md (REQ-SOPR-008)
	 */
	private function describeFee(array $fee): string {
		return $this->feeSchedules->describe(schedule: $fee, typeValue: (string)($fee['typeValue'] ?? ''));
	}//end describeFee()
}//end class
