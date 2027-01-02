<?php

/**
 * WBSO Document API Controller
 *
 * The Bookkeeping > Documents list, read from the administration's financial
 * documents (REQ-WBSO-008). Endpoints:
 *  - GET  /api/v1/documents                — list (filters: type, status, filedFrom, filedTo).
 *  - GET  /api/v1/documents/{id}            — fetch one.
 * Documents are issued in their own pages, so nothing is written here.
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
 * @spec openspec/changes/archive/2026-06-14-bookkeeping-wbso-sno-administratie/tasks.md#task-28
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Controller;

use InvalidArgumentException;
use OCA\Shillinq\Kernel\AppIdentity;
use OCA\Shillinq\Kernel\Contracts\AdministrationContextServiceInterface;
use OCA\Shillinq\Kernel\Contracts\WbsoDocumentServiceInterface;
use OCA\Shillinq\Kernel\Contracts\WbsoRbacResolverInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * Document list API over the financial documents (REQ-WBSO-008).
 *
 * @spec openspec/changes/archive/2026-12-07-wbso-lists-read-the-ledger/tasks.md#task-1.2
 */
class WbsoDocumentApiController extends Controller {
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
	 * @param WbsoDocumentServiceInterface $documents Document service.
	 * @param WbsoRbacResolverInterface $rbac Role resolver.
	 * @param IUserSession $userSession Session.
	 * @param LoggerInterface $logger Logger.
	 * @param IL10N $l10n Localized strings for client-facing error messages (ADR-050).
	 * @param AdministrationContextServiceInterface $administrationContext Membership check on the requested administration.
	 */
	public function __construct(
		IRequest $request,
		private readonly WbsoDocumentServiceInterface $documents,
		private readonly WbsoRbacResolverInterface $rbac,
		private readonly IUserSession $userSession,
		private readonly LoggerInterface $logger,
		private readonly IL10N $l10n,
		private readonly AdministrationContextServiceInterface $administrationContext,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * GET /api/v1/documents.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/security-endpoint-guards/spec.md#req-003
	 */
	#[NoAdminRequired]
	public function index(): JSONResponse {
		$administrationId = $this->guard()->read();
		if ($administrationId instanceof JSONResponse) {
			return $administrationId;
		}

		$rows = $this->loadDocuments(administrationId: $administrationId);
		if ($rows instanceof JSONResponse) {
			return $rows;
		}

		return $this->listing(rows: $this->filedWithinRange(rows: $this->withStatus(rows: $rows)));

	}//end index()

	/**
	 * GET /api/v1/documents/{id}.
	 *
	 * @param string $id Document id or documentNumber.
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
			$row = $this->documents->getDocument(administrationId: $administrationId, documentId: $id);
		} catch (\Throwable $e) {
			return $this->fail(message: 'Failed to load document', context: ['exception' => $e->getMessage()]);
		}

		return $this->rowOrNotFound(row: $row);
	}//end show()

	/**
	 * Log + return a 500 without stack-traces.
	 *
	 * @param string $message Client-facing message.
	 * @param array<string,mixed> $context Structured log context.
	 *
	 * @return JSONResponse
	 */
	private function fail(string $message, array $context): JSONResponse {
		$this->logger->error('WbsoDocumentApiController: ' . $message, $context);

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
	 * The documents of the administration, of the requested type when one is
	 * given; a rejected filter is a 400.
	 *
	 * @param string $administrationId The administration.
	 *
	 * @return array<int,array<string,mixed>>|JSONResponse
	 */
	private function loadDocuments(string $administrationId): array|JSONResponse {
		$type = (string)$this->request->getParam('type', '');

		try {
			return $this->documentsOfType(administrationId: $administrationId, type: $type);
		} catch (InvalidArgumentException $e) {
			return $this->rejectedFilter(context: ['administrationId' => $administrationId, 'type' => $type, 'exception' => $e->getMessage()]);
		} catch (\Throwable $e) {
			return $this->fail(message: 'Failed to load documents', context: ['exception' => $e->getMessage()]);
		}

	}//end loadDocuments()

	/**
	 * The documents of one type, or all of them when no type is given.
	 *
	 * @param string $administrationId The administration.
	 * @param string $type The document type, '' for all.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function documentsOfType(string $administrationId, string $type): array {
		if ($type !== '') {
			return $this->documents->getDocumentsByType(administrationId: $administrationId, type: $type);
		}

		return $this->documents->getDocumentsByAdministration(administrationId: $administrationId);

	}//end documentsOfType()

	/**
	 * Answer a document filter the service rejected with a 400.
	 *
	 * @param array<string,string> $context The log context.
	 *
	 * @return JSONResponse
	 */
	private function rejectedFilter(array $context): JSONResponse {
		$this->logger->error('WbsoDocumentApiController: document list filter rejected', $context);
		return new JSONResponse(
			[
				'message' => $this->l10n->t('Unable to load documents: the filter is invalid'),
				'error' => 'wbso-document-list-failed',
			],
			Http::STATUS_BAD_REQUEST,
		);

	}//end rejectedFilter()

	/**
	 * The listing response, with whether the caller may create.
	 *
	 * @param array<int,array<string,mixed>> $rows The documents.
	 *
	 * @return JSONResponse
	 */
	private function listing(array $rows): JSONResponse {
		return new JSONResponse(
			[
				'documents' => $rows,
				'canCreate' => false,
			],
			Http::STATUS_OK
		);

	}//end listing()

	/**
	 * Keep the documents with the requested status, all when none is given.
	 *
	 * @param array<int,array<string,mixed>> $rows The documents.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function withStatus(array $rows): array {
		$status = (string)$this->request->getParam('status', '');
		if ($status === '') {
			return $rows;
		}

		return array_values(
			array_filter(
				$rows,
				static fn (array $row): bool => ((string)($row['status'] ?? '') === $status)
			)
		);

	}//end withStatus()

	/**
	 * Keep the documents filed (or dated) within filedFrom and filedTo, both
	 * inclusive; a bound that is not given does not narrow the list. The
	 * filed moment is compared by its date, so a document filed at noon on
	 * the To date stays in.
	 *
	 * @param array<int,array<string,mixed>> $rows The documents.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function filedWithinRange(array $rows): array {
		$filedFrom = (string)$this->request->getParam('filedFrom', '');
		$filedTo   = (string)$this->request->getParam('filedTo', '');
		if ($filedFrom === '' && $filedTo === '') {
			return $rows;
		}

		return array_values(
			array_filter(
				$rows,
				static fn (array $row): bool => self::filedWithin(row: $row, range: [$filedFrom, $filedTo])
			)
		);

	}//end filedWithinRange()

	/**
	 * Whether a document was filed (or dated) within the range, by date. An empty bound does not narrow;
	 * a document with no date is in no range that has a bound.
	 *
	 * @param array<string,mixed> $row   The document.
	 * @param array{0:string,1:string} $range The first and the last day, each '' when not given.
	 *
	 * @return bool
	 */
	private static function filedWithin(array $row, array $range): bool {
		$filed = substr((string)($row['filedAt'] ?? $row['documentDate'] ?? ''), 0, 10);
		if ($filed === '') {
			return ($range[0] === '' && $range[1] === '');
		}

		return self::dayWithin(day: $filed, range: $range);

	}//end filedWithin()

	/**
	 * Whether a day lies within the range; an empty bound does not narrow.
	 *
	 * @param string                   $day   The day as YYYY-MM-DD.
	 * @param array{0:string,1:string} $range The first and the last day, each '' when not given.
	 *
	 * @return bool
	 */
	private static function dayWithin(string $day, array $range): bool {
		return ($range[0] === '' || $day >= $range[0]) && ($range[1] === '' || $day <= $range[1]);

	}//end dayWithin()

	/**
	 * The 400 for a malformed document id.
	 *
	 * @return JSONResponse
	 */
	private function invalidId(): JSONResponse {
		return new JSONResponse(['error' => 'Invalid document id'], Http::STATUS_BAD_REQUEST);

	}//end invalidId()

	/**
	 * The document, or a 404 when there is none.
	 *
	 * @param array<string,mixed>|null $row The document.
	 *
	 * @return JSONResponse
	 */
	private function rowOrNotFound(?array $row): JSONResponse {
		if ($row === null) {
			return new JSONResponse(['error' => 'Document not found'], Http::STATUS_NOT_FOUND);
		}

		return new JSONResponse($row, Http::STATUS_OK);

	}//end rowOrNotFound()

}//end class
