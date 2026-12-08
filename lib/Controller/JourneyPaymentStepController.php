<?php

/**
 * Journey Payment Step Controller
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The route behind shillinq's renderer of a `payment` journey step (ADR-085
 * Decision 8). The renderer names the object an earlier step wrote; this
 * reads it as the caller, resolves the published fee for its type, raises
 * one leges request (or reuses the one a resumed run already raised) and
 * answers the step's outcome in the journey's vocabulary.
 *
 * WHO MAY CALL IT
 * ---------------
 * A signed-in user who can read the subject. The object is read through
 * OpenRegister as the caller, so a caller who may not read it gets the same
 * 404 as for an object that does not exist, and nothing is raised. The
 * amount never comes from the body: it is the schedule an administrator
 * published. An anonymous applicant is not served here; that would need the
 * portal's own subject assertion, which belongs with portaliq mounting the
 * journey (portaliq#617).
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
 * @spec openspec/changes/archive/2026-12-07-leges-at-intake/tasks.md#task-2.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Controller;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Shillinq\Service\LegesIntakeStepService;
use OCA\Shillinq\Util\ObjectIdentifier;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use Psr\Log\LoggerInterface;

/**
 * Answers the `payment` step of an intake journey for provider `shillinq`.
 *
 * @spec openspec/changes/archive/2026-12-07-leges-at-intake/tasks.md#task-2.2
 */
class JourneyPaymentStepController extends Controller {
	/**
	 * Constructor.
	 *
	 * @param string                 $appName       The app id.
	 * @param IRequest               $request       The request.
	 * @param LegesIntakeStepService $step          The step decision.
	 * @param ObjectServiceInterface $objectService OpenRegister's object service, read as the caller.
	 * @param LoggerInterface        $logger        For a failed raise.
	 *
	 * @return void
	 */
	public function __construct(
		string $appName,
		IRequest $request,
		private readonly LegesIntakeStepService $step,
		private readonly ObjectServiceInterface $objectService,
		private readonly LoggerInterface $logger,
	) {
		parent::__construct(appName: $appName, request: $request);
	}//end __construct()

	/**
	 * Decide the payment step for the object an earlier step wrote.
	 *
	 * @param string $register      The subject's register slug.
	 * @param string $schema        The subject's schema slug.
	 * @param string $objectId      The subject's id.
	 * @param string $intakeChannel Where the application came in; `portal` by default.
	 *
	 * @return JSONResponse The outcome, or the refusal.
	 *
	 * @spec openspec/changes/archive/2026-12-07-leges-at-intake/tasks.md#task-2.2
	 */
	#[NoAdminRequired]
	public function evaluate(
		string $register = '',
		string $schema = '',
		string $objectId = '',
		string $intakeChannel = 'portal',
	): JSONResponse {
		if ($register === '' || $schema === '' || $objectId === '') {
			return new JSONResponse(['error' => 'Name the register, the schema and the object the fee is for.'], Http::STATUS_BAD_REQUEST);
		}

		// The per-object guard: read as the caller. No read, no fee.
		$object = $this->readAsCaller(register: $register, schema: $schema, objectId: $objectId);
		if ($object === null) {
			return new JSONResponse(['error' => 'No such object.'], Http::STATUS_NOT_FOUND);
		}

		try {
			$decision = $this->step->evaluateForObject(
				subject: ['register' => $register, 'schema' => $schema, 'id' => $objectId],
				object: $object,
				intakeChannel: $intakeChannel,
			);
		} catch (\Throwable $e) {
			$this->logger->warning('[shillinq] the journey payment step could not be decided', ['exception' => $e]);
			return new JSONResponse(['error' => 'The fee could not be raised. Try again later.'], Http::STATUS_CONFLICT);
		}

		return new JSONResponse(self::answer(decision: $decision));
	}//end evaluate()

	/**
	 * The step's answer: the outcome and request id the journey records, and
	 * what the renderer shows. Only the fields a renderer needs leave the
	 * server; the schedule's internals do not.
	 *
	 * @param array<string, mixed> $decision The service's decision.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/archive/2026-12-07-leges-at-intake/tasks.md#task-2.2
	 */
	public static function answer(array $decision): array {
		$request = null;
		if (is_array($decision['request'] ?? null) === true) {
			$request = $decision['request'];
		}

		$fee = null;
		if (is_array($decision['fee'] ?? null) === true) {
			$fee = $decision['fee'];
		}

		$answer = [
			'outcome' => (string)($decision['outcome'] ?? ''),
			'requestId' => null,
			'reason' => (string)($decision['reason'] ?? ''),
			'request' => null,
			'payAtIntake' => null,
		];

		if ($fee !== null) {
			$answer['payAtIntake'] = (string)($fee['payAtIntake'] ?? 'required');
		}

		if ($request !== null) {
			$answer['requestId'] = (string)($request['id'] ?? '');
			$answer['request']   = [
				'id' => (string)($request['id'] ?? ''),
				'amount' => (float)($request['amount'] ?? 0),
				'currency' => (string)($request['currency'] ?? 'EUR'),
				'description' => (string)($request['description'] ?? ''),
				'state' => (string)($request['state'] ?? 'pending'),
			];
		}

		return $answer;
	}//end answer()

	/**
	 * Read the subject through OpenRegister as the caller.
	 *
	 * @param string $register The register slug.
	 * @param string $schema   The schema slug.
	 * @param string $objectId The object id.
	 *
	 * @return array<string, mixed>|null The object, or null when absent or not readable.
	 */
	private function readAsCaller(string $register, string $schema, string $objectId): ?array {
		try {
			$scoped = ObjectIdentifier::scopedTo(objectService: $this->objectService, register: $register, schema: $schema);
			if ($scoped === null) {
				return null;
			}

			return ObjectIdentifier::findOne(scoped: $scoped, id: $objectId);
		} catch (\Throwable $e) {
			// A register or schema this instance does not have, or a read the
			// caller may not make: both are no such object to this caller.
			return null;
		}
	}//end readAsCaller()
}//end class
