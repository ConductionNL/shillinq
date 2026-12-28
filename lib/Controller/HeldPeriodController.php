<?php

/**
 * HeldPeriodController
 *
 * `POST /api/recurring-invoice-profiles/{profileId}/held-periods/{billingPeriod}`:
 * the operator issues or skips one missed period a scheduled run held.
 *
 * @category  Controller
 * @package   OCA\Shillinq\Controller
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/shillinq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/bounded-catch-up-holds-older-periods/proposal.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\Controller;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Shillinq\Kernel\AppIdentity;
use OCA\Shillinq\Kernel\Contracts\AdministrationContextServiceInterface;
use OCA\Shillinq\Kernel\Contracts\RecurringInvoiceGeneratorInterface;
use OCA\Shillinq\Service\HeldPeriodDecision;
use OCA\Shillinq\Util\ObjectIdentifier;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Issues or skips a held period of a recurring-invoice profile.
 *
 * Authenticated (#[NoAdminRequired]) and authorised per administration: a
 * profile of another administration answers 404, as a missing one does.
 *
 * @spec openspec/specs/recurring-invoicing/spec.md#requirement-req-rin-004
 */
class HeldPeriodController extends Controller {
	/**
	 * The shape of a held period key.
	 *
	 * @var string
	 */
	private const PERIOD_PATTERN = '/^\d{4}-\d{2}$/';

	/**
	 * Constructor.
	 *
	 * @param IRequest                              $request        The request.
	 * @param RecurringInvoiceGeneratorInterface    $generator      Issues or skips the period.
	 * @param ObjectServiceInterface                $objectService  Loads the profile.
	 * @param AdministrationContextServiceInterface $administration Says which administrations the caller may use.
	 * @param LoggerInterface                       $logger         Logger; no stack traces reach the client.
	 * @param IUserSession                          $userSession    The user session.
	 */
	public function __construct(
		IRequest $request,
		private readonly RecurringInvoiceGeneratorInterface $generator,
		private readonly ObjectServiceInterface $objectService,
		private readonly AdministrationContextServiceInterface $administration,
		private readonly LoggerInterface $logger,
		private readonly IUserSession $userSession,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * Issue or skip one held period named in the body, for the detail page's form action.
	 *
	 * Body: { billingPeriod: "YYYY-MM", decision: "issue" | "skip" }
	 *
	 * @param string $profileId The profile id (path parameter).
	 *
	 * @return JSONResponse As {@see self::decide()}.
	 *
	 * @spec openspec/changes/bounded-catch-up-holds-older-periods/proposal.md
	 */
	#[NoAdminRequired]
	public function decideNamed(string $profileId): JSONResponse {
		return $this->decide(profileId: $profileId, billingPeriod: trim((string)$this->request->getParam('billingPeriod', '')));
	}//end decideNamed()

	/**
	 * Issue or skip one held period.
	 *
	 * Body: { decision: "issue" | "skip" }
	 *
	 * @param string $profileId     The profile id (path parameter).
	 * @param string $billingPeriod The held period key, YYYY-MM (path parameter).
	 *
	 * @return JSONResponse 200 with the result; 400 for a bad decision, period key or a period that is not held;
	 *                      401 anonymous; 404 for a missing or inaccessible profile; 500 otherwise.
	 *
	 * @spec openspec/changes/bounded-catch-up-holds-older-periods/proposal.md
	 */
	#[NoAdminRequired]
	public function decide(string $profileId, string $billingPeriod): JSONResponse {
		$decision = (string)$this->request->getParam('decision', '');
		$refusal = $this->requestRefusal(decision: $decision, billingPeriod: $billingPeriod);
		if ($refusal !== null) {
			return $refusal;
		}

		return $this->settle(profileId: $profileId, decision: new HeldPeriodDecision(billingPeriod: $billingPeriod, issue: $decision === 'issue'));
	}//end decide()

	/**
	 * Issue or skip the period on the profile, answering the refusal or the result.
	 *
	 * @param string             $profileId The profile id.
	 * @param HeldPeriodDecision $decision  The period and the outcome.
	 *
	 * @return JSONResponse The result, a 400 or 404, or a 500 without the failure's message.
	 */
	private function settle(string $profileId, HeldPeriodDecision $decision): JSONResponse {
		try {
			$profile = $this->heldProfile(profileId: $profileId, billingPeriod: $decision->billingPeriod);
			if ($profile instanceof JSONResponse) {
				return $profile;
			}

			return new JSONResponse($this->generator->decideHeldPeriod(profile: $profile, decision: $decision), Http::STATUS_OK);
		} catch (Throwable $e) {
			$this->logger->error('HeldPeriodController: decide failed', ['profileId' => $profileId, 'exception' => $e->getMessage()]);
			return new JSONResponse(['error' => 'Could not decide the held period'], Http::STATUS_INTERNAL_SERVER_ERROR);
		}
	}//end settle()

	/**
	 * The answer for a caller who is not signed in or sent a bad decision or period key, or null.
	 *
	 * @param string $decision      The decision from the request.
	 * @param string $billingPeriod The period key from the path.
	 *
	 * @return JSONResponse|null The refusal.
	 */
	private function requestRefusal(string $decision, string $billingPeriod): ?JSONResponse {
		if ($this->userSession->getUser() === null) {
			return new JSONResponse(['error' => 'Not logged in'], Http::STATUS_UNAUTHORIZED);
		}

		if (in_array($decision, ['issue', 'skip'], true) === false || preg_match(self::PERIOD_PATTERN, $billingPeriod) !== 1) {
			return new JSONResponse(['error' => 'Invalid decision or billing period'], Http::STATUS_BAD_REQUEST);
		}

		return null;
	}//end requestRefusal()

	/**
	 * The profile when the caller may use it and it holds the period, else the refusal to answer.
	 *
	 * @param string $profileId     The profile id.
	 * @param string $billingPeriod The held period key.
	 *
	 * @return array<string,mixed>|JSONResponse The profile, or a 404 or 400.
	 */
	private function heldProfile(string $profileId, string $billingPeriod): array|JSONResponse {
		$scoped = $this->objectService->setRegister('shillinq')->setSchema('RecurringInvoiceProfile');
		$profile = ObjectIdentifier::findOne(scoped: $scoped, id: $profileId);
		if ($profile === null || $this->administration->canAccess(administrationId: (string)($profile['administrationId'] ?? '')) === false) {
			return new JSONResponse(['error' => 'Not found'], Http::STATUS_NOT_FOUND);
		}

		if (in_array($billingPeriod, array_column((array)($profile['heldPeriods'] ?? []), 'billingPeriod'), true) === false) {
			return new JSONResponse(['error' => 'Period ' . $billingPeriod . ' is not held on this profile'], Http::STATUS_BAD_REQUEST);
		}

		return $profile;
	}//end heldProfile()
}//end class
