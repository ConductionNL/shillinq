<?php

/**
 * Period Close Service
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Tier-2 guided period-close orchestration (REQ-PC-002, REQ-PC-006, REQ-PC-008).
 * Drives the open → closing → closed → audit-locked lifecycle on PeriodClose
 * records through the real OpenRegister ObjectService API (find / findAll /
 * saveObject) and enforces the role gates server-side:
 *
 *  - period-closer: startClose (open → closing), close (closing → closed),
 *    reopen (closed → open)
 *  - auditor: lockForAudit (closed → audit-locked, irreversible)
 *
 * Role membership is resolved from Nextcloud groups (IGroupManager) named after
 * the role; the Nextcloud admin group always satisfies every gate (REQ-PC-008).
 * Reopen preserves the original close timestamp + actor in reopenedHistory and
 * requires a non-empty close reason. audit-locked is terminal — no transition
 * leaves it.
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
 * @spec openspec/changes/archive/2026-06-14-bookkeeping-period-close/tasks.md#task-7
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service;

use DateTimeImmutable;
use DateTimeInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Shillinq\Kernel\Contracts\PeriodCloseServiceInterface;
use OCA\Shillinq\Support\RegisterSlug;
use OCA\Shillinq\Util\ObjectIdentifier;
use OCP\IAppConfig;
use OCP\IGroupManager;
use Psr\Log\LoggerInterface;
use OCA\Shillinq\Kernel\Exception\PeriodCloseException;

/**
 * Orchestrates the PeriodClose lifecycle with server-side role enforcement.
 *
 * @spec openspec/changes/archive/2026-06-14-bookkeeping-period-close/tasks.md#task-7
 */
class PeriodCloseService implements PeriodCloseServiceInterface {

	/**
	 * Thrown-status sentinel for an invalid lifecycle state.
	 *
	 * @var string
	 */
	public const ERR_INVALID_STATE = 'invalid-state';

	/**
	 * Construct the service.
	 *
	 * @param IAppConfig $appConfig App config for the register slug.
	 * @param IGroupManager $groupManager Group manager for role resolution.
	 * @param SuspenseAgeingService $suspenseAgeing Suspense worklist ageing (close blocker, REQ-PCG-003).
	 * @param LoggerInterface $logger Logger for diagnostics.
	 * @param ObjectServiceInterface $objectService OpenRegister's object service, injected per ADR-083.
	 * @param LeaseDisclosureService|null $leaseDisclosures Stores the period's IFRS 16 disclosure table on close (REQ-LD-008).
	 * @param ExemptLeaseExpenseBooking|null $exemptLeaseExpense Books the exempt-lease expense of each month before the close (REQ-LE-006).
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly IGroupManager $groupManager,
		private readonly SuspenseAgeingService $suspenseAgeing,
		private readonly LoggerInterface $logger,
		private readonly ObjectServiceInterface $objectService,
		private readonly ?LeaseDisclosureService $leaseDisclosures = null,
		private readonly ?ExemptLeaseExpenseBooking $exemptLeaseExpense = null,
	) {
	}//end __construct()

	/**
	 * Fetch a PeriodClose record by id, scoped to an administration (REQ-PC-005).
	 *
	 * @param string $periodId The PeriodClose record id (uuid) or business periodId.
	 * @param string $administrationId The administration the caller is scoped to (REQ-PC-008).
	 *
	 * @return array<string,mixed>|null The record, or null when not found / out of scope.
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookkeeping-period-close/tasks.md#task-7
	 */
	public function getPeriodForClose(string $periodId, string $administrationId): ?array {
		$record = $this->find(periodId: $periodId, administrationId: $administrationId);
		if ($record === null) {
			return null;
		}

		return $record;
	}//end getPeriodForClose()

	/**
	 * Start the guided close for a period: open → closing (REQ-PC-002, REQ-PC-008).
	 *
	 * @param string $periodId The PeriodClose id or business periodId.
	 * @param string $administrationId The caller's administration scope.
	 * @param string $userId The acting user id.
	 *
	 * @return array<string,mixed> The updated record.
	 *
	 * @throws PeriodCloseException On a forbidden / not-found / invalid-state error.
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookkeeping-period-close/tasks.md#task-7
	 */
	public function startClose(string $periodId, string $administrationId, string $userId): array {
		$record = $this->requirePeriod(periodId: $periodId, administrationId: $administrationId);
		$this->requireRole(userId: $userId, role: 'period-closer');
		$this->requireState(record: $record, expected: 'open');

		$record['state'] = 'closing';

		return $this->persist(record: $record);
	}//end startClose()

	/**
	 * Close a period: closing → closed (REQ-PC-002, REQ-PC-008).
	 *
	 * Enforces the period-closer role, the closing state, and the mandatory
	 * checklist (AP / AR items resolved). Stamps closedAt / closedBy.
	 *
	 * @param string $periodId The PeriodClose id or business periodId.
	 * @param string $administrationId The caller's administration scope.
	 * @param string $userId The acting user id.
	 *
	 * @return array<string,mixed> The updated record.
	 *
	 * @throws PeriodCloseException On a forbidden / not-found / invalid-state / validation error.
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookkeeping-period-close/tasks.md#task-7
	 */
	public function closePeriod(string $periodId, string $administrationId, string $userId): array {
		$record = $this->requirePeriod(periodId: $periodId, administrationId: $administrationId);
		$this->requireRole(userId: $userId, role: 'period-closer');

		$this->assertClosable(record: $record);
		$this->assertSuspenseCleared(record: $record, administrationId: $administrationId);
		$this->bookExemptLeaseExpense(record: $record, administrationId: $administrationId);

		$record = $this->markClosed(record: $record, userId: $userId, periodId: $periodId);

		$closed = $this->persist(record: $record);
		$this->storeLeaseDisclosures(record: $closed, administrationId: $administrationId, periodId: $periodId);

		return $closed;
	}//end closePeriod()

	/**
	 * Allow close from open (atomic open → closing → closed) or from closing,
	 * once the mandatory checklist is resolved.
	 *
	 * @param array<string,mixed> $record The PeriodClose record.
	 *
	 * @return void
	 *
	 * @throws PeriodCloseException On an invalid state or an unresolved checklist.
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookkeeping-period-close/tasks.md#task-7
	 */
	private function assertClosable(array $record): void {
		$this->assertClosableState(state: (string)($record['state'] ?? ''));

		if ($this->mandatoryChecklistResolved(record: $record) === false) {
			throw new PeriodCloseException(
				message: 'All mandatory checklist items (AP, AR) must be resolved before close',
				status: self::ERR_VALIDATION
			);
		}
	}//end assertClosable()

	/**
	 * Refuse an audit-locked period, then any state other than open or closing.
	 *
	 * @param string $state The period's current state.
	 *
	 * @return void
	 *
	 * @throws PeriodCloseException When the period cannot be closed from this state.
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookkeeping-period-close/tasks.md#task-7
	 */
	private function assertClosableState(string $state): void {
		$this->refuseAuditLocked(state: $state);
		if (in_array($state, ['open', 'closing'], true) === false) {
			throw new PeriodCloseException(
				message: 'Period is not in a closable state',
				status: self::ERR_INVALID_STATE
			);
		}
	}//end assertClosableState()

	/**
	 * Payment-control-guards REQ-PCG-003: block the close while the
	 * bank-reconciliation suspense worklist is non-empty (unmatched /
	 * routed-to-suspense bank items). Scoped to the period's own
	 * administration, falling back to the caller's scope.
	 *
	 * @param array<string,mixed> $record The PeriodClose record.
	 * @param string $administrationId The caller's administration scope.
	 *
	 * @return void
	 *
	 * @throws PeriodCloseException While suspense items remain or the worklist cannot be read.
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookkeeping-period-close/tasks.md#task-7
	 */
	private function assertSuspenseCleared(array $record, string $administrationId): void {
		$suspenseScope = (string)($record['administrationId'] ?? $administrationId);
		if ($this->hasSuspenseItems(suspenseScope: $suspenseScope) === true) {
			$summary = $this->suspenseAgeing->agedUnmatchedItems(administrationId: $suspenseScope);
			throw new PeriodCloseException(
				message: sprintf(
					'Cannot close the period: %d unmatched bank/suspense item(s) remain (oldest %d day(s) outstanding). '
						. 'Match, route or resolve every suspense item before closing.',
					$summary['count'],
					$summary['oldestDaysOutstanding']
				),
				status: self::ERR_VALIDATION
			);
		}
	}//end assertSuspenseCleared()

	/**
	 * Whether the suspense worklist holds unresolved items. Fail closed: an
	 * unreadable worklist blocks the close rather than being treated as empty.
	 *
	 * @param string $suspenseScope The administration to check.
	 *
	 * @return bool
	 *
	 * @throws PeriodCloseException When the worklist cannot be verified.
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookkeeping-period-close/tasks.md#task-7
	 */
	private function hasSuspenseItems(string $suspenseScope): bool {
		try {
			return $this->suspenseAgeing->hasUnresolvedItems(administrationId: $suspenseScope);
		} catch (\Throwable $e) {
			$this->logger->error(
				'PeriodCloseService: suspense worklist could not be verified — blocking close (fail-closed)',
				['administrationId' => $suspenseScope, 'exception' => $e->getMessage()]
			);
			throw new PeriodCloseException(
				message: 'Cannot close the period: the bank-reconciliation suspense worklist could not be verified (fail-closed). '
					. 'Retry once the reconciliation data is available.',
				status: self::ERR_VALIDATION
			);
		}
	}//end hasSuspenseItems()

	/**
	 * Stamp the record closed and log it.
	 *
	 * @param array<string,mixed> $record The PeriodClose record.
	 * @param string $userId The acting user id.
	 * @param string $periodId The requested period id (for the log).
	 *
	 * @return array<string,mixed> The closed record.
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookkeeping-period-close/tasks.md#task-7
	 */
	private function markClosed(array $record, string $userId, string $periodId): array {
		$record['state'] = 'closed';
		$record['closedAt'] = $this->now();
		$record['closedBy'] = $userId;

		$this->logger->info(
			'PeriodCloseService: period closed',
			['periodId' => ($record['periodId'] ?? $periodId), 'closedBy' => $userId]
		);

		return $record;
	}//end markClosed()

	/**
	 * Store the closed period's IFRS 16 disclosure table (REQ-LD-008).
	 *
	 * The close itself is already saved: a disclosure that cannot be written is
	 * logged, not allowed to report the close as failed. Closing the period again
	 * after a reopen writes the table again.
	 *
	 * @param array<string,mixed> $record           The closed period.
	 * @param string              $administrationId The caller's administration scope.
	 * @param string              $periodId         The id the close was asked for.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-24-reporting-ifrs-calculations/specs/bookkeeping-lease-disclosures/spec.md
	 */
	private function storeLeaseDisclosures(array $record, string $administrationId, string $periodId): void {
		if ($this->leaseDisclosures === null) {
			return;
		}

		$administration = (string)($record['administrationId'] ?? $administrationId);
		$period = (string)($record['periodId'] ?? $periodId);
		try {
			$this->leaseDisclosures->materialiseForPeriod(administrationId: $administration, fiscalPeriod: $period);
		} catch (\Throwable $e) {
			$this->logger->error(
				'PeriodCloseService: the lease disclosure table could not be stored for the closed period',
				['administrationId' => $administration, 'periodId' => $period, 'exception' => $e->getMessage()]
			);
		}
	}//end storeLeaseDisclosures()

	/**
	 * Book each month's expense of the administration's exempt leases before the period closes (REQ-LE-006).
	 *
	 * A lease without its expense account refuses the close with the error the spec names,
	 * so the operator creates the account and closes again.
	 *
	 * @param array<string,mixed> $record           The period being closed.
	 * @param string              $administrationId The administration scope.
	 *
	 * @return void
	 *
	 * @throws PeriodCloseException When an exempt lease has no expense account.
	 *
	 * @spec openspec/specs/bookkeeping-lease-exemptions/spec.md#req-le-006-exempt-lease-gl-postings-shall-use-dedicated-account-subtypes
	 */
	private function bookExemptLeaseExpense(array $record, string $administrationId): void {
		$months = $this->closingMonths(record: $record);
		if ($this->exemptLeaseExpense === null || $months === []) {
			return;
		}

		$administration = (string)($record['administrationId'] ?? $administrationId);
		try {
			foreach ($months as $month) {
				$this->exemptLeaseExpense->bookMonth(administrationId: $administration, month: $month);
			}
		} catch (ExemptLeaseAccountMissingException $e) {
			throw new PeriodCloseException(message: 'Cannot close the period: '.$e->getMessage(), status: self::ERR_VALIDATION);
		}
	}//end bookExemptLeaseExpense()

	/**
	 * The months, as Y-m, from the period's start to its end; none when either date is missing or they are reversed.
	 *
	 * @param array<string,mixed> $record The PeriodClose record.
	 *
	 * @return list<string>
	 */
	private function closingMonths(array $record): array {
		$start = substr((string)($record['startDate'] ?? ''), 0, 7);
		$end   = substr((string)($record['endDate'] ?? ''), 0, 7);
		if ($start === '' || $end === '' || $start > $end) {
			return [];
		}

		$months = [];
		for ($month = $start; $month <= $end; $month = date('Y-m', strtotime($month.'-01 +1 month'))) {
			$months[] = $month;
		}

		return $months;
	}//end closingMonths()

	/**
	 * Reopen a closed period: closed → open (REQ-PC-006, REQ-PC-008).
	 *
	 * Requires the period-closer role and a non-empty close reason. Appends the
	 * original close timestamp + actor to reopenedHistory and clears closedAt /
	 * closedBy. An audit-locked period cannot be reopened.
	 *
	 * @param string $periodId The PeriodClose id or business periodId.
	 * @param string $administrationId The caller's administration scope.
	 * @param string $closeReason The audit-trailed reopen reason (non-empty).
	 * @param string $userId The acting user id.
	 *
	 * @return array<string,mixed> The updated record.
	 *
	 * @throws PeriodCloseException On a forbidden / not-found / invalid-state / validation error.
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookkeeping-period-close/tasks.md#task-7
	 */
	public function reopenPeriod(string $periodId, string $administrationId, string $closeReason, string $userId): array {
		$record = $this->requirePeriod(periodId: $periodId, administrationId: $administrationId);
		$this->requireRole(userId: $userId, role: 'period-closer');
		$this->requireState(record: $record, expected: 'closed');

		$reason = trim($closeReason);
		if ($reason === '') {
			throw new PeriodCloseException(
				message: 'A close reason is required to reopen a period',
				status: self::ERR_VALIDATION
			);
		}

		$history = ($record['reopenedHistory'] ?? []);
		if (is_array($history) === false) {
			$history = [];
		}

		$history[] = [
			'closedAt' => ($record['closedAt'] ?? null),
			'closedBy' => ($record['closedBy'] ?? null),
			'reopenedAt' => $this->now(),
			'reopenedBy' => $userId,
			'closeReason' => $reason,
		];

		$record['state'] = 'open';
		$record['reopenedHistory'] = $history;
		$record['closeReason'] = $reason;
		$record['closedAt'] = null;
		$record['closedBy'] = null;

		$this->logger->info(
			'PeriodCloseService: period reopened',
			['periodId' => ($record['periodId'] ?? $periodId), 'reopenedBy' => $userId]
		);

		return $this->persist(record: $record);
	}//end reopenPeriod()

	/**
	 * Audit-lock a closed period: closed → audit-locked, irreversible (REQ-PC-002, REQ-PC-008).
	 *
	 * Requires the auditor role and the closed state. Stamps auditLockedAt /
	 * auditLockedBy. The audit-locked state is terminal.
	 *
	 * @param string $periodId The PeriodClose id or business periodId.
	 * @param string $administrationId The caller's administration scope.
	 * @param string $userId The acting auditor's user id.
	 *
	 * @return array<string,mixed> The updated record.
	 *
	 * @throws PeriodCloseException On a forbidden / not-found / invalid-state error.
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookkeeping-period-close/tasks.md#task-7
	 */
	public function lockForAudit(string $periodId, string $administrationId, string $userId): array {
		$record = $this->requirePeriod(periodId: $periodId, administrationId: $administrationId);
		$this->requireRole(userId: $userId, role: 'auditor');
		$this->requireState(record: $record, expected: 'closed');

		$record['state'] = 'audit-locked';
		$record['auditLockedAt'] = $this->now();
		$record['auditLockedBy'] = $userId;

		$this->logger->info(
			'PeriodCloseService: period audit-locked',
			['periodId' => ($record['periodId'] ?? $periodId), 'auditLockedBy' => $userId]
		);

		return $this->persist(record: $record);
	}//end lockForAudit()

	/**
	 * Whether every mandatory (AP / AR) checklist item on the record is resolved.
	 *
	 * @param array<string,mixed> $record The PeriodClose record.
	 *
	 * @return bool True when all mandatory items are resolved (or none exist).
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookkeeping-period-close/tasks.md#task-7
	 */
	public function mandatoryChecklistResolved(array $record): bool {
		$items = ($record['taskChecklistItems'] ?? []);
		if (is_array($items) === false) {
			return true;
		}

		foreach ($items as $item) {
			if (is_array($item) === false) {
				continue;
			}

			$category = (string)($item['category'] ?? '');
			if (in_array($category, ['ap', 'ar'], true) === false) {
				continue;
			}

			if (($item['resolved'] ?? false) !== true) {
				return false;
			}
		}

		return true;
	}//end mandatoryChecklistResolved()

	/**
	 * Resolve the period record or throw a not-found error (REQ-PC-008 scoping).
	 *
	 * @param string $periodId The PeriodClose id or business periodId.
	 * @param string $administrationId The administration scope.
	 *
	 * @return array<string,mixed> The record.
	 *
	 * @throws PeriodCloseException When the record does not exist in scope.
	 */
	private function requirePeriod(string $periodId, string $administrationId): array {
		$record = $this->find(periodId: $periodId, administrationId: $administrationId);
		if ($record === null) {
			throw new PeriodCloseException(
				message: 'Period not found',
				status: self::ERR_NOT_FOUND
			);
		}

		return $record;
	}//end requirePeriod()

	/**
	 * Refuse every transition out of the terminal audit-locked state (REQ-PC-008).
	 *
	 * @param string $state The period's current state.
	 *
	 * @return void
	 *
	 * @throws PeriodCloseException When the period is audit-locked.
	 */
	private function refuseAuditLocked(string $state): void {
		if ($state === 'audit-locked') {
			throw new PeriodCloseException(
				message: 'An audit-locked period is immutable',
				status: self::ERR_INVALID_STATE
			);
		}
	}//end refuseAuditLocked()

	/**
	 * Throw unless the record is in the expected state.
	 *
	 * @param array<string,mixed> $record The PeriodClose record.
	 * @param string $expected The required current state.
	 *
	 * @return void
	 *
	 * @throws PeriodCloseException When the state does not match.
	 */
	private function requireState(array $record, string $expected): void {
		$this->refuseAuditLocked(state: (string)($record['state'] ?? ''));
		if ((string)($record['state'] ?? '') !== $expected) {
			throw new PeriodCloseException(
				message: 'Period is not in the required state (' . $expected . ')',
				status: self::ERR_INVALID_STATE
			);
		}

	}//end requireState()

	/**
	 * Throw unless the user holds the given role (or is a Nextcloud admin).
	 *
	 * Role membership maps to a Nextcloud group of the same name (REQ-PC-008).
	 *
	 * @param string $userId The acting user id.
	 * @param string $role The required role (period-closer / auditor).
	 *
	 * @return void
	 *
	 * @throws PeriodCloseException When the user lacks the role.
	 */
	private function requireRole(string $userId, string $role): void {
		if ($this->hasRole(userId: $userId, role: $role) === false) {
			$this->logger->warning(
				'PeriodCloseService: role check denied',
				['userId' => $userId, 'role' => $role]
			);
			throw new PeriodCloseException(
				message: 'You do not have permission to perform this action',
				status: self::ERR_FORBIDDEN
			);
		}

	}//end requireRole()

	/**
	 * Whether the user is in the role group or the Nextcloud admin group.
	 *
	 * @param string $userId The user id.
	 * @param string $role The role / group id.
	 *
	 * @return bool True when authorised.
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookkeeping-period-close/tasks.md#task-7
	 */
	public function hasRole(string $userId, string $role): bool {
		if ($userId === '') {
			return false;
		}

		if ($this->groupManager->isAdmin($userId) === true) {
			return true;
		}

		return $this->groupManager->isInGroup($userId, $role);
	}//end hasRole()

	/**
	 * Find a PeriodClose by record id or business periodId, scoped to an administration.
	 *
	 * @param string $periodId The PeriodClose record id (uuid) or business periodId.
	 * @param string $administrationId The administration scope (REQ-PC-008).
	 *
	 * @return array<string,mixed>|null The record, or null when not found.
	 */
	private function find(string $periodId, string $administrationId): ?array {
		$register = $this->register();

		$found = $this->findByBusinessPeriod(register: $register, periodId: $periodId, administrationId: $administrationId);
		if ($found !== null) {
			return $found;
		}

		return $this->findByRecordId(register: $register, periodId: $periodId, administrationId: $administrationId);
	}//end find()

	/**
	 * Match on the business periodId within the administration (the common
	 * case: the UI/route carries the business period identifier).
	 *
	 * @param string $register The register slug.
	 * @param string $periodId The business periodId.
	 * @param string $administrationId The administration scope ('' for none).
	 *
	 * @return array<string,mixed>|null The record, or null when not found.
	 */
	private function findByBusinessPeriod(string $register, string $periodId, string $administrationId): array|null {
		$filters = ['periodId' => $periodId];
		if ($administrationId !== '') {
			$filters['administrationId'] = $administrationId;
		}

		$found = $this->objectService
			->setRegister($register)
			->setSchema('FiscalPeriod')
			->findAll(['filters' => $filters, 'limit' => 1]);

		if ($found !== []) {
			return $this->normaliseRow(row: $found[0]);
		}

		return null;
	}//end findByBusinessPeriod()

	/**
	 * Fall back to the record-id lookup, still scoped to the administration.
	 * NOT findAll(['filters' => ['id' => …]]) — `filters` addresses JSON
	 * properties and the entity's `id` is not one, so this arm matched
	 * nothing for every value and the fallback never actually fell back.
	 *
	 * @param string $register The register slug.
	 * @param string $periodId The PeriodClose record id (uuid).
	 * @param string $administrationId The administration scope ('' for none).
	 *
	 * @return array<string,mixed>|null The record, or null when not found or of another administration.
	 */
	private function findByRecordId(string $register, string $periodId, string $administrationId): array|null {
		$record = ObjectIdentifier::findOne(
			scoped: $this->objectService
				->setRegister($register)
				->setSchema('FiscalPeriod'),
			id: $periodId
		);

		if ($record !== null) {
			$recordAdmin = (string)($record['administrationId'] ?? '');
			if ($administrationId === '' || $recordAdmin === '' || $recordAdmin === $administrationId) {
				return $record;
			}
		}

		return null;
	}//end findByRecordId()

	/**
	 * Normalise one OpenRegister result row into its data array.
	 *
	 * `ObjectService::findAll()` yields `ObjectEntity` instances, not arrays.
	 * A bare `(array) $entity` cast does NOT produce the record — PHP's
	 * object-to-array cast returns the entity's own (NUL-byte-prefixed) private
	 * properties, so `$record['periodId']`, `$record['state']` and
	 * `$record['administrationId']` all came back missing. The visible symptoms
	 * were `GET /api/period-close/{id}` answering 200 with `data.id = null` and
	 * no `periodId`, and `POST .../start-close` answering 409 "Period is not in
	 * the required state (open)" against a period whose stored state IS `open`.
	 *
	 * `jsonSerialize()` is the entity's rendered form (object data + `@self`),
	 * which is also what `persist()` needs in order to UPDATE the existing row
	 * rather than insert a new one. Arrays are passed through so a stub or
	 * already-rendered backend keeps working.
	 *
	 * @param mixed $row One row as returned by ObjectService::findAll().
	 *
	 * @return array<string,mixed> The record's data array.
	 *
	 * @spec openspec/specs/bookkeeping-period-close/spec.md
	 */
	private function normaliseRow(mixed $row): array {
		if (is_array($row) === true) {
			return $row;
		}

		if (is_object($row) === false) {
			return [];
		}

		foreach (['jsonSerialize', 'getObject'] as $reader) {
			if (method_exists($row, $reader) === false) {
				continue;
			}

			$rendered = $row->$reader();
			if (is_array($rendered) === true) {
				return $rendered;
			}
		}

		return [];
	}//end normaliseRow()

	/**
	 * Persist the record via the OpenRegister ObjectService (REQ-PC-002).
	 *
	 * @param array<string,mixed> $record The PeriodClose record to save.
	 *
	 * @return array<string,mixed> The saved record (echoes the input on stub backends).
	 */
	private function persist(array $record): array {
		$this->objectService->saveObject(
			object: $record,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $this->register(), schema: 'FiscalPeriod'))
		);

		return $record;
	}//end persist()

	/**
	 * Current timestamp in ISO-8601, used for closedAt / auditLockedAt stamps.
	 *
	 * @return string ISO-8601 timestamp.
	 */
	private function now(): string {
		return (new DateTimeImmutable())->format(DateTimeInterface::ATOM);
	}//end now()

	/**
	 * Resolve the configured OpenRegister register slug, defaulting to 'shillinq'.
	 *
	 * @return string The register slug.
	 */
	private function register(): string {
		return RegisterSlug::fromConfig(config: $this->appConfig);
	}//end register()
}//end class
