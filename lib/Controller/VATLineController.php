<?php

/**
 * VAT Line Controller
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Tier-3 BTW-regel read-only API for the bookkeeping-vat-btw-filing
 * change (issue #127). Exposes the VAT lines belonging to one return
 * or one declaration:
 *
 *   GET /api/vat-returns/{returnId}/lines
 *   GET /api/vat-declarations/{declarationId}/lines
 *
 * Both endpoints are authenticated (#[NoAdminRequired]) AND scoped to the
 * caller's administration memberships in this controller
 * (AdministrationContextService::accessibleAdministrationIds(), ADR-005 /
 * REQ-MA-001).
 *
 * ⚠️ This paragraph previously claimed "the per-object multitenancy is
 * enforced by OpenRegister's ObjectService". It was not: findLines() passed
 * no administration term into OpenRegister at all, and every one of this
 * app's schemas declares no `authorization` block, which OpenRegister treats
 * as grant-to-every-authenticated-user.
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
 * @spec openspec/specs/bookkeeping-vat-btw-filing/spec.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\Controller;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Shillinq\Kernel\AppIdentity;
use OCA\Shillinq\Kernel\Contracts\AdministrationContextServiceInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * Read-only API for VAT lines belonging to a return or declaration.
 *
 * @spec openspec/specs/bookkeeping-vat-btw-filing/spec.md
 */
class VATLineController extends Controller {
	use AdministrationScopedListing;

	private const ID_PATTERN = '/^[A-Za-z0-9_.\\-]{1,64}$/';

	/**
	 * Constructor.
	 *
	 * @param IRequest $request The request object.
	 * @param ObjectServiceInterface $objectService OpenRegister's object service, injected per ADR-083.
	 * @param IUserSession $session User session for the authentication guard.
	 * @param AdministrationContextServiceInterface $context RBAC guard — resolves the user's administration memberships.
	 * @param LoggerInterface $logger Logger.
	 */
	public function __construct(
		IRequest $request,
		private readonly ObjectServiceInterface $objectService,
		private readonly IUserSession $session,
		private readonly AdministrationContextServiceInterface $context,
		private readonly LoggerInterface $logger,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * List the VATLine rows belonging to one VATReturn.
	 *
	 * @param string $returnId The VATReturn id.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/bookkeeping-vat-btw-filing/spec.md
	 *
	 * @no-admin-idor-exempt The tenant guard is not in this body. findLines()
	 * reads through AdministrationScopedListing::scopedRows(), which queries only
	 * the administrations the caller belongs to, so a quoted return id of another
	 * tenant returns no rows.
	 */
	#[NoAdminRequired]
	public function listByReturn(string $returnId): JSONResponse {
		if ($this->session->getUser() === null) {
			return new JSONResponse(['error' => 'Not logged in'], Http::STATUS_UNAUTHORIZED);
		}

		if ($this->validId(id: $returnId) === false) {
			return new JSONResponse(['error' => 'returnId is required'], Http::STATUS_BAD_REQUEST);
		}

		return $this->findLines(filterKey: 'returnId', filterValue: $returnId);
	}//end listByReturn()

	/**
	 * List the VATLine rows belonging to one VATDeclaration.
	 *
	 * @param string $declarationId The VATDeclaration id.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/bookkeeping-vat-btw-filing/spec.md
	 *
	 * @no-admin-idor-exempt The tenant guard is not in this body. findLines()
	 * reads through AdministrationScopedListing::scopedRows(), which queries only
	 * the administrations the caller belongs to, so a quoted declaration id of
	 * another tenant returns no rows.
	 */
	#[NoAdminRequired]
	public function listByDeclaration(string $declarationId): JSONResponse {
		if ($this->session->getUser() === null) {
			return new JSONResponse(['error' => 'Not logged in'], Http::STATUS_UNAUTHORIZED);
		}

		if ($this->validId(id: $declarationId) === false) {
			return new JSONResponse(['error' => 'declarationId is required'], Http::STATUS_BAD_REQUEST);
		}

		return $this->findLines(filterKey: 'declarationId', filterValue: $declarationId);
	}//end listByDeclaration()

	/**
	 * Apply the filter against the VATLine schema.
	 *
	 * @param string $filterKey The filter field name.
	 * @param string $filterValue The filter value.
	 *
	 * @return JSONResponse
	 */
	private function findLines(string $filterKey, string $filterValue): JSONResponse {
		// ADR-005 / REQ-MA-001. The query used to carry no administration term
		// at all, so any authenticated user could read any tenant's VAT lines by
		// quoting a return or declaration id. VATLine carries administrationId,
		// so the scope is applied as an additional filter (scopedRows()).
		try {
			$lines = $this->scopedRows(schema: 'VATLine', filter: [$filterKey => $filterValue]);
		} catch (\Throwable $e) {
			$this->logger->error(
				'VATLineController: failed to list VAT lines',
				[$filterKey => $filterValue, 'exception' => $e->getMessage()]
			);
			return new JSONResponse(['error' => 'Failed to list VAT lines'], Http::STATUS_INTERNAL_SERVER_ERROR);
		}

		return self::listed(rows: $lines);
	}//end findLines()

	/**
	 * Validate an opaque id.
	 *
	 * @param string $id Candidate identifier.
	 *
	 * @return bool True when the identifier is non-empty and well-formed.
	 */
	private function validId(string $id): bool {
		if ($id === '') {
			return false;
		}

		return (preg_match(pattern: self::ID_PATTERN, subject: $id) === 1);
	}//end validId()
}//end class
