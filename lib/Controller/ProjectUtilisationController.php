<?php

/**
 * Project Utilisation Controller
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * GET /api/v1/projects/utilisation: utilisation per assigned person over a
 * period (REQ-CPA-011), the bars the Utilisatie dashboard draws (REQ-CPA-013).
 *
 * ## Authorisation posture
 *
 * `#[NoAdminRequired]`: utilisation is a project-administration capability,
 * not an admin one. The only identifier crossing the boundary is the optional
 * `administrationId`; it (or the caller's active administration) is checked
 * with AdministrationContextServiceInterface::canAccess() and an
 * administration the caller is no member of is masked as 404 (ADR-005).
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
 * @spec openspec/specs/bookkeeping-consultancy-project-accounting/spec.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\Controller;

use DateTimeImmutable;
use OCA\Shillinq\Kernel\AppIdentity;
use OCA\Shillinq\Kernel\Contracts\AdministrationContextServiceInterface;
use OCA\Shillinq\Service\ProjectUtilisation;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IRequest;

/**
 * Serves the utilisation per person of one administration.
 *
 * @spec openspec/specs/bookkeeping-consultancy-project-accounting/spec.md
 */
class ProjectUtilisationController extends Controller {

	/**
	 * The longest period a request may ask for, in days.
	 *
	 * @var integer
	 */
	public const MAX_DAYS = 366;

	/**
	 * Construct the controller.
	 *
	 * @param IRequest                              $request     The request.
	 * @param ProjectUtilisation                    $utilisation Computes the utilisation.
	 * @param AdministrationContextServiceInterface $context     The caller's administrations (ADR-005).
	 * @param ITimeFactory                          $time        Today, for the default period.
	 */
	public function __construct(
		IRequest $request,
		private readonly ProjectUtilisation $utilisation,
		private readonly AdministrationContextServiceInterface $context,
		private readonly ITimeFactory $time,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * GET /api/v1/projects/utilisation?administrationId=&from=&to=
	 *
	 * Without `from` and `to` the period is the current calendar quarter.
	 *
	 * @return Http\JSONResponse `{from, until, available, people, personIds, utilisation, billableHours, capacityHours}`, 400, 401 or a masked 404.
	 *
	 * @spec openspec/specs/bookkeeping-consultancy-project-accounting/spec.md
	 */
	#[NoAdminRequired]
	public function perPerson(): Http\JSONResponse {
		if ($this->context->currentUserId() === null) {
			return new Http\JSONResponse(['error' => 'Not authenticated'], Http::STATUS_UNAUTHORIZED);
		}

		$period = $this->period();
		if ($period === null) {
			return new Http\JSONResponse(['error' => 'from and to must be YYYY-MM-DD dates, from not after to, at most 366 days apart'], Http::STATUS_BAD_REQUEST);
		}

		$administrationId = trim((string)$this->request->getParam('administrationId', ''));
		if ($administrationId === '') {
			$administrationId = trim((string)($this->context->buildContext()['activeAdministrationId'] ?? ''));
		}

		if ($administrationId === '') {
			return new Http\JSONResponse(['error' => 'No administration selected'], Http::STATUS_BAD_REQUEST);
		}

		if ($this->context->canAccess(administrationId: $administrationId) === false) {
			return new Http\JSONResponse(['error' => 'Not found'], Http::STATUS_NOT_FOUND);
		}

		return new Http\JSONResponse($this->utilisation->between(administrationId: $administrationId, from: $period[0], until: $period[1]));
	}//end perPerson()

	/**
	 * The requested period, the current quarter without one, null when malformed.
	 *
	 * @return array{0:string,1:string}|null First and last day.
	 */
	private function period(): ?array {
		$from = trim((string)$this->request->getParam('from', ''));
		$to   = trim((string)$this->request->getParam('to', ''));
		if ($from === '' && $to === '') {
			return $this->currentQuarter();
		}

		$first = self::date(value: $from);
		$last  = self::date(value: $to);
		if ($first === null || $last === null || $first > $last || $first->diff($last)->days >= self::MAX_DAYS) {
			return null;
		}

		return [$first->format('Y-m-d'), $last->format('Y-m-d')];
	}//end period()

	/**
	 * The current calendar quarter.
	 *
	 * @return array{0:string,1:string} First and last day.
	 */
	private function currentQuarter(): array {
		$now   = DateTimeImmutable::createFromInterface($this->time->now());
		$month = (intdiv(((int)$now->format('n') - 1), 3) * 3) + 1;
		$first = $now->setDate(year: (int)$now->format('Y'), month: $month, day: 1);

		return [$first->format('Y-m-d'), $first->modify('+2 months')->format('Y-m-t')];
	}//end currentQuarter()

	/**
	 * A strict `YYYY-MM-DD` date, null otherwise.
	 *
	 * @param string $value The raw value.
	 *
	 * @return DateTimeImmutable|null The date.
	 */
	private static function date(string $value): ?DateTimeImmutable {
		$date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
		if ($date === false || $date->format('Y-m-d') !== $value) {
			return null;
		}

		return $date;
	}//end date()
}//end class
