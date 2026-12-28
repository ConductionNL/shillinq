<?php

/**
 * Exempt Lease Expense Booking
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Books one month's straight-line expense of every active exempt lease of an
 * administration (REQ-LE-002, REQ-LE-003, REQ-LE-006): a JournalEntry per
 * lease, saved and posted directly. A month a lease already has an entry for
 * is skipped, so running it twice books nothing twice.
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
 * @spec openspec/specs/bookkeeping-lease-exemptions/spec.md#req-le-006-exempt-lease-gl-postings-shall-use-dedicated-account-subtypes
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Shillinq\Kernel\Contracts\ObjectTransitionRunnerInterface;
use OCA\Shillinq\Service\Ledger\ChartRoleAccounts;
use OCA\Shillinq\Util\ObjectIdentifier;

/**
 * Books the month's expense of an administration's exempt leases.
 *
 * @spec openspec/specs/bookkeeping-lease-exemptions/spec.md#req-le-006-exempt-lease-gl-postings-shall-use-dedicated-account-subtypes
 */
class ExemptLeaseExpenseBooking {

	use ScopedLeaseRows;

	/**
	 * Construct the service.
	 *
	 * @param ObjectServiceInterface          $objectService OpenRegister's object service.
	 * @param ObjectTransitionRunnerInterface $transitions   Posts a saved journal entry.
	 * @param RegisterLocation                $settings      The register slug.
	 * @param ChartRoleAccounts               $roles         Resolves the bank account.
	 * @param ExemptLeaseExpense              $expense       Builds the journal entries.
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
		private readonly ObjectTransitionRunnerInterface $transitions,
		private readonly RegisterLocation $settings,
		private readonly ChartRoleAccounts $roles,
		private readonly ExemptLeaseExpense $expense,
	) {
	}//end __construct()

	/**
	 * Book the month's expense of each active exempt lease running in that month.
	 *
	 * @param string $administrationId The administration.
	 * @param string $month            The month, as Y-m.
	 *
	 * @return list<string> The ids of the journal entries booked.
	 *
	 * @throws ExemptLeaseAccountMissingException When an exempt lease has no expense account to post to.
	 *
	 * @spec openspec/specs/bookkeeping-lease-exemptions/spec.md#req-le-006-exempt-lease-gl-postings-shall-use-dedicated-account-subtypes
	 */
	public function bookMonth(string $administrationId, string $month): array {
		$leases = array_filter(
			$this->rows(schema: 'LeaseContract', administrationId: $administrationId),
			fn (array $lease): bool => $this->runsIn(lease: $lease, month: $month)
		);
		if ($leases === []) {
			return [];
		}

		$base   = $this->postingFor(administrationId: $administrationId, month: $month);
		$booked = array_column($this->rows(schema: 'JournalEntry', administrationId: $administrationId), 'journalNumber');
		$ids    = array_map(fn (array $lease): ?string => $this->bookNew(posting: $base->withLease(lease: $lease), booked: $booked), array_values($leases));

		return array_values(array_filter($ids, 'is_string'));
	}//end bookMonth()

	/**
	 * The posting inputs shared by every lease of the administration in a month.
	 *
	 * @param string $administrationId The administration.
	 * @param string $month            The month, as Y-m.
	 *
	 * @return ExemptLeasePosting A posting without a lease.
	 *
	 * @spec openspec/specs/bookkeeping-lease-exemptions/spec.md#req-le-006-exempt-lease-gl-postings-shall-use-dedicated-account-subtypes
	 */
	private function postingFor(string $administrationId, string $month): ExemptLeasePosting {
		return new ExemptLeasePosting(
			lease: [],
			accounts: $this->rows(schema: 'Account', administrationId: $administrationId),
			bankAccount: $this->roles->accountFor(role: 'bank', administrationId: $administrationId),
			month: $month
		);
	}//end postingFor()

	/**
	 * Book a lease's month unless its journal entry was booked before.
	 *
	 * @param ExemptLeasePosting $posting The lease, accounts, bank account and month.
	 * @param array<int,mixed>   $booked  The journal numbers already booked.
	 *
	 * @return string|null The id of the entry booked, or null when it already existed.
	 *
	 * @spec openspec/specs/bookkeeping-lease-exemptions/spec.md#req-le-006-exempt-lease-gl-postings-shall-use-dedicated-account-subtypes
	 */
	private function bookNew(ExemptLeasePosting $posting, array $booked): ?string {
		$journal = $this->expense->monthJournal(posting: $posting);

		if (in_array($journal['journalNumber'], $booked, true) === true) {
			return null;
		}

		return $this->saveAndPost(journal: $journal);
	}//end bookNew()

	/**
	 * Save a journal entry and post it.
	 *
	 * @param array<string,mixed> $journal The journal entry.
	 *
	 * @return string The saved entry's id.
	 *
	 * @spec openspec/specs/bookkeeping-lease-exemptions/spec.md#req-le-006-exempt-lease-gl-postings-shall-use-dedicated-account-subtypes
	 */
	private function saveAndPost(array $journal): string {
		$id = ObjectIdentifier::resolve(saved: $this->scoped(schema: 'JournalEntry')->saveObject($journal));
		$this->transitions->run(objectId: $id, action: 'postDirect');

		return $id;
	}//end saveAndPost()

	/**
	 * Whether an active exempt lease runs in a month: commenced on or before its end, ending on or after its start.
	 *
	 * @param array<string,mixed> $lease The LeaseContract.
	 * @param string              $month The month, as Y-m.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/bookkeeping-lease-exemptions/spec.md#req-le-006-exempt-lease-gl-postings-shall-use-dedicated-account-subtypes
	 */
	private function runsIn(array $lease, string $month): bool {
		$exempt = isset(ExemptLeaseExpense::EXPENSE_SUBTYPE[(string) ($lease['classification'] ?? '')]);

		return $exempt === true && ($lease['status'] ?? '') === 'active' && $this->spans(lease: $lease, month: $month) === true;
	}//end runsIn()

	/**
	 * Whether a lease commenced on or before a month and does not end before it.
	 *
	 * @param array<string,mixed> $lease The LeaseContract.
	 * @param string              $month The month, as Y-m.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/bookkeeping-lease-exemptions/spec.md#req-le-006-exempt-lease-gl-postings-shall-use-dedicated-account-subtypes
	 */
	private function spans(array $lease, string $month): bool {
		$start = substr((string) ($lease['commencementDate'] ?? ''), 0, 7);
		$end   = substr((string) ($lease['endDate'] ?? ''), 0, 7);

		return $start !== '' && $start <= $month && ($end === '' || $end >= $month);
	}//end spans()
}//end class
