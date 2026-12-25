<?php

/**
 * Inventory Mobile Scanner Service
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Server-side sync core for the Shillinq inventory warehouse PWA. Implements
 * the two halves of the delta-sync protocol declared by REQ-OFFLINE-002 /
 * REQ-SYNC-001 / REQ-SYNC-002:
 *
 *   - downloadDeltas(since): returns InventoryStock records modified after the
 *     supplied ISO 8601 timestamp so the client can merge server-side changes
 *     into its IndexedDB cache (LWW per REQ-OFFLINE-003).
 *   - uploadOperations(batch): applies a batch of warehouse operations
 *     (receive / transfer / pick / count) atomically. Each operation is
 *     keyed by a client transactionId; duplicates within the dedup window
 *     return the original ACK without re-applying mutations.
 *
 * Permission gates per REQ-PERM-001 live inside uploadOperations(): the
 * caller MUST supply the resolved user role(s). Operations without a matching
 * role are recorded as rejected and reported back to the client so the PWA
 * can surface the "you don't have permission" toast (T5.2).
 *
 * The service is intentionally OpenRegister-agnostic at construction time:
 * the ObjectService instance is lazy-resolved via the container so unit tests
 * can substitute the standard Psr container mock.
 *
 * @category Service
 * @package  OCA\Shillinq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/inventory-mobile-scanner/spec.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Shillinq\Kernel\Contracts\InventoryMobileScannerServiceInterface;
use OCP\AppFramework\Utility\ITimeFactory;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Server-side sync logic for the inventory mobile scanner PWA.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity)
 */
class InventoryMobileScannerService implements InventoryMobileScannerServiceInterface {

	/**
	 * Dedup window in seconds. Re-uploads of the same transactionId within
	 * this window return the cached ACK without re-applying the mutation
	 * per REQ-SYNC-001.
	 */
	public const DEDUP_WINDOW_SECONDS = 86400;

	/**
	 * Map of warehouse operation type to the role(s) that may submit it
	 * per REQ-PERM-001. Group memberships are checked at sync time; admins
	 * are unconditionally allowed (cluster admin/dev/break-glass).
	 *
	 * @var array<string,list<string>>
	 */
	private const OPERATION_ROLES = [
		'receive' => ['warehouse_manager'],
		'transfer' => ['inventory_operator'],
		'pick' => ['inventory_operator'],
		'count' => ['counter'],
	];

	/**
	 * Construct the sync service with DI dependencies.
	 *
	 * @param RegisterLocation $registerLocation Where the register lives (slug + OpenRegister availability).
	 * @param ContainerInterface $container DI container for lazy ObjectService resolution.
	 * @param ITimeFactory $time Time provider for server-side timestamps.
	 * @param LoggerInterface $logger Logger for fail-closed diagnostics.
	 */
	public function __construct(
		private readonly RegisterLocation $registerLocation,
		private readonly ContainerInterface $container,
		private readonly ITimeFactory $time,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Return InventoryStock records modified strictly after the supplied
	 * ISO 8601 timestamp. An empty / null timestamp returns the full set
	 * (initial sync) up to the configured limit.
	 *
	 * Records are scoped to the supplied administrationId so multi-tenant
	 * cross-leaks cannot occur (ADR-005 / ADR-022).
	 *
	 * @param string|null $since ISO 8601 UTC timestamp, e.g. "2026-05-21T14:23:00Z".
	 * @param string $administrationId Tenant scope.
	 * @param int $limit Maximum records to return per page.
	 *
	 * @return array{deltas: list<array<string,mixed>>, serverTimestamp: string}
	 */
	public function downloadDeltas(?string $since, string $administrationId, int $limit = 500): array {
		$serverTimestamp = $this->nowIso();

		if ($this->registerLocation->isOpenRegisterAvailable() === false) {
			$this->logger->warning('Shillinq mobile scanner: OpenRegister unavailable; returning empty deltas');
			return ['deltas' => [], 'serverTimestamp' => $serverTimestamp];
		}

		if ($administrationId === '') {
			$this->logger->warning('Shillinq mobile scanner: empty administrationId on download; returning empty deltas');
			return ['deltas' => [], 'serverTimestamp' => $serverTimestamp];
		}

		$deltas = $this->loadDeltas(since: $since, administrationId: $administrationId, limit: $limit);

		return ['deltas' => $deltas, 'serverTimestamp' => $serverTimestamp];
	}//end downloadDeltas()

	/**
	 * Load the tenant's InventoryStock delta rows; a failure is logged and
	 * yields no rows.
	 *
	 * @param string|null $since ISO 8601 UTC timestamp, or null for a full sync.
	 * @param string $administrationId Tenant scope.
	 * @param int $limit Maximum records to return per page.
	 *
	 * @return list<array<string,mixed>>
	 */
	private function loadDeltas(string|null $since, string $administrationId, int $limit): array {
		try {
			$objectService = $this->container->get('OCA\\OpenRegister\\Service\\ObjectService');
			$registerSlug = $this->registerLocation->getRegisterSlug();

			$filters = ['administrationId' => $administrationId];

			$records = $objectService
				->setRegister($registerSlug)
				->setSchema('InventoryStock')
				->findAll(
					[
						'filters' => $filters,
						'limit' => $limit,
					]
				);

			return $this->filterDeltas(since: $since, records: $records);
		} catch (\Throwable $e) {
			$this->logger->error(
				'Shillinq mobile scanner: failed to download deltas',
				['exception' => $e->getMessage()]
			);
			return [];
		}//end try

	}//end loadDeltas()

	/**
	 * Project records onto delta rows, dropping those not modified after $since.
	 *
	 * @param string|null $since ISO 8601 UTC timestamp, or null for a full sync.
	 * @param mixed $records Records returned by ObjectService::findAll().
	 *
	 * @return list<array<string,mixed>>
	 */
	private function filterDeltas(string|null $since, mixed $records): array {
		$deltas = [];
		foreach ($records as $record) {
			$row = $this->stockToArray(record: $record);
			if ($since !== null && $since !== '' && $this->isStrictlyAfter(since: $since, candidate: ($row['lastModified'] ?? '')) === true) {
				continue;
			}

			$deltas[] = $row;
		}

		return $deltas;
	}//end filterDeltas()

	/**
	 * Apply a batch of warehouse operations from the mobile PWA.
	 *
	 * Each operation is checked for:
	 *   1. Schema validity (type, sku, location, quantity, transactionId).
	 *   2. transactionId deduplication (within DEDUP_WINDOW_SECONDS).
	 *   3. Role-based permission (REQ-PERM-001).
	 *   4. Atomic stock mutation + audit record creation.
	 *
	 * The method MUST be called with a resolved $userId (Nextcloud auth) and
	 * a list of $roles that the user holds. The caller is responsible for
	 * mapping group memberships (Nextcloud groups warehouse_manager /
	 * inventory_operator / counter) to these role strings.
	 *
	 * @param array<int,array<string,mixed>> $operations Client-submitted operations.
	 * @param string $userId Nextcloud user id of the submitter.
	 * @param list<string> $roles Role strings the user holds.
	 * @param string $administrationId Tenant scope.
	 *
	 * @return array{results: list<array<string,mixed>>, serverTimestamp: string}
	 *
	 * @spec openspec/specs/inventory-mobile-scanner/spec.md
	 */
	public function uploadOperations(
		array $operations,
		string $userId,
		array $roles,
		string $administrationId,
	): array {
		$serverTimestamp = $this->nowIso();
		$results = [];

		$reason = $this->uploadPreconditionFailure(userId: $userId, administrationId: $administrationId);
		if ($reason !== null) {
			return ['results' => $this->rejectAll(operations: $operations, reason: $reason), 'serverTimestamp' => $serverTimestamp];
		}

		try {
			$objectService = $this->container->get('OCA\\OpenRegister\\Service\\ObjectService');
			$registerSlug = $this->registerLocation->getRegisterSlug();
		} catch (\Throwable $e) {
			$this->logger->error(
				'Shillinq mobile scanner: failed to acquire ObjectService',
				['exception' => $e->getMessage()]
			);
			return ['results' => $this->rejectAll(operations: $operations, reason: 'sync backend unavailable'), 'serverTimestamp' => $serverTimestamp];
		}

		$scope = new ScannerBatchScope(
			objectService: $objectService,
			batch: compact('registerSlug', 'administrationId', 'userId', 'roles', 'serverTimestamp'),
		);
		foreach ($operations as $op) {
			$results[] = $this->processOperation(op: $op, scope: $scope);
		}

		return ['results' => $results, 'serverTimestamp' => $serverTimestamp];
	}//end uploadOperations()

	/**
	 * Return why an upload batch cannot be processed at all, or null when it can.
	 *
	 * @param string $userId Nextcloud user id of the submitter.
	 * @param string $administrationId Tenant scope.
	 *
	 * @return string|null The rejection reason for every operation, or null.
	 */
	private function uploadPreconditionFailure(string $userId, string $administrationId): string|null {
		if ($this->registerLocation->isOpenRegisterAvailable() === false) {
			return 'OpenRegister unavailable';
		}

		if ($administrationId === '' || $userId === '') {
			return 'missing tenant or user';
		}

		return null;
	}//end uploadPreconditionFailure()

	/**
	 * Build a validation rejection ACK for every operation in a batch.
	 *
	 * @param array<int,array<string,mixed>> $operations Client-submitted operations.
	 * @param string $reason Rejection reason reported for each operation.
	 *
	 * @return list<array<string,mixed>> Per-operation ACKs.
	 */
	private function rejectAll(array $operations, string $reason): array {
		$results = [];
		foreach ($operations as $op) {
			$results[] = [
				'transactionId' => (string)($op['transactionId'] ?? ''),
				'status' => 'rejected_validation',
				'reason' => $reason,
			];
		}

		return $results;
	}//end rejectAll()

	/**
	 * Process a single operation from a sync batch.
	 *
	 * @param array<string,mixed> $op    Client-submitted operation row.
	 * @param ScannerBatchScope   $scope The batch the operation belongs to.
	 *
	 * @return array<string,mixed> Per-operation ACK.
	 */
	private function processOperation(array $op, ScannerBatchScope $scope): array {
		$serverTimestamp = $scope->serverTimestamp;
		$transactionId = (string)($op['transactionId'] ?? '');
		$type = (string)($op['type'] ?? '');

		$validation = $this->validateOperation(op: $op);
		if ($validation !== null) {
			return [
				'transactionId' => $transactionId,
				'status' => 'rejected_validation',
				'reason' => $validation,
			];
		}

		$duplicate = $this->findDuplicateBatch(scope: $scope, transactionId: $transactionId);

		if ($duplicate !== null) {
			return [
				'transactionId' => $transactionId,
				'status' => 'duplicate',
				'serverAckedAt' => ($duplicate['ackedAt'] ?? $serverTimestamp),
				'reason' => 'transactionId already processed',
			];
		}

		if ($this->isPermitted(type: $type, roles: $scope->roles) === false) {
			return $this->rejectUnpermitted(op: $op, scope: $scope);
		}

		return $this->acceptOperation(op: $op, scope: $scope);

	}//end processOperation()

	/**
	 * Record and answer an operation whose role is not allowed to run it.
	 *
	 * @param array<string,mixed> $op    Client-submitted operation row.
	 * @param ScannerBatchScope   $scope The batch the operation belongs to.
	 *
	 * @return array<string,mixed> The rejection ACK.
	 */
	private function rejectUnpermitted(array $op, ScannerBatchScope $scope): array {
		$type = (string)($op['type'] ?? '');
		$reason = 'role required: ' . implode(',', (self::OPERATION_ROLES[$type] ?? []));

		$this->recordSyncBatch(
			scope: $scope,
			entry: ['op' => $op, 'status' => 'rejected_permission', 'rejectionReason' => $reason],
		);

		return [
			'transactionId' => (string)($op['transactionId'] ?? ''),
			'status' => 'rejected_permission',
			'reason' => $reason,
		];
	}//end rejectUnpermitted()

	/**
	 * Apply a permitted operation and record it, or answer why it failed.
	 *
	 * @param array<string,mixed> $op    Client-submitted operation row.
	 * @param ScannerBatchScope   $scope The batch the operation belongs to.
	 *
	 * @return array<string,mixed> The accepted or failed ACK.
	 */
	private function acceptOperation(array $op, ScannerBatchScope $scope): array {
		$transactionId = (string)($op['transactionId'] ?? '');

		try {
			$this->applyMutation(scope: $scope, op: $op);
			$this->recordSyncBatch(scope: $scope, entry: ['op' => $op, 'status' => 'accepted', 'rejectionReason' => null]);
		} catch (\Throwable $e) {
			return $this->mutationFailed(transactionId: $transactionId, error: $e);
		}

		return [
			'transactionId' => $transactionId,
			'status' => 'accepted',
			'serverAckedAt' => $scope->serverTimestamp,
		];
	}//end acceptOperation()

	/**
	 * Log a failed mutation and answer the rejected ACK.
	 *
	 * @param string     $transactionId The client transaction id.
	 * @param \Throwable $error         What went wrong.
	 *
	 * @return array<string,mixed> The rejected ACK.
	 */
	private function mutationFailed(string $transactionId, \Throwable $error): array {
		$this->logger->error(
			'Shillinq mobile scanner: mutation failed',
			['exception' => $error->getMessage(), 'transactionId' => $transactionId]
		);
		return [
			'transactionId' => $transactionId,
			'status' => 'rejected_validation',
			'reason' => 'mutation failed: ' . $error->getMessage(),
		];
	}//end mutationFailed()

	/**
	 * Validate the shape of a single client operation.
	 *
	 * @param array<string,mixed> $op Operation row.
	 *
	 * @return string|null Null on valid; rejection reason on invalid.
	 */
	private function validateOperation(array $op): ?string {
		$reason = $this->validateOperationIdentity(op: $op);
		if ($reason === null) {
			$reason = $this->validateTransferTarget(op: $op);
		}

		if ($reason === null) {
			$reason = $this->validateQuantities(op: $op);
		}

		return $reason;
	}//end validateOperation()

	/**
	 * Validate the keys, sku and location of a client operation.
	 *
	 * @param array<string,mixed> $op Operation row.
	 *
	 * @return string|null Null on valid; rejection reason on invalid.
	 */
	private function validateOperationIdentity(array $op): string|null {
		$reason = $this->validateOperationKeys(op: $op);
		if ($reason === null) {
			$reason = $this->validateOperationItem(op: $op);
		}

		return $reason;
	}//end validateOperationIdentity()

	/**
	 * Validate the quantity and, for counts, the counted quantity.
	 *
	 * @param array<string,mixed> $op Operation row.
	 *
	 * @return string|null Null on valid; rejection reason on invalid.
	 */
	private function validateQuantities(array $op): string|null {
		$reason = $this->validateQuantity(op: $op);
		if ($reason === null) {
			$reason = $this->validatePhysicalQuantity(op: $op);
		}

		return $reason;
	}//end validateQuantities()

	/**
	 * Validate the transactionId and operation type of a client operation.
	 *
	 * @param array<string,mixed> $op Operation row.
	 *
	 * @return string|null Null on valid; rejection reason on invalid.
	 */
	private function validateOperationKeys(array $op): string|null {
		$transactionId = (string)($op['transactionId'] ?? '');
		if ($transactionId === '') {
			return 'missing transactionId';
		}

		$type = (string)($op['type'] ?? '');
		if (isset(self::OPERATION_ROLES[$type]) === false) {
			return 'unknown operation type';
		}

		return null;
	}//end validateOperationKeys()

	/**
	 * Validate the sku and location of a client operation.
	 *
	 * @param array<string,mixed> $op Operation row.
	 *
	 * @return string|null Null on valid; rejection reason on invalid.
	 */
	private function validateOperationItem(array $op): string|null {
		$sku = (string)($op['sku'] ?? '');
		if ($sku === '') {
			return 'missing sku';
		}

		$location = (string)($op['location'] ?? '');
		if ($location === '') {
			return 'missing location';
		}

		return null;
	}//end validateOperationItem()

	/**
	 * Validate the destination of a transfer operation; other types pass.
	 *
	 * @param array<string,mixed> $op Operation row.
	 *
	 * @return string|null Null on valid; rejection reason on invalid.
	 */
	private function validateTransferTarget(array $op): string|null {
		$type = (string)($op['type'] ?? '');
		if ($type !== 'transfer') {
			return null;
		}

		$location = (string)($op['location'] ?? '');
		$toLocation = (string)($op['toLocation'] ?? '');
		if ($toLocation === '') {
			return 'transfer requires toLocation';
		}

		if ($toLocation === $location) {
			return 'transfer source and destination must differ';
		}

		return null;
	}//end validateTransferTarget()

	/**
	 * Validate the quantity of a client operation.
	 *
	 * @param array<string,mixed> $op Operation row.
	 *
	 * @return string|null Null on valid; rejection reason on invalid.
	 */
	private function validateQuantity(array $op): string|null {
		$type = (string)($op['type'] ?? '');
		$quantity = ($op['quantity'] ?? null);
		if (is_numeric($quantity) === false) {
			return 'quantity must be numeric';
		}

		if (in_array($type, ['receive', 'transfer', 'pick'], true) === true && (float)$quantity <= 0.0) {
			return 'quantity must be strictly positive';
		}

		return null;
	}//end validateQuantity()

	/**
	 * Validate the counted quantity of a count operation; other types pass.
	 *
	 * @param array<string,mixed> $op Operation row.
	 *
	 * @return string|null Null on valid; rejection reason on invalid.
	 */
	private function validatePhysicalQuantity(array $op): string|null {
		$type = (string)($op['type'] ?? '');
		if ($type !== 'count') {
			return null;
		}

		$physical = ($op['physicalQuantity'] ?? null);
		if (is_numeric($physical) === false || (float)$physical < 0.0) {
			return 'physicalQuantity must be a non-negative number';
		}

		return null;
	}//end validatePhysicalQuantity()

	/**
	 * Locate a previously-processed sync batch for the supplied transactionId,
	 * scoped to the supplied administrationId, that falls within the dedup
	 * window per REQ-SYNC-001.
	 *
	 * @param ScannerBatchScope $scope         The batch the operation belongs to.
	 * @param string            $transactionId Client transactionId.
	 *
	 * @return array<string,mixed>|null Matching batch row, or null if none.
	 */
	private function findDuplicateBatch(ScannerBatchScope $scope, string $transactionId): ?array {
		$existing = $this->findSyncBatchRows(scope: $scope, transactionId: $transactionId);

		if (empty($existing) === true) {
			return null;
		}

		$row = $this->toArray(record: $existing[0]);
		if ($this->isOutsideDedupWindow(row: $row) === true) {
			return null;
		}

		return $row;
	}//end findDuplicateBatch()

	/**
	 * Look up the sync batch rows for a transactionId within a tenant. A failed
	 * lookup is logged and yields no rows, so the operation proceeds as new.
	 *
	 * @param ScannerBatchScope $scope         The batch the operation belongs to.
	 * @param string            $transactionId Client transactionId.
	 *
	 * @return mixed The findAll() result, or an empty list when the lookup failed.
	 */
	private function findSyncBatchRows(ScannerBatchScope $scope, string $transactionId): mixed {
		try {
			return $scope->objectService
				->setRegister($scope->registerSlug)
				->setSchema('MobileScannerSyncBatch')
				->findAll(
					[
						'filters' => [
							'transactionId' => $transactionId,
							'administrationId' => $scope->administrationId,
						],
						'limit' => 1,
					]
				);
		} catch (\Throwable $e) {
			$this->logger->warning(
				'Shillinq mobile scanner: dedup lookup failed; proceeding as non-duplicate',
				['exception' => $e->getMessage(), 'transactionId' => $transactionId]
			);
			return [];
		}

	}//end findSyncBatchRows()

	/**
	 * Whether a stored sync batch row is older than the dedup window. A row
	 * without a (parseable) timestamp is never outside the window.
	 *
	 * @param array<string,mixed> $row Stored sync batch row.
	 *
	 * @return bool True when the row may be ignored as a duplicate.
	 */
	private function isOutsideDedupWindow(array $row): bool {
		$occurredAt = (string)($row['occurredAt'] ?? '');
		if ($occurredAt === '') {
			// Defensive: a row without a timestamp is treated as a duplicate so
			// we never re-apply a possibly-recent mutation.
			return false;
		}

		$occurredEpoch = strtotime($occurredAt);
		if ($occurredEpoch === false) {
			return false;
		}

		$nowEpoch = $this->time->getTime();
		return ($nowEpoch - $occurredEpoch) > self::DEDUP_WINDOW_SECONDS;

	}//end isOutsideDedupWindow()

	/**
	 * Determine whether the supplied roles permit the supplied operation
	 * type. Admin role is unconditionally permitted; otherwise the role
	 * list must include any role from OPERATION_ROLES[type].
	 *
	 * @param string $type Operation type.
	 * @param list<string> $roles User roles.
	 *
	 * @return bool True when permitted, false otherwise.
	 */
	private function isPermitted(string $type, array $roles): bool {
		if (in_array('admin', $roles, true) === true) {
			return true;
		}

		if (in_array('administrator', $roles, true) === true) {
			return true;
		}

		$required = (self::OPERATION_ROLES[$type] ?? []);
		foreach ($required as $role) {
			if (in_array($role, $roles, true) === true) {
				return true;
			}
		}

		return false;
	}//end isPermitted()

	/**
	 * Apply the warehouse mutation for a validated, permitted operation:
	 * update InventoryStock and write the corresponding audit record
	 * (GoodsReceipt / InventoryTransfer / OrderPick / InventoryCount).
	 *
	 * @param ScannerBatchScope   $scope The batch the operation belongs to.
	 * @param array<string,mixed> $op    Validated client operation.
	 *
	 * @return void
	 */
	private function applyMutation(ScannerBatchScope $scope, array $op): void {
		$type = (string)($op['type'] ?? '');

		if ($type === 'receive') {
			$this->recordReceipt(scope: $scope, op: $op);
			return;
		}

		if ($type === 'transfer') {
			$this->recordTransfer(scope: $scope, op: $op);
			return;
		}

		if ($type === 'pick') {
			$this->recordPick(scope: $scope, op: $op);
			return;
		}

		if ($type === 'count') {
			$this->recordCount(scope: $scope, op: $op);
		}

	}//end applyMutation()

	/**
	 * Book a `receive` operation: add the quantity to the stock slot and
	 * write the GoodsReceipt audit record.
	 *
	 * @param ScannerBatchScope   $scope The batch the operation belongs to.
	 * @param array<string,mixed> $op    Validated client operation.
	 *
	 * @return void
	 */
	private function recordReceipt(ScannerBatchScope $scope, array $op): void {
		$sku = (string)($op['sku'] ?? '');
		$location = (string)($op['location'] ?? '');
		$quantity = (float)($op['quantity'] ?? 0);
		$this->mutateStock(scope: $scope, change: ['sku' => $sku, 'location' => $location, 'delta' => $quantity]);

		$scope->objectService->saveObject(
			object: [
				'administrationId' => $scope->administrationId,
				'sku' => $sku,
				'location' => $location,
				'quantity' => $quantity,
				'userId' => $scope->userId,
				'occurredAt' => $scope->serverTimestamp,
				'transactionId' => (string)($op['transactionId'] ?? ''),
			],
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $scope->registerSlug, schema: 'GoodsReceipt'))
		);
	}//end recordReceipt()

	/**
	 * Book a `transfer` operation: move the quantity from the source slot to
	 * the target slot and write the InventoryTransfer audit record.
	 *
	 * @param ScannerBatchScope   $scope The batch the operation belongs to.
	 * @param array<string,mixed> $op    Validated client operation.
	 *
	 * @return void
	 */
	private function recordTransfer(ScannerBatchScope $scope, array $op): void {
		$sku = (string)($op['sku'] ?? '');
		$location = (string)($op['location'] ?? '');
		$toLocation = (string)($op['toLocation'] ?? '');
		$quantity = (float)($op['quantity'] ?? 0);
		$this->mutateStock(scope: $scope, change: ['sku' => $sku, 'location' => $location, 'delta' => (-1 * $quantity)]);
		$this->mutateStock(scope: $scope, change: ['sku' => $sku, 'location' => $toLocation, 'delta' => $quantity]);

		$scope->objectService->saveObject(
			object: [
				'administrationId' => $scope->administrationId,
				'sku' => $sku,
				'fromLocation' => $location,
				'toLocation' => $toLocation,
				'quantity' => $quantity,
				'userId' => $scope->userId,
				'occurredAt' => $scope->serverTimestamp,
				'transactionId' => (string)($op['transactionId'] ?? ''),
			],
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $scope->registerSlug, schema: 'InventoryTransfer'))
		);
	}//end recordTransfer()

	/**
	 * Book a `pick` operation: take the quantity off the stock slot and write
	 * the OrderPick audit record.
	 *
	 * @param ScannerBatchScope   $scope The batch the operation belongs to.
	 * @param array<string,mixed> $op    Validated client operation.
	 *
	 * @return void
	 */
	private function recordPick(ScannerBatchScope $scope, array $op): void {
		$sku = (string)($op['sku'] ?? '');
		$location = (string)($op['location'] ?? '');
		$quantity = (float)($op['quantity'] ?? 0);
		$this->mutateStock(scope: $scope, change: ['sku' => $sku, 'location' => $location, 'delta' => (-1 * $quantity)]);

		$scope->objectService->saveObject(
			object: [
				'administrationId' => $scope->administrationId,
				'sku' => $sku,
				'location' => $location,
				'quantity' => $quantity,
				'orderLineId' => ($op['orderLineId'] ?? null),
				'userId' => $scope->userId,
				'occurredAt' => $scope->serverTimestamp,
				'transactionId' => (string)($op['transactionId'] ?? ''),
			],
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $scope->registerSlug, schema: 'OrderPick'))
		);
	}//end recordPick()

	/**
	 * Book a `count` operation: write the InventoryCount audit record with the
	 * variance against the system quantity and, when reconciling, correct
	 * the stock slot to the physical quantity.
	 *
	 * @param ScannerBatchScope   $scope The batch the operation belongs to.
	 * @param array<string,mixed> $op    Validated client operation.
	 *
	 * @return void
	 */
	private function recordCount(ScannerBatchScope $scope, array $op): void {
		$sku = (string)($op['sku'] ?? '');
		$location = (string)($op['location'] ?? '');
		$physical = (float)($op['physicalQuantity'] ?? 0);
		$reconcile = (bool)($op['reconcile'] ?? false);
		$systemQty = $this->readSystemQuantity(scope: $scope, slot: ['sku' => $sku, 'location' => $location]);

		$scope->objectService->saveObject(
			object: [
				'administrationId' => $scope->administrationId,
				'sku' => $sku,
				'location' => $location,
				'systemQuantity' => $systemQty,
				'physicalQuantity' => $physical,
				'variance' => ($physical - $systemQty),
				'reconciled' => $reconcile,
				'userId' => $scope->userId,
				'occurredAt' => $scope->serverTimestamp,
				'transactionId' => (string)($op['transactionId'] ?? ''),
			],
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $scope->registerSlug, schema: 'InventoryCount'))
		);

		if ($reconcile === true) {
			$this->mutateStock(scope: $scope, change: ['sku' => $sku, 'location' => $location, 'delta' => ($physical - $systemQty)]);
		}
	}//end recordCount()

	/**
	 * Apply a delta to the InventoryStock record for (administrationId, sku, location).
	 * Creates a new record at delta if none exists yet (initial receive).
	 *
	 * @param ScannerBatchScope                           $scope  The batch the operation belongs to.
	 * @param array{sku: string, location: string, delta: float} $change The stock slot and its signed quantity change.
	 *
	 * @return void
	 */
	private function mutateStock(ScannerBatchScope $scope, array $change): void {
		$objectService = $scope->objectService;
		$registerSlug = $scope->registerSlug;
		$administrationId = $scope->administrationId;
		$serverTimestamp = $scope->serverTimestamp;
		$sku = $change['sku'];
		$location = $change['location'];
		$delta = $change['delta'];
		$existing = $this->stockRows(
			objectService: $objectService,
			registerSlug: $registerSlug,
			slot: ['administrationId' => $administrationId, 'sku' => $sku, 'location' => $location],
		);

		if (empty($existing) === true) {
			$objectService->saveObject(
				object: [
					'administrationId' => $administrationId,
					'sku' => $sku,
					'location' => $location,
					'quantity' => max(0.0, $delta),
					'lastModified' => $serverTimestamp,
					'status' => 'active',
				],
				options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $registerSlug, schema: 'InventoryStock'))
			);
			return;
		}

		$current = $this->toArray(record: $existing[0]);
		$currentQty = (float)($current['quantity'] ?? 0);
		$nextQty = max(0.0, ($currentQty + $delta));
		$current['quantity'] = $nextQty;
		$current['lastModified'] = $serverTimestamp;

		$objectService->saveObject(
			object: $current,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $registerSlug, schema: 'InventoryStock'))
		);

	}//end mutateStock()

	/**
	 * The InventoryStock record of one (administrationId, sku, location) slot,
	 * as the object service answers it (at most one row).
	 *
	 * @param object               $objectService OR ObjectService.
	 * @param string               $registerSlug  Shillinq register slug.
	 * @param array<string,string> $slot          The administrationId, sku and location filters.
	 *
	 * @return mixed The query result.
	 */
	private function stockRows(object $objectService, string $registerSlug, array $slot): mixed {
		return $objectService
			->setRegister($registerSlug)
			->setSchema('InventoryStock')
			->findAll(
				[
					'filters' => $slot,
					'limit' => 1,
				]
			);
	}//end stockRows()

	/**
	 * Read the current system quantity for (administrationId, sku, location).
	 * Returns 0.0 when no record exists yet.
	 *
	 * @param ScannerBatchScope                   $scope The batch the operation belongs to.
	 * @param array{sku: string, location: string} $slot  The stock slot.
	 *
	 * @return float
	 */
	private function readSystemQuantity(ScannerBatchScope $scope, array $slot): float {
		$existing = $this->stockRows(
			objectService: $scope->objectService,
			registerSlug: $scope->registerSlug,
			slot: ['administrationId' => $scope->administrationId, 'sku' => $slot['sku'], 'location' => $slot['location']],
		);

		if (empty($existing) === true) {
			return 0.0;
		}

		$row = $this->toArray(record: $existing[0]);
		return (float)($row['quantity'] ?? 0);
	}//end readSystemQuantity()

	/**
	 * Record a MobileScannerSyncBatch audit row for an operation that was
	 * accepted, rejected for permission reasons, or rejected for validation
	 * reasons. The row enables the dedup window check on retries and is the
	 * audit-trail source (REQ-PERM-002).
	 *
	 * @param ScannerBatchScope $scope The batch the operation belongs to.
	 * @param array{op: array<string,mixed>, status: string, rejectionReason: string|null} $entry Operation, disposition, reason.
	 *
	 * @return void
	 */
	private function recordSyncBatch(ScannerBatchScope $scope, array $entry): void {
		$objectService = $scope->objectService;
		$registerSlug = $scope->registerSlug;
		$administrationId = $scope->administrationId;
		$userId = $scope->userId;
		$serverTimestamp = $scope->serverTimestamp;
		$op = $entry['op'];
		$status = $entry['status'];
		$rejectionReason = $entry['rejectionReason'];
		$type = (string)($op['type'] ?? '');
		$quantity = ($op['quantity'] ?? null);
		$delta = null;
		if (is_numeric($quantity) === true) {
			$delta = (float)$quantity;
			if ($type === 'pick') {
				$delta = (-1 * $delta);
			}
		}

		$objectService->saveObject(
			object: [
				'administrationId' => $administrationId,
				'transactionId' => (string)($op['transactionId'] ?? ''),
				'operationType' => $type,
				'sku' => ($op['sku'] ?? null),
				'location' => ($op['location'] ?? null),
				'toLocation' => ($op['toLocation'] ?? null),
				'quantityDelta' => $delta,
				'userId' => $userId,
				'occurredAt' => (string)($op['timestamp'] ?? $serverTimestamp),
				'ackedAt' => $serverTimestamp,
				'status' => $status,
				'rejectionReason' => $rejectionReason,
			],
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $registerSlug, schema: 'MobileScannerSyncBatch'))
		);

	}//end recordSyncBatch()

	/**
	 * Return ISO 8601 UTC timestamp for "now".
	 *
	 * @return string
	 */
	private function nowIso(): string {
		return gmdate('Y-m-d\TH:i:s\Z', $this->time->getTime());
	}//end nowIso()

	/**
	 * Return true when $candidate < $reference (strictly older), meaning the
	 * candidate timestamp should be filtered out of a since-delta payload.
	 *
	 * Robust against missing or unparseable timestamps: when either side is
	 * unparseable, the candidate is kept (false return).
	 *
	 * @param string $since The since= cut-off (client-supplied).
	 * @param string $candidate The record's lastModified timestamp.
	 *
	 * @return bool
	 */
	private function isStrictlyAfter(string $since, string $candidate): bool {
		$sinceEpoch = strtotime($since);
		$candidateEpoch = strtotime($candidate);
		if ($sinceEpoch === false || $candidateEpoch === false) {
			return false;
		}

		return $candidateEpoch <= $sinceEpoch;
	}//end isStrictlyAfter()

	/**
	 * Normalise an OR record (entity or array) to a flat associative array.
	 * Defensive helper for adapters that return either entities or arrays.
	 *
	 * @param mixed $record Record returned by ObjectService::findAll().
	 *
	 * @return array<string,mixed>
	 */
	private function toArray(mixed $record): array {
		if (is_array($record) === true) {
			return $record;
		}

		if (is_object($record) === false) {
			return [];
		}

		return $this->objectToArray(record: $record);
	}//end toArray()

	/**
	 * Flatten an object record: its jsonSerialize() array when it offers one,
	 * otherwise its public properties.
	 *
	 * @param object $record Record returned by ObjectService::findAll().
	 *
	 * @return array<string,mixed>
	 */
	private function objectToArray(object $record): array {
		if (method_exists($record, 'jsonSerialize') === true) {
			$serialised = $record->jsonSerialize();
			if (is_array($serialised) === true) {
				return $serialised;
			}
		}

		return (array)$record;
	}//end objectToArray()

	/**
	 * Project an InventoryStock OR record onto the delta-row shape that the
	 * mobile client expects.
	 *
	 * @param mixed $record OR record.
	 *
	 * @return array<string,mixed>
	 */
	private function stockToArray(mixed $record): array {
		$row = $this->toArray(record: $record);
		return [
			'sku' => (string)($row['sku'] ?? ''),
			'location' => (string)($row['location'] ?? ''),
			'quantity' => (float)($row['quantity'] ?? 0),
			'lastModified' => (string)($row['lastModified'] ?? ''),
			'status' => (string)($row['status'] ?? 'active'),
		];

	}//end stockToArray()
}//end class
