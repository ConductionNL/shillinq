<?php

/**
 * WBSO Transaction API Controller
 *
 * The Bookkeeping > Transactions list, read from the ledger's GLTransaction
 * rows (REQ-WBSO-008). Endpoints:
 *  - GET  /api/v1/transactions                — list (filters: date, status, type).
 *  - GET  /api/v1/transactions/{id}           — fetch one.
 * Postings go through the ledger's own posting path, so nothing is written here.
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
 * @spec openspec/changes/archive/2026-06-14-bookkeeping-wbso-sno-administratie/tasks.md#task-27
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Controller;

use OCA\Shillinq\Kernel\AppIdentity;
use OCA\Shillinq\Kernel\Contracts\AdministrationContextServiceInterface;
use OCA\Shillinq\Kernel\Contracts\WbsoRbacResolverInterface;
use OCA\Shillinq\Kernel\Contracts\WbsoTransactionServiceInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * Transaction list API over the ledger (REQ-WBSO-008).
 *
 * @spec openspec/changes/archive/2026-12-07-wbso-lists-read-the-ledger/tasks.md#task-1.1
 */
class WbsoTransactionApiController extends Controller {
	/**
	 * Identifier-safe slug pattern.
	 *
	 * @var string
	 */
	private const ID_PATTERN = '/^[A-Za-z0-9_.\\-]{1,64}$/';

	/**
	 * Construct the controller.
	 *
	 * @param IRequest $request Request.
	 * @param WbsoTransactionServiceInterface $transactions Transaction service.
	 * @param WbsoRbacResolverInterface $rbac Role resolver.
	 * @param IUserSession $userSession Session.
	 * @param LoggerInterface $logger Logger.
	 * @param AdministrationContextServiceInterface $administrationContext Membership check on the requested administration.
	 */
	public function __construct(
		IRequest $request,
		private readonly WbsoTransactionServiceInterface $transactions,
		private readonly WbsoRbacResolverInterface $rbac,
		private readonly IUserSession $userSession,
		private readonly LoggerInterface $logger,
		private readonly AdministrationContextServiceInterface $administrationContext,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * GET /api/v1/transactions (bookkeeper / auditor / admin).
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookkeeping-wbso-sno-administratie/tasks.md#task-26
	 */
	#[NoAdminRequired]
	public function index(): JSONResponse {
		$administrationId = $this->guard()->read();
		if ($administrationId instanceof JSONResponse) {
			return $administrationId;
		}

		try {
			$rows = $this->transactions->listTransactions(administrationId: $administrationId, filters: $this->listFilters());
		} catch (\Throwable $e) {
			return $this->fail(message: 'Failed to load transactions', context: ['exception' => $e->getMessage()]);
		}

		return $this->listing(rows: $rows);

	}//end index()

	/**
	 * GET /api/v1/transactions/{id}.
	 *
	 * @param string $id Transaction id or transactionNumber.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookkeeping-wbso-sno-administratie/tasks.md#task-26
	 */
	#[NoAdminRequired]
	public function show(string $id): JSONResponse {
		$administrationId = $this->guard()->read();
		if ($administrationId instanceof JSONResponse) {
			return $administrationId;
		}

		if (preg_match(self::ID_PATTERN, $id) !== 1) {
			return $this->invalidId();
		}

		try {
			$row = $this->transactions->getTransaction(administrationId: $administrationId, transactionId: $id);
		} catch (\Throwable $e) {
			return $this->fail(message: 'Failed to load transaction', context: ['exception' => $e->getMessage()]);
		}

		return $this->rowOrNotFound(row: $row);
	}//end show()

	/**
	 * Logger + 500 response without stack-traces.
	 *
	 * @param string $message Client-facing message.
	 * @param array<string,mixed> $context Structured log context.
	 *
	 * @return JSONResponse
	 */
	private function fail(string $message, array $context): JSONResponse {
		$this->logger->error('WbsoTransactionApiController: ' . $message, $context);

		return new JSONResponse(['error' => $message], Http::STATUS_INTERNAL_SERVER_ERROR);
	}//end fail()

	/**
	 * The access steps of this API.
	 *
	 * @return WbsoActionGuard
	 */
	private function guard(): WbsoActionGuard {
		return new WbsoActionGuard(
			caller: new WbsoCallerCheck(userSession: $this->userSession, rbac: $this->rbac),
			scope: new WbsoAdministrationScope(request: $this->request, administrationContext: $this->administrationContext),
		);

	}//end guard()

	/**
	 * The listing filters from the request.
	 *
	 * @return array<string,string>
	 */
	private function listFilters(): array {
		return [
			'status' => (string)$this->request->getParam('status', ''),
			'type' => (string)$this->request->getParam('type', ''),
			'dateFrom' => (string)$this->request->getParam('dateFrom', ''),
			'dateTo' => (string)$this->request->getParam('dateTo', ''),
		];

	}//end listFilters()

	/**
	 * The listing response, with whether the caller may create.
	 *
	 * @param array<int,mixed> $rows The transactions.
	 *
	 * @return JSONResponse
	 */
	private function listing(array $rows): JSONResponse {
		return new JSONResponse(
			[
				'transactions' => $rows,
				'canCreate' => false,
			],
			Http::STATUS_OK
		);

	}//end listing()

	/**
	 * The 400 for a malformed transaction id.
	 *
	 * @return JSONResponse
	 */
	private function invalidId(): JSONResponse {
		return new JSONResponse(['error' => 'Invalid transaction id'], Http::STATUS_BAD_REQUEST);

	}//end invalidId()

	/**
	 * The transaction, or a 404 when there is none.
	 *
	 * @param array<string,mixed>|null $row The transaction.
	 *
	 * @return JSONResponse
	 */
	private function rowOrNotFound(?array $row): JSONResponse {
		if ($row === null) {
			return new JSONResponse(['error' => 'Transaction not found'], Http::STATUS_NOT_FOUND);
		}

		return new JSONResponse($row, Http::STATUS_OK);

	}//end rowOrNotFound()

}//end class
