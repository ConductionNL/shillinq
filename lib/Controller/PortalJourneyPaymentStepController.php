<?php

/**
 * The leges payment step of a portal journey, forwarded by portaliq.
 *
 * Portaliq's site renders a journey's `payment` step (ADR-085 Decision 8) and
 * asks its own row-action forward for the fee on the object an earlier step
 * wrote (portaliq change leges-step-in-the-portal-journey, decision 7 Dec
 * 2026 option (b)). Portaliq proves the row under the resident's collection
 * scope and forwards server to server with a signed `X-Portal-Subject`
 * assertion; there is no Nextcloud user. This endpoint verifies the
 * assertion, checks the audience, reads the subject without a user, checks
 * once more that the subject is the resident's own, and answers what
 * `JourneyPaymentStepController::evaluate` answers.
 *
 * @category Controller
 * @package  OCA\Shillinq\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-07-leges-at-intake/tasks.md#task-2.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Controller;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Shillinq\Kernel\AppIdentity;
use OCA\Shillinq\Kernel\Contracts\PortalAssertionVerifierInterface;
use OCA\Shillinq\Service\LegesIntakeStepService;
use OCA\Shillinq\Util\ObjectIdentifier;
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
 * Answers a portal journey's leges payment step for the resident's own subject.
 *
 * @spec openspec/changes/archive/2026-12-07-leges-at-intake/tasks.md#task-2.2
 */
class PortalJourneyPaymentStepController extends Controller {
	/**
	 * The audiences whose journeys may carry a leges step: residents and businesses.
	 *
	 * @var array<int, string>
	 */
	public const AUDIENCES = ['citizen', 'business'];

	/**
	 * The subjects a journey's payment step may name, by register and schema,
	 * each with the property that holds its portal subject. The same pairs are
	 * the collections the `journeyPaymentStep` action attaches to.
	 *
	 * @var array<string, array<string, string>>
	 */
	public const SUBJECTS = [
		'dossiq' => ['case' => 'portalSubject'],
	];

	/**
	 * The body field portaliq stamps with the proven row id.
	 *
	 * @var string
	 */
	public const ROW_FIELD = 'objectId';

	/**
	 * Read and write without a Nextcloud user: the assertion is the credential.
	 *
	 * @var array<string, bool>
	 */
	private const SYSTEM_SCOPE = ['_rbac' => false, '_multitenancy' => false];

	/**
	 * Constructor.
	 *
	 * @param IRequest                         $request       The request.
	 * @param PortalAssertionVerifierInterface $verifier      Verifies portaliq's signed assertion.
	 * @param LegesIntakeStepService           $step          Decides the step.
	 * @param ObjectServiceInterface           $objectService OpenRegister's object service.
	 * @param LoggerInterface                  $logger        Logger.
	 *
	 * @return void
	 */
	public function __construct(
		IRequest $request,
		private readonly PortalAssertionVerifierInterface $verifier,
		private readonly LegesIntakeStepService $step,
		private readonly ObjectServiceInterface $objectService,
		private readonly LoggerInterface $logger,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * Decide the payment step for the subject portaliq proved is the resident's.
	 *
	 * 401 without a valid assertion, 403 for another audience, 404 for a
	 * subject this step does not price or that is not the resident's, 409 when
	 * the fee could not be raised. Every refusal comes before a write.
	 *
	 * @param string $register The subject's register slug.
	 * @param string $schema   The subject's schema slug.
	 *
	 * @return JSONResponse
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) JourneyPaymentStepController::answer is the one shape both routes answer
	 *
	 * @spec openspec/changes/archive/2026-12-07-leges-at-intake/tasks.md#task-2.2
	 */
	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 30, period: 60)]
	public function evaluate(string $register = '', string $schema = ''): JSONResponse {
		$claims = $this->verifier->verify((string)$this->request->getHeader(PortalAssertionVerifierInterface::HEADER));
		if ($claims === null) {
			return new JSONResponse(['error' => 'unauthorized'], Http::STATUS_UNAUTHORIZED);
		}

		if (in_array((string)($claims['audience'] ?? ''), self::AUDIENCES, true) === false) {
			return new JSONResponse(['error' => 'forbidden'], Http::STATUS_FORBIDDEN);
		}

		$object = $this->ownSubject(register: $register, schema: $schema, subjectRef: (string)($claims['sub'] ?? ''));
		if ($object === null) {
			return new JSONResponse(['error' => 'not_found'], Http::STATUS_NOT_FOUND);
		}

		try {
			$decision = $this->step->evaluateForObject(
				subject: ['register' => $register, 'schema' => $schema, 'id' => $this->rowId()],
				object: $object,
				intakeChannel: 'portal',
				readScope: self::SYSTEM_SCOPE,
			);
		} catch (Throwable $e) {
			$this->logger->warning('[shillinq] the portal journey payment step could not be decided', ['exception' => $e]);
			return new JSONResponse(['error' => 'The fee could not be raised. Try again later.'], Http::STATUS_CONFLICT);
		}

		return new JSONResponse(JourneyPaymentStepController::answer(decision: $decision));
	}//end evaluate()

	/**
	 * The subject when it is one this step prices and it is the resident's own, else null.
	 *
	 * Portaliq already read the row through the resident's collection scope;
	 * this checks the same property again, so a forward never prices another
	 * resident's object.
	 *
	 * @param string $register   The register slug.
	 * @param string $schema     The schema slug.
	 * @param string $subjectRef The asserted portal subject.
	 *
	 * @return array<string, mixed>|null
	 */
	private function ownSubject(string $register, string $schema, string $subjectRef): ?array {
		$ownerField = (self::SUBJECTS[$register][$schema] ?? '');
		$rowId      = $this->rowId();
		if (in_array('', [$ownerField, $rowId, $subjectRef], true) === true) {
			return null;
		}

		$object = ObjectIdentifier::recordWithId(candidate: $this->findScoped(register: $register, schema: $schema, rowId: $rowId));
		if ($object === null || (string)($object[$ownerField] ?? '') !== $subjectRef) {
			return null;
		}

		return $object;
	}//end ownSubject()

	/**
	 * The row as the system scope reads it, or null when it is not found or cannot be read.
	 *
	 * @param string $register The register slug.
	 * @param string $schema   The schema slug.
	 * @param string $rowId    The row id.
	 *
	 * @return mixed
	 */
	private function findScoped(string $register, string $schema, string $rowId): mixed {
		try {
			$scoped = ObjectIdentifier::scopedTo(objectService: $this->objectService, register: $register, schema: $schema);
			if ($scoped === null) {
				return null;
			}

			return ObjectIdentifier::findScopedOrNull(scoped: $scoped, id: $rowId, named: self::SYSTEM_SCOPE);
		} catch (Throwable) {
			return null;
		}
	}//end findScoped()

	/**
	 * The proven row id portaliq stamps into the body.
	 *
	 * @return string
	 */
	private function rowId(): string {
		$rowId = $this->request->getParam(self::ROW_FIELD);
		if (is_string($rowId) === false) {
			return '';
		}

		return $rowId;
	}//end rowId()
}//end class
