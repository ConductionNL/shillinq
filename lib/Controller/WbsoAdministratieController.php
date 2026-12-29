<?php

/**
 * WBSO Administratie Controller
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Tier-1 read-only WBSO realisatie API (REQ-WBSO-010). Exposes a single GET
 * endpoint that returns, per WbsoBeschikking, the granted versus realised S&O
 * hours for one administration. The endpoint is available to any authenticated
 * user (#[NoAdminRequired]); the administration scope named by the request is
 * validated in this controller against the caller's own
 * AdministrationMembership via {@see AdministrationContextService::canAccess()}
 * (ADR-005 Rule 3 / security-endpoint-guards REQ-001) before any read runs — a
 * prior version of this paragraph claimed OpenRegister's ObjectService itself
 * enforced that scoping, which was false (no schema in this app declares an
 * `authorization` block, so OpenRegister grants every read to every
 * authenticated user). The realisatie is read-only — there is no
 * create/update/delete route here; the WBSO entities are authored through the
 * declarative manifest pages backed by OpenRegister CRUD.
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
 * @spec openspec/changes/archive/2026-06-14-bookkeeping-wbso-sno-administratie/specs.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\Controller;

use OCA\Shillinq\Kernel\AppIdentity;
use OCA\Shillinq\Kernel\Contracts\AdministrationContextServiceInterface;
use OCA\Shillinq\Kernel\Contracts\WbsoAdministratieServiceInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use Psr\Log\LoggerInterface;

/**
 * GET /api/wbso/realisatie — per-beschikking granted-vs-realised S&O hours.
 *
 * @spec openspec/changes/archive/2026-06-14-bookkeeping-wbso-sno-administratie/specs.md
 */
class WbsoAdministratieController extends Controller {
	/**
	 * Constructor for the WbsoAdministratieController.
	 *
	 * @param IRequest $request The request object.
	 * @param WbsoAdministratieServiceInterface $service The realisatie computation service.
	 * @param LoggerInterface $logger Logger for diagnostics (no stack traces to client).
	 * @param AdministrationContextServiceInterface $administrationContext Per-administration IDOR guard (ADR-005 Rule 3).
	 *
	 * @return void
	 */
	public function __construct(
		IRequest $request,
		private readonly WbsoAdministratieServiceInterface $service,
		private readonly LoggerInterface $logger,
		private readonly AdministrationContextServiceInterface $administrationContext,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);

	}//end __construct()

	/**
	 * Return the WBSO realisatie summary for one administration (REQ-WBSO-010).
	 *
	 * Query parameters:
	 *  - administration_id (required) administration scope (REQ-WBSO-004).
	 *
	 * Returns HTTP 200 with { data, total } on success; HTTP 400 on a
	 * missing/malformed parameter; HTTP 500 (without a stack trace) on an
	 * unexpected fetch failure.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookkeeping-wbso-sno-administratie/specs.md
	 * @spec openspec/specs/security-endpoint-guards/spec.md#req-001
	 * @e2e exclude API-only endpoint, no UI surface (security-endpoint-guards)
	 */
	#[NoAdminRequired]
	public function realisatie(): JSONResponse {
		$administrationId = trim((string)$this->request->getParam('administration_id', ''));

		$refusal = $this->administrationRefusal(administrationId: $administrationId);
		if ($refusal !== null) {
			return $refusal;
		}

		return $this->realisatieSummary(administrationId: $administrationId);
	}//end realisatie()

	/**
	 * The 400 for a missing or malformed identifier, the masked 404 for a non-member, or null.
	 *
	 * Malformed identifiers are rejected before touching the data layer
	 * (REQ-WBSO-004): administration identifiers are short slugs.
	 *
	 * ADR-005 Rule 3 / REQ-001 (security-endpoint-guards): OpenRegister does not
	 * scope these reads by membership (no schema of this app declares an
	 * `authorization` block), so without the membership check any authenticated
	 * caller could read another organization's statutory WBSO S&O realisatie by
	 * quoting its administration_id. Masked as 404 (not 403) per
	 * AdministrationContextService::canAccess()'s own contract: a non-member must
	 * not be able to distinguish "wrong administration" from "does not exist".
	 *
	 * @param string $administrationId The trimmed administration_id parameter.
	 *
	 * @return JSONResponse|null
	 */
	private function administrationRefusal(string $administrationId): JSONResponse|null {
		if ($administrationId === '') {
			return new JSONResponse(['error' => 'administration_id is required'], Http::STATUS_BAD_REQUEST);
		}

		if (preg_match('/^[A-Za-z0-9_.\\-]{1,64}$/', $administrationId) !== 1) {
			return new JSONResponse(['error' => 'administration_id must be a valid administration identifier'], Http::STATUS_BAD_REQUEST);
		}

		if ($this->administrationContext->canAccess($administrationId) === false) {
			return new JSONResponse(['error' => 'Administration not found'], Http::STATUS_NOT_FOUND);
		}

		return null;
	}//end administrationRefusal()

	/**
	 * The service's summary as is, or the logged 500 without a stack trace.
	 *
	 * @param string $administrationId The administration.
	 *
	 * @return JSONResponse
	 */
	private function realisatieSummary(string $administrationId): JSONResponse {
		try {
			$result = $this->service->realisatieSummary(administrationId: $administrationId);
		} catch (\Throwable $e) {
			$this->logger->error(
				'WbsoAdministratieController: failed to compute realisatie summary',
				['administrationId' => $administrationId, 'exception' => $e->getMessage()]
			);

			return new JSONResponse(['error' => 'Failed to compute WBSO realisatie summary'], Http::STATUS_INTERNAL_SERVER_ERROR);
		}

		return new JSONResponse($result, Http::STATUS_OK);
	}//end realisatieSummary()
}//end class
