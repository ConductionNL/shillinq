<?php

/**
 * Shillinq Inventory Scan Controller
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Server-authoritative API for the inventory mobile scanner. Three endpoints:
 *   - GET  /api/inventory/resolve?barcode=...  resolve a scanned barcode (or
 *          typed SKU) to its InventoryItem (REQ-SKU-001 / REQ-BARCODE-002).
 *   - GET  /api/inventory/sync?since=...        download the InventoryStock delta
 *          modified since a timestamp, for client last-write-wins sync
 *          (REQ-OFFLINE-002/003).
 *   - POST /api/inventory/scan                  upload a batch of scan operations;
 *          each is role-gated (REQ-PERM-001), deduplicated on its transactionId
 *          (REQ-SYNC-001), and applied server-side to the stock ledger.
 *
 * Authorization (REQ-PERM-001): every endpoint requires an authenticated user
 * (@NoAdminRequired — normal warehouse staff, not admins). The POST endpoint
 * additionally re-checks the acting user's role per operation type against
 * Nextcloud group membership; admins implicitly hold all roles. The asserted
 * client-side role is never trusted. The acting user id is taken from the
 * session, never from the request body, AND the administration named on the
 * request is checked against the caller's memberships
 * (AdministrationContextService::canAccess(), ADR-005 / REQ-MA-001).
 *
 * ⚠️ This paragraph used to end "IDOR-safe: the acting user id is taken from the
 * session, never from the request body." True and irrelevant: the ADMINISTRATION
 * id was a request parameter with the hardcoded default `'adm-1'`, so a request
 * that simply omitted it read (and wrote) tenant `adm-1`. The default is gone;
 * an absent or non-member administration is now a 400/404.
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
 * @spec openspec/changes/archive/2026-06-14-inventory-mobile-scanner/tasks.md#T5.1
 */

declare(strict_types=1);

namespace OCA\Shillinq\Controller;

use OCA\Shillinq\Kernel\AppIdentity;
use OCA\Shillinq\Kernel\Contracts\AdministrationContextServiceInterface;
use OCA\Shillinq\Kernel\Contracts\InventoryScanServiceInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * Server-authoritative inventory scanner API controller.
 *
 * @spec openspec/changes/archive/2026-06-14-inventory-mobile-scanner/tasks.md#T5.1
 */
class InventoryScanController extends Controller {

	/**
	 * Map of operation type to the Nextcloud group whose members may perform it
	 * (REQ-PERM-001). Admins implicitly hold every role.
	 *
	 * @var array<string, string>
	 */
	private const ROLE_GROUPS = [
		'receive' => 'shillinq-warehouse-manager',
		'transfer' => 'shillinq-inventory-operator',
		'pick' => 'shillinq-inventory-operator',
		'count' => 'shillinq-counter',
	];

	/**
	 * Maximum number of operations accepted in a single POST batch.
	 */
	private const MAX_BATCH = 200;

	/**
	 * Constructor.
	 *
	 * @param IRequest $request The request.
	 * @param IUserSession $userSession The user session (acting user identity).
	 * @param IGroupManager $groupManager Group membership for role checks.
	 * @param InventoryScanServiceInterface $scanService Server-authoritative scan logic.
	 * @param AdministrationContextServiceInterface $context RBAC guard — resolves the user's administration memberships.
	 * @param LoggerInterface $logger Logger.
	 */
	public function __construct(
		IRequest $request,
		private readonly IUserSession $userSession,
		private readonly IGroupManager $groupManager,
		private readonly InventoryScanServiceInterface $scanService,
		private readonly AdministrationContextServiceInterface $context,
		private readonly LoggerInterface $logger,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);

	}//end __construct()

	/**
	 * Resolve a scanned barcode (or typed SKU) to its InventoryItem (REQ-SKU-001).
	 *
	 * @param string $barcode The barcode or SKU value.
	 * @param string $administrationId Administration scope (defaults to adm-1).
	 *
	 * @return JSONResponse `{found: bool, item?: object}`.
	 *
	 * @spec openspec/changes/archive/2026-06-14-inventory-mobile-scanner/tasks.md#T2.4
	 *
	 * @NoAdminRequired
	 */
	#[NoAdminRequired]
	public function resolve(string $barcode = '', string $administrationId = ''): JSONResponse {
		if ($this->userSession->getUser() === null) {
			return self::notLoggedIn();
		}

		$barcode = trim($barcode);
		$administrationId = trim($administrationId);
		$refusal = self::barcodeRefusal(barcode: $barcode) ?? $this->requireAccessibleAdministration(administrationId: $administrationId);
		if ($refusal !== null) {
			return $refusal;
		}

		$item = $this->scanService->resolveBarcode(barcode: $barcode, administrationId: $administrationId);
		if ($item === null) {
			return new JSONResponse(data: ['found' => false]);
		}

		return new JSONResponse(data: ['found' => true, 'item' => $item]);
	}//end resolve()

	/**
	 * The 401 for a request without a session user.
	 *
	 * @return JSONResponse
	 */
	private static function notLoggedIn(): JSONResponse {
		return new JSONResponse(data: ['message' => 'Not logged in'], statusCode: Http::STATUS_UNAUTHORIZED);
	}//end notLoggedIn()

	/**
	 * The 400 for a blank barcode.
	 *
	 * @param string $barcode The trimmed barcode or SKU.
	 *
	 * @return JSONResponse|null
	 */
	private static function barcodeRefusal(string $barcode): ?JSONResponse {
		if ($barcode === '') {
			return new JSONResponse(data: ['message' => 'A barcode or SKU is required.'], statusCode: Http::STATUS_BAD_REQUEST);
		}

		return null;
	}//end barcodeRefusal()

	/**
	 * Download the InventoryStock delta modified since a timestamp (REQ-OFFLINE-002).
	 *
	 * @param string $since ISO-8601 UTC cut-off; empty for a full sync.
	 * @param string $administrationId Administration scope (defaults to adm-1).
	 *
	 * @return JSONResponse `{serverTime: string, stock: array}`.
	 *
	 * @spec openspec/changes/archive/2026-06-14-inventory-mobile-scanner/tasks.md#T1.3
	 *
	 * @NoAdminRequired
	 */
	#[NoAdminRequired]
	public function sync(string $since = '', string $administrationId = ''): JSONResponse {
		if ($this->userSession->getUser() === null) {
			return self::notLoggedIn();
		}

		$administrationId = trim($administrationId);
		$refusal = $this->requireAccessibleAdministration(administrationId: $administrationId);
		if ($refusal !== null) {
			return $refusal;
		}

		$stock = $this->scanService->getStockDelta(since: self::sinceOrNull(since: $since), administrationId: $administrationId);

		return new JSONResponse(data: ['serverTime' => gmdate('Y-m-d\TH:i:s\Z'), 'stock' => $stock]);
	}//end sync()

	/**
	 * The trimmed `since` value; null (a full sync) when blank.
	 *
	 * @param string $since The query value.
	 *
	 * @return string|null
	 */
	private static function sinceOrNull(string $since): ?string {
		$sinceArg = trim($since);
		if ($sinceArg === '') {
			return null;
		}

		return $sinceArg;
	}//end sinceOrNull()

	/**
	 * Upload a batch of scan operations and apply them server-side (REQ-OFFLINE-002).
	 *
	 * Each operation is role-gated (REQ-PERM-001), deduplicated on its
	 * transactionId (REQ-SYNC-001), and applied to the stock ledger. The acting
	 * user id is taken from the session, and the administration is checked
	 * against the caller's memberships before any operation is applied
	 * (ADR-005 / REQ-MA-001). Returns one ACK per operation, keyed by
	 * transactionId.
	 *
	 * @param array<int, array<string, mixed>> $operations The operation batch.
	 * @param string $administrationId Administration scope.
	 *
	 * @return JSONResponse `{results: array<{transactionId, status, ...}>}`.
	 *
	 * @spec openspec/changes/archive/2026-06-14-inventory-mobile-scanner/tasks.md#T1.4
	 *
	 * @NoAdminRequired
	 */
	#[NoAdminRequired]
	public function scan(array $operations = [], string $administrationId = ''): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return self::notLoggedIn();
		}

		$admin = trim($administrationId);
		$refusal = self::batchRefusal(operations: $operations) ?? $this->requireAccessibleAdministration(administrationId: $admin);
		if ($refusal !== null) {
			return $refusal;
		}

		$actor = new ScanActor(userId: $user->getUID(), administrationId: $admin);
		$results = [];
		foreach ($operations as $operation) {
			$results[] = $this->processOne(operation: $operation, actor: $actor);
		}

		return new JSONResponse(data: ['results' => $results]);
	}//end scan()

	/**
	 * The 400 for an empty or oversized batch.
	 *
	 * @param array<mixed> $operations The operations.
	 *
	 * @return JSONResponse|null
	 */
	private static function batchRefusal(array $operations): ?JSONResponse {
		if ($operations === []) {
			return new JSONResponse(data: ['message' => 'No operations supplied.'], statusCode: Http::STATUS_BAD_REQUEST);
		}

		if (count($operations) > self::MAX_BATCH) {
			return new JSONResponse(
				data: ['message' => 'Batch too large; maximum ' . self::MAX_BATCH . ' operations per request.'],
				statusCode: Http::STATUS_BAD_REQUEST
			);
		}

		return null;
	}//end batchRefusal()

	/**
	 * Require the caller to be a member of the named administration (ADR-005).
	 *
	 * The administration is a request parameter on every endpoint of this
	 * controller. It used to default to the literal `'adm-1'`, so omitting it
	 * silently selected a real tenant; the default is now empty and an empty
	 * value is refused.
	 *
	 * @param string $administrationId The already-trimmed administration id.
	 *
	 * @return JSONResponse|null A 400/404 response when refused, null when allowed.
	 *
	 * @spec openspec/changes/archive/2026-06-14-inventory-mobile-scanner/tasks.md#T1.3
	 */
	private function requireAccessibleAdministration(string $administrationId): ?JSONResponse {
		if ($administrationId === '') {
			return new JSONResponse(data: ['message' => 'An administrationId is required.'], statusCode: Http::STATUS_BAD_REQUEST);
		}

		if ($this->context->canAccess(administrationId: $administrationId) === false) {
			return new JSONResponse(data: ['message' => 'Administration not found'], statusCode: Http::STATUS_NOT_FOUND);
		}

		return null;
	}//end requireAccessibleAdministration()

	/**
	 * Validate, authorise and apply a single operation, returning its ACK.
	 *
	 * @param mixed $operation The operation payload (must be an array).
	 * @param ScanActor $actor The acting user and the administration scope.
	 *
	 * @return array<string, mixed> The ACK for this operation.
	 */
	private function processOne(mixed $operation, ScanActor $actor): array {
		$rejection = self::shapeRejection(operation: $operation)
			?? $this->permissionRejection(operation: $operation, userId: $actor->userId);
		if ($rejection !== null) {
			return $rejection;
		}

		return $this->applied(operation: $operation, actor: $actor);
	}//end processOne()

	/**
	 * The ACK rejecting a malformed operation, one without a transactionId, or one of an unknown type.
	 *
	 * @param mixed $operation One operation of the batch.
	 *
	 * @return array<string, mixed>|null The rejection, or null for a well-formed operation.
	 */
	private static function shapeRejection(mixed $operation): ?array {
		if (is_array($operation) === false) {
			return ['transactionId' => null, 'status' => 'rejected', 'message' => 'Malformed operation.'];
		}

		$transactionId = trim((string)($operation['transactionId'] ?? ''));
		if ($transactionId === '') {
			return ['transactionId' => null, 'status' => 'rejected', 'message' => 'Missing transactionId.'];
		}

		if (isset(self::ROLE_GROUPS[(string)($operation['type'] ?? '')]) === false) {
			return ['transactionId' => $transactionId, 'status' => 'rejected', 'message' => 'Unknown operation type.'];
		}

		return null;
	}//end shapeRejection()

	/**
	 * REQ-PERM-001 — the ACK rejecting an operation the acting user's role does not
	 * allow, re-checked server-side (the client-asserted role is never trusted).
	 *
	 * @param array<string, mixed> $operation A well-formed operation.
	 * @param string               $userId    The acting user.
	 *
	 * @return array<string, mixed>|null The rejection, or null when permitted.
	 */
	private function permissionRejection(array $operation, string $userId): ?array {
		$transactionId = trim((string)($operation['transactionId'] ?? ''));
		$type = (string)($operation['type'] ?? '');
		if ($this->userHasRole(userId: $userId, type: $type) === true) {
			return null;
		}

		$this->logger->info(
			'InventoryScanController: permission denied for operation',
			['user' => $userId, 'type' => $type, 'transactionId' => $transactionId]
		);

		return ['transactionId' => $transactionId, 'status' => 'rejected', 'message' => 'You do not have permission to perform a ' . $type . ' operation.'];
	}//end permissionRejection()

	/**
	 * Apply a permitted operation; a failure is logged and rejected without a stack trace (fail-closed).
	 *
	 * @param array<string, mixed> $operation A permitted operation.
	 * @param ScanActor            $actor     The acting user and the administration scope.
	 *
	 * @return array<string, mixed> The ACK.
	 */
	private function applied(array $operation, ScanActor $actor): array {
		try {
			return $this->scanService->applyOperation(operation: $operation, userId: $actor->userId, administrationId: $actor->administrationId);
		} catch (\Throwable $e) {
			$transactionId = trim((string)($operation['transactionId'] ?? ''));
			$this->logger->error('InventoryScanController: operation failed', ['transactionId' => $transactionId, 'exception' => $e->getMessage()]);
			return ['transactionId' => $transactionId, 'status' => 'rejected', 'message' => 'The operation could not be applied. Please retry.'];
		}
	}//end applied()

	/**
	 * Whether the user may perform an operation of the given type (REQ-PERM-001).
	 * Nextcloud admins implicitly hold every warehouse role.
	 *
	 * @param string $userId Acting user id.
	 * @param string $type Operation type.
	 *
	 * @return bool True when the user is in the role's group (or is an admin).
	 */
	private function userHasRole(string $userId, string $type): bool {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return false;
		}

		if ($this->groupManager->isAdmin($userId) === true) {
			return true;
		}

		$group = (self::ROLE_GROUPS[$type] ?? '');
		if ($group === '') {
			return false;
		}

		return $this->groupManager->isInGroup(userId: $userId, group: $group);
	}//end userHasRole()
}//end class
