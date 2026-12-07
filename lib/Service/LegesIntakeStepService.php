<?php

/**
 * Leges Intake Step Service
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The `payment` step of a portaliq intake journey (ADR-085), on shillinq's
 * side. After the journey writes the object, this decides three things: is
 * there a fee for this type on this day, does a request already stand on the
 * object, and may the journey finish before the money arrives.
 *
 * WHO CALLS THIS
 * --------------
 * `POST /api/journey/payment-step` (JourneyPaymentStepController) calls
 * `evaluateForObject()`; shillinq's renderer of the `payment` journey step
 * (ADR-085 Decision 8, `src/journey/`) calls that route. A journey that mounts
 * the step is still portaliq's open work (portaliq#617): until a host mounts
 * `CnJourney` with a `payment` step for provider `shillinq`, nobody reaches
 * the route. See `openspec/changes/leges-at-intake/tasks.md` task 2.2.
 *
 * WHY THE STEP DOES NOT GO THROUGH THE LEAF'S ACTION GATE
 * ------------------------------------------------------
 * `shillinq-payment-requests` refuses a caller without `payment.request`,
 * because that endpoint lets a caller demand an arbitrary amount from an
 * arbitrary object. This step demands nothing of its own: the amount, the
 * currency and the account all come from the fee schedule an administrator
 * published, and the subject is the object the journey just wrote. A citizen
 * completing their own application is exactly the caller that must be able to
 * reach it, and gating it on a finance group would make the step unreachable
 * for everyone it exists for. The gate that matters here is the schedule.
 *
 * A resumed run reuses its request rather than raising a second one. Without
 * that, a citizen who closed the tab and came back would owe the fee twice,
 * and the uniqueness invariant would refuse the second one anyway, turning a
 * resumption into an error.
 *
 * @category Service
 * @package  OCA\Shillinq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/leges-at-intake/specs/object-payment-requests/spec.md (REQ-SOPR-007)
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCP\IAppConfig;

/**
 * Resolves the fee, raises the request and gates the journey step.
 *
 * @spec openspec/changes/leges-at-intake/specs/object-payment-requests/spec.md (REQ-SOPR-007)
 */
final class LegesIntakeStepService {
	/**
	 * The step completes: this type carries no fee.
	 *
	 * @var string
	 */
	public const OUTCOME_NO_FEE = 'noFee';

	/**
	 * The step completes with a request standing, paid or not.
	 *
	 * @var string
	 */
	public const OUTCOME_COMPLETE = 'complete';

	/**
	 * The step waits: the fee is required and the payment is not authorized yet.
	 *
	 * @var string
	 */
	public const OUTCOME_BLOCKED = 'blocked';

	/**
	 * The step cannot decide: a schedule exists but carries no usable amount.
	 *
	 * @var string
	 */
	public const OUTCOME_UNPRICED = 'unpriced';

	/**
	 * The states in which a payment counts as made for the purpose of the gate.
	 *
	 * `authorized` is enough on purpose: the money is reserved at the gateway and
	 * capture follows asynchronously, so waiting for `captured` would hold a
	 * citizen on a checkout page for a settlement that has nothing to do with
	 * them.
	 *
	 * @var array<int, string>
	 */
	public const SATISFIED_STATES = ['authorized', 'captured'];

	/**
	 * The schema holding payment requests.
	 *
	 * @var string
	 */
	private const SCHEMA_REQUEST = 'PaymentRequest';

	/**
	 * OpenRegister flags for the decision in progress; empty acts as the caller.
	 *
	 * @var array<string, bool>
	 */
	private array $readScope = [];

	/**
	 * Constructor.
	 *
	 * @param FeeScheduleService $feeSchedules The published fees.
	 * @param ObjectPaymentRequestValidator $validator The request shape and the uniqueness invariant.
	 * @param ObjectServiceInterface $objectService OpenRegister's object service.
	 * @param IAppConfig $appConfig App config, for the register slug.
	 * @param PaymentRequestPortalScope $portalScope Gives a request without an invoice its portal scope.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly FeeScheduleService $feeSchedules,
		private readonly ObjectPaymentRequestValidator $validator,
		private readonly ObjectServiceInterface $objectService,
		private readonly IAppConfig $appConfig,
		private readonly PaymentRequestPortalScope $portalScope = new PaymentRequestPortalScope(),
	) {
	}//end __construct()

	/**
	 * Decide the step for one object the journey has just written.
	 *
	 * @param array<string, mixed> $context The step context: the fee tuple parts plus objectId, subjectType, intakeChannel, onDate and debtor.
	 *
	 * @return array{outcome: string, request: ?array<string, mixed>, fee: ?array<string, mixed>, reason: string} The decision.
	 *
	 * @spec openspec/changes/leges-at-intake/specs/object-payment-requests/spec.md (REQ-SOPR-007)
	 */
	public function evaluate(array $context): array {
		$schedule = $this->feeSchedules->resolve(
			tuple: $context,
			intakeChannel: (string)($context['intakeChannel'] ?? ''),
			onDate: (string)($context['onDate'] ?? ''),
		);

		return $this->decide(context: $context, schedule: $schedule);
	}//end evaluate()

	/**
	 * Decide the step for an object the journey has just written, read whole.
	 *
	 * The journey's `payment` step names its subject by register, schema and id
	 * (ADR-085 Decision 8); it does not know which property carries the type or
	 * which fee tuple applies. The fee schedules do, so the schedule is resolved
	 * from the object the way the desk's "Raise leges request" resolves it, and
	 * the rest of the decision is the one `evaluate()` makes.
	 *
	 * @param array{register: string, schema: string, id: string} $subject       The subject's register slug, schema slug and id.
	 * @param array<string, mixed>                                 $object        The subject as read by the caller.
	 * @param string                                               $intakeChannel Where the application came in; `portal` for a journey.
	 * @param array<string, bool>                                  $readScope     OpenRegister flags (`_rbac`, `_multitenancy`)
	 *                                                                            for the portal's verified forward; empty acts as the caller.
	 *
	 * @return array{outcome: string, request: ?array<string, mixed>, fee: ?array<string, mixed>, reason: string} The decision.
	 *
	 * @spec openspec/changes/leges-at-intake/tasks.md#task-2.2
	 */
	public function evaluateForObject(array $subject, array $object, string $intakeChannel = 'portal', array $readScope = []): array {
		$previous        = $this->readScope;
		$this->readScope = $readScope;
		try {
			return $this->decideForObject(subject: $subject, object: $object, intakeChannel: $intakeChannel);
		} finally {
			$this->readScope = $previous;
		}
	}//end evaluateForObject()

	/**
	 * The decision for an object, under the read scope set by evaluateForObject().
	 *
	 * @param array{register: string, schema: string, id: string} $subject       The subject.
	 * @param array<string, mixed>                                 $object        The subject as read.
	 * @param string                                               $intakeChannel Where the application came in.
	 *
	 * @return array{outcome: string, request: ?array<string, mixed>, fee: ?array<string, mixed>, reason: string} The decision.
	 */
	private function decideForObject(array $subject, array $object, string $intakeChannel): array {
		$register = (string)($subject['register'] ?? '');
		$schema   = (string)($subject['schema'] ?? '');
		$objectId = (string)($subject['id'] ?? '');

		$schedule = $this->feeSchedules->resolveForObject(
			register: $register,
			schema: $schema,
			object: $object,
			intakeChannel: $intakeChannel,
			readScope: $this->readScope,
		);

		$context = [
			'register' => $register,
			'schema' => $schema,
			'objectId' => $objectId,
			'subjectType' => $schema,
			'intakeChannel' => $intakeChannel,
			'typeValue' => (string)($schedule['typeValue'] ?? ''),
		];
		if (is_array($object['debtor'] ?? null) === true) {
			// The applicant's customer, when the object names one, scopes the
			// request to their portal (REQ-SPPI-008).
			$context['debtor'] = $object['debtor'];
		}

		if (is_string($object['portalSubject'] ?? null) === true && trim($object['portalSubject']) !== '') {
			// The resident or business who applied through the portal: their
			// portal lists and pays the request by it, as it lists the case.
			$context['portalSubject'] = trim($object['portalSubject']);
		}

		return $this->decide(context: $context, schedule: $schedule);
	}//end decideForObject()

	/**
	 * The decision for a resolved schedule (or none): no fee, the standing
	 * request, unpriced, or a newly raised request, each through the gate.
	 *
	 * @param array<string, mixed>      $context  The step context.
	 * @param array<string, mixed>|null $schedule The resolved schedule, or null.
	 *
	 * @return array{outcome: string, request: ?array<string, mixed>, fee: ?array<string, mixed>, reason: string} The decision.
	 *
	 * @spec openspec/changes/leges-at-intake/specs/object-payment-requests/spec.md (REQ-SOPR-007)
	 */
	private function decide(array $context, ?array $schedule): array {
		if ($schedule === null) {
			return [
				'outcome' => self::OUTCOME_NO_FEE,
				'request' => null,
				'fee' => null,
				'reason' => 'This type carries no published fee, so there is nothing to pay.',
			];
		}

		$existing = $this->existingLegesRequest(context: $context);
		if ($existing !== null) {
			// A resumed run. The request that already stands IS the answer; a
			// second one would be both a double charge and a refusal.
			return $this->gate(schedule: $schedule, request: $existing);
		}

		$amount = ($schedule['amount'] ?? null);
		if (is_numeric($amount) === false || (float)$amount <= 0.0) {
			return [
				'outcome' => self::OUTCOME_UNPRICED,
				'request' => null,
				'fee' => $schedule,
				'reason' => 'A fee is published for this type but no amount can be read for it, so nothing is charged.',
			];
		}

		$request = $this->raise(context: $context, schedule: $schedule);

		return $this->gate(schedule: $schedule, request: $request);
	}//end decide()

	/**
	 * Apply `payAtIntake` to a request that stands.
	 *
	 * @param array<string, mixed> $schedule The resolved schedule.
	 * @param array<string, mixed> $request The request standing on the object.
	 *
	 * @return array{outcome: string, request: array<string, mixed>, fee: array<string, mixed>, reason: string} The decision.
	 *
	 * @spec openspec/changes/leges-at-intake/specs/object-payment-requests/spec.md (REQ-SOPR-007)
	 */
	private function gate(array $schedule, array $request): array {
		$payAtIntake = (string)($schedule['payAtIntake'] ?? 'required');
		$state = (string)($request['state'] ?? 'pending');

		if ($payAtIntake === 'required' && in_array($state, self::SATISFIED_STATES, true) === false) {
			return [
				'outcome' => self::OUTCOME_BLOCKED,
				'request' => $request,
				'fee' => $schedule,
				'reason' => 'This application is only complete once the fee has been paid.',
			];
		}

		$reason = 'The application is complete; the payment link travels with the receipt.';
		if ($payAtIntake === 'required') {
			$reason = 'The fee has been paid.';
		}

		return [
			'outcome' => self::OUTCOME_COMPLETE,
			'request' => $request,
			'fee' => $schedule,
			'reason' => $reason,
		];
	}//end gate()

	/**
	 * Append one pending leges request for the published fee.
	 *
	 * @param array<string, mixed> $context The step context.
	 * @param array<string, mixed> $schedule The resolved schedule.
	 *
	 * @return array<string, mixed> The request as written.
	 */
	private function raise(array $context, array $schedule): array {
		$request = [
			'subjectKind' => 'object',
			'subject' => [
				'type' => (string)($context['subjectType'] ?? 'object'),
				'register' => (string)($context['register'] ?? ''),
				'schema' => (string)($context['schema'] ?? ''),
				'id' => (string)($context['objectId'] ?? ''),
			],
			'requestType' => 'leges',
			'amount' => (float)$schedule['amount'],
			'currency' => (string)($schedule['currency'] ?? 'EUR'),
			'description' => $this->describe(context: $context, schedule: $schedule),
			'state' => 'pending',
			'paymentGateway' => 'mollie',
		];

		$request = self::withScheduleFields(request: $request, schedule: $schedule);

		if (isset($context['debtor']) === true && is_array($context['debtor']) === true) {
			$request['debtor'] = $context['debtor'];
		}

		if (isset($context['portalSubject']) === true && is_string($context['portalSubject']) === true) {
			$request['portalSubject'] = $context['portalSubject'];
		}

		// The customer portal lists a request without an invoice by its
		// debtor's customer (REQ-SPPI-008).
		$request = $this->portalScope->stamp(request: $request);

		$this->validator->validate(request: $request, existing: []);

		return $this->saveRequest(request: $request);
	}//end raise()

	/**
	 * Carry the schedule's legal basis and revenue account onto the request when it has them.
	 *
	 * @param array<string, mixed> $request  The leges request.
	 * @param array<string, mixed> $schedule The fee schedule entry.
	 *
	 * @return array<string, mixed>
	 */
	private static function withScheduleFields(array $request, array $schedule): array {
		if (isset($schedule['legalBasis']) === true && is_array($schedule['legalBasis']) === true) {
			// The article the amount rests on travels with the request, so a
			// citizen asked for money can see what it rests on and so can anyone
			// checking the books later (REQ-FPCR-001).
			$request['legalBasis'] = $schedule['legalBasis'];
		}

		if ((string)($schedule['revenueAccount'] ?? '') !== '') {
			$request['revenueAccount'] = (string)$schedule['revenueAccount'];
		}

		return $request;
	}//end withScheduleFields()

	/**
	 * Save the request and return it as an array carrying its id.
	 *
	 * @param array<string, mixed> $request The validated leges request.
	 *
	 * @return array<string, mixed>
	 */
	private function saveRequest(array $request): array {
		$saved = $this->objectService->saveObject(
			object: $request,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $this->registerSlug(), schema: self::SCHEMA_REQUEST)),
			_rbac: ($this->readScope['_rbac'] ?? true),
			_multitenancy: ($this->readScope['_multitenancy'] ?? true)
		);

		$written = $saved->getObject();
		if ($saved->getUuid() !== null) {
			$written['id'] = $saved->getUuid();
		}

		return $written;
	}//end saveRequest()

	/**
	 * The pending leges request already standing on this object, if any.
	 *
	 * @param array<string, mixed> $context The step context.
	 *
	 * @return array<string, mixed>|null The request, or null.
	 */
	private function existingLegesRequest(array $context): ?array {
		$rows = $this->objectService
			->setRegister($this->registerSlug())
			->setSchema(self::SCHEMA_REQUEST)
			->findAll(['filters' => ['requestType' => 'leges'], 'limit' => 200], ...$this->readScope);

		$key = $this->validator->subjectKey(
			[
				'register' => (string)($context['register'] ?? ''),
				'schema' => (string)($context['schema'] ?? ''),
				'id' => (string)($context['objectId'] ?? ''),
			]
		);

		foreach ($rows as $row) {
			$row = self::rowArray(row: $row);
			if ($this->isOpenLegesRequestFor(row: $row, key: $key) === true) {
				return $row;
			}
		}

		return null;
	}//end existingLegesRequest()

	/**
	 * A found row as an array with its id: OpenRegister's findAll answers
	 * ObjectEntity rows, which an array check alone never matched, so every
	 * re-asked step raised a second leges request.
	 *
	 * @param mixed $row The row.
	 *
	 * @return mixed The row as an array, or as given when it is neither.
	 *
	 * @spec openspec/changes/leges-at-intake/tasks.md#task-2.2
	 */
	private static function rowArray(mixed $row): mixed {
		if (is_object($row) === true && method_exists($row, 'jsonSerialize') === true) {
			$row = $row->jsonSerialize();
		}

		if (is_array($row) === true && isset($row['id']) === false && is_array($row['@self'] ?? null) === true && isset($row['@self']['id']) === true) {
			$row['id'] = $row['@self']['id'];
		}

		return $row;
	}//end rowArray()

	/**
	 * Whether a row is a leges request on the subject that has not failed, expired or been voided.
	 *
	 * @param mixed  $row The PaymentRequest row.
	 * @param string $key The subject key of the case.
	 *
	 * @return bool
	 */
	private function isOpenLegesRequestFor(mixed $row, string $key): bool {
		if (is_array($row) === false || is_array($row['subject'] ?? null) === false) {
			return false;
		}

		if ((string)($row['requestType'] ?? '') !== 'leges') {
			return false;
		}

		if ($this->validator->subjectKey((array)$row['subject']) !== $key) {
			return false;
		}

		return in_array((string)($row['state'] ?? ''), ['failed', 'expired', 'voided'], true) === false;
	}//end isOpenLegesRequestFor()

	/**
	 * The plain-language reason shown on the checkout and repeated on the
	 * receipt, naming the regulation the fee comes from where the schedule says
	 * so. A citizen who is asked for money is owed the sentence that says why.
	 *
	 * @param array<string, mixed> $context The step context.
	 * @param array<string, mixed> $schedule The resolved schedule.
	 *
	 * @return string The description.
	 *
	 * @spec openspec/changes/leges-at-intake/specs/object-payment-requests/spec.md (REQ-SOPR-008)
	 */
	private function describe(array $context, array $schedule): string {
		return $this->feeSchedules->describe(schedule: $schedule, typeValue: (string)($context['typeValue'] ?? ''));
	}//end describe()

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
}//end class
