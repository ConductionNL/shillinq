<?php

/**
 * Deadline Guard
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * ADR-031 exception-path lifecycle guards for the tender records. The
 * transition preconditions are referenced from the Tender and Bid schemas'
 * x-openregister-lifecycle and compare a date with the current moment, which
 * the declarative `requires:` clause cannot express:
 *
 *  - canPublish(): a publication source is named and the bid deadline is in
 *                  the future (REQ-TND-002).
 *  - canAward():   the standstill period, when there is one, has ended
 *                  (REQ-TND-006).
 *  - canAdmit():   a late bid carries a written reason (REQ-TND-007).
 *
 * When the lifecycle engine gains date comparison, replace these references
 * with declarative conditions and delete this file.
 *
 * @category Lifecycle
 * @package  OCA\Shillinq\Lifecycle
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/contract-management-tenders/specs/tender-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\Lifecycle;

use DateInterval;
use DateTimeImmutable;
use OCA\Shillinq\Kernel\Contracts\DeadlineGuardInterface;
use Psr\Log\LoggerInterface;

/**
 * Lifecycle precondition guards that compare a record's dates with now.
 *
 * Referenced from the Tender and Bid schemas (register.d fragment
 * contract-management-tender-records) as
 * OCA\Shillinq\Lifecycle\DeadlineGuard::canPublish / ::canAward / ::canAdmit.
 * Every guard fails closed: malformed input denies the transition.
 *
 * @spec openspec/changes/contract-management-tenders/specs/tender-management/spec.md
 */
class DeadlineGuard implements DeadlineGuardInterface {

	/**
	 * Construct the guard.
	 *
	 * @param LoggerInterface $logger Logger for fail-closed diagnostics.
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * True iff a publication source is named and the bid deadline is in the future.
	 *
	 * @param string $recordId The record id (call-signature parity; unused).
	 * @param array<string,mixed>|null $object The tender being transitioned.
	 *
	 * @return bool True when the tender may be published.
	 *
	 * @spec openspec/changes/contract-management-tenders/specs/tender-management/spec.md
	 */
	public function canPublish(string $recordId, ?array $object = null): bool {
		try {
			if ($object === null || trim((string)($object['publicationSource'] ?? '')) === '') {
				return false;
			}

			$deadline = (string)($object['bidDeadline'] ?? '');
			if ($deadline === '') {
				return false;
			}

			return new DateTimeImmutable($deadline) > new DateTimeImmutable('now');
		} catch (\Throwable $e) {
			return $this->deny(action: 'publish', recordId: $recordId, error: $e);
		}//end try
	}//end canPublish()

	/**
	 * True iff the standstill period, when there is one, has ended.
	 *
	 * A tender with no standstill days has no standstill and may be awarded. Otherwise the
	 * standstill ends standstillDays after provisionalAwardAt, and a tender without a
	 * provisional award date cannot be awarded.
	 *
	 * @param string $recordId The record id (call-signature parity; unused).
	 * @param array<string,mixed>|null $object The tender being transitioned.
	 *
	 * @return bool True when the award may be made final.
	 *
	 * @spec openspec/changes/contract-management-tenders/specs/tender-management/spec.md
	 */
	public function canAward(string $recordId, ?array $object = null): bool {
		try {
			if ($object === null) {
				return false;
			}

			$days = (int)($object['standstillDays'] ?? 0);
			if ($days <= 0) {
				return true;
			}

			$provisionalAt = (string)($object['provisionalAwardAt'] ?? '');
			if ($provisionalAt === '') {
				return false;
			}

			$end = (new DateTimeImmutable($provisionalAt))->add(new DateInterval('P' . $days . 'D'));

			return $end <= new DateTimeImmutable('now');
		} catch (\Throwable $e) {
			return $this->deny(action: 'award', recordId: $recordId, error: $e);
		}//end try
	}//end canAward()

	/**
	 * True iff the bid arrived on time, or is late and carries a written reason.
	 *
	 * @param string $recordId The record id (call-signature parity; unused).
	 * @param array<string,mixed>|null $object The bid being transitioned.
	 *
	 * @return bool True when the bid may be admitted.
	 *
	 * @spec openspec/changes/contract-management-tenders/specs/tender-management/spec.md
	 */
	public function canAdmit(string $recordId, ?array $object = null): bool {
		try {
			if ($object === null) {
				return false;
			}

			if ((string)($object['timeliness'] ?? 'on-time') !== 'late') {
				return true;
			}

			return trim((string)($object['admissibilityNotes'] ?? '')) !== '';
		} catch (\Throwable $e) {
			return $this->deny(action: 'admit', recordId: $recordId, error: $e);
		}//end try
	}//end canAdmit()

	/**
	 * Log a failed check and deny the transition.
	 *
	 * @param string     $action   The guarded action.
	 * @param string     $recordId The record id.
	 * @param \Throwable $error    What went wrong.
	 *
	 * @return bool Always false.
	 */
	private function deny(string $action, string $recordId, \Throwable $error): bool {
		$this->logger->error(
			'DeadlineGuard: ' . $action . ' check failed, denying transition (fail-closed)',
			['recordId' => $recordId, 'exception' => $error->getMessage()]
		);

		return false;
	}//end deny()
}//end class
