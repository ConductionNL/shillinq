<?php

/**
 * Ib47Controller
 *
 * Prepares the annual IB47 batch of an administration.
 *
 * @category  Controller
 * @package   OCA\Shillinq\Controller
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/shillinq
 *
 * @spec openspec/changes/archive/2026-11-24-people-ib47-statement/specs/bookkeeping-detachering-payroll-administratie/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Controller;

use OCA\Shillinq\Kernel\AppIdentity;
use OCA\Shillinq\Kernel\Contracts\AdministrationContextServiceInterface;
use OCA\Shillinq\Kernel\Contracts\Ib47BatchServiceInterface;
use OCA\Shillinq\Kernel\Exception\Ib47RefusedException;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * The Prepare action of the IB47 annual batch page.
 *
 * WHO MAY. The batch reads every payee's BSN and writes the statutory
 * records, so preparing it is the payroll officer's act: an instance
 * administrator or a member of `shillinq_payroll_officer`, the same group
 * the IB47 notifications go to. Anyone else gets 403.
 *
 * WHICH ADMINISTRATION. The caller names it, and must hold a membership of
 * it; one they do not hold answers 404, never 403, so the endpoint does not
 * confirm that an administration exists (REQ-MA-001, the same contract as
 * PeriodCloseController).
 *
 * @category Controller
 * @package  OCA\Shillinq\Controller
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/shillinq
 *
 * @spec openspec/changes/archive/2026-11-24-people-ib47-statement/specs/bookkeeping-detachering-payroll-administratie/spec.md
 */
class Ib47Controller extends Controller {

	/**
	 * The group whose members prepare the IB47 batch.
	 */
	public const PAYROLL_OFFICER_GROUP = 'shillinq_payroll_officer';

	/**
	 * Constructor.
	 *
	 * @param IRequest                              $request     The request.
	 * @param Ib47BatchServiceInterface             $batches     The IB47 batch service.
	 * @param AdministrationContextServiceInterface $context     Membership guard (REQ-MA-001).
	 * @param IUserSession                          $userSession The signed-in user.
	 * @param IGroupManager                         $groups      Group membership, for the role check.
	 */
	public function __construct(
		IRequest $request,
		private readonly Ib47BatchServiceInterface $batches,
		private readonly AdministrationContextServiceInterface $context,
		private readonly IUserSession $userSession,
		private readonly IGroupManager $groups,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * Whether a user may prepare the IB47 batch: a payroll officer, or an
	 * administrator. The endpoint is not admin-only, so it keeps
	 * #[NoAdminRequired] and checks the role here.
	 *
	 * @param string $userId The caller.
	 *
	 * @return bool True for a payroll officer or an administrator.
	 *
	 * @spec openspec/changes/archive/2026-11-24-people-ib47-statement/specs/bookkeeping-detachering-payroll-administratie/spec.md#requirement-the-annual-ib47-batch-is-prepared-from-the-payments-to-third-parties-req-dpa-021
	 */
	private function isPayrollOfficer(string $userId): bool {
		return $this->groups->isInGroup($userId, self::PAYROLL_OFFICER_GROUP) === true
			|| $this->groups->isAdmin($userId) === true;
	}//end isPayrollOfficer()

	/**
	 * Prepare the IB47 batch of a tax year for an administration.
	 *
	 * Both are optional, so the batch page's Prepare button needs no form:
	 * `taxYear` defaults to last year, the year an IB47 statement is filed
	 * for in January, and `administration_id` to the caller's active
	 * administration.
	 *
	 * @return JSONResponse 200 with the prepared and incomplete recipients; 400 without a
	 *                      usable administration or year; 401 signed out; 403 for a caller
	 *                      who is not a payroll officer; 404 for an administration the caller
	 *                      holds no membership of.
	 *
	 * @spec openspec/changes/archive/2026-11-24-people-ib47-statement/specs/bookkeeping-detachering-payroll-administratie/spec.md#requirement-the-annual-ib47-batch-is-prepared-from-the-payments-to-third-parties-req-dpa-021
	 */
	#[NoAdminRequired]
	public function prepare(): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['error' => 'Not logged in'], Http::STATUS_UNAUTHORIZED);
		}

		$userId = $user->getUID();
		if ($this->isPayrollOfficer(userId: $userId) === false) {
			return new JSONResponse(['error' => 'Preparing the IB47 batch needs the payroll officer role'], Http::STATUS_FORBIDDEN);
		}

		$administrationId = $this->requestedAdministration(userId: $userId);
		if ($administrationId === null) {
			return new JSONResponse(['error' => 'Name the administration'], Http::STATUS_BAD_REQUEST);
		}

		$taxYear = $this->requestedTaxYear();
		if ($taxYear === null) {
			return new JSONResponse(['error' => 'Name the tax year as four digits'], Http::STATUS_BAD_REQUEST);
		}

		if ($this->context->canAccess(administrationId: $administrationId) === false) {
			return new JSONResponse(['error' => 'Administration not found'], Http::STATUS_NOT_FOUND);
		}

		try {
			$batch = $this->batches->prepare(administrationId: $administrationId, taxYear: $taxYear);
		} catch (Ib47RefusedException $exception) {
			// Only the service's own refusals, worded for the caller, reach the response (REQ-003).
			return new JSONResponse(['message' => $exception->getMessage(), 'error' => $exception->slug], Http::STATUS_BAD_REQUEST);
		}

		return new JSONResponse($batch);
	}//end prepare()

	/**
	 * The administration the request names, else the user's default; null when it is not a valid id.
	 *
	 * @param string $userId The signed-in user's UID.
	 *
	 * @return string|null The administration id, or null.
	 */
	private function requestedAdministration(string $userId): ?string {
		$administrationId = trim((string)$this->request->getParam('administration_id', ''));
		if ($administrationId === '') {
			$administrationId = (string)($this->context->defaultAdministrationIdForUser(userId: $userId) ?? '');
		}

		if (preg_match('/^[A-Za-z0-9_.\-]{1,64}$/', $administrationId) !== 1) {
			return null;
		}

		return $administrationId;
	}//end requestedAdministration()

	/**
	 * The tax year the request names, else last year; null when it is not four digits.
	 *
	 * @return int|null The tax year, or null.
	 */
	private function requestedTaxYear(): ?int {
		$year = trim((string)$this->request->getParam('taxYear', ''));
		if ($year === '') {
			$year = (string)((int)date('Y') - 1);
		}

		if (preg_match('/^[0-9]{4}$/', $year) !== 1) {
			return null;
		}

		return (int)$year;
	}//end requestedTaxYear()
}//end class
