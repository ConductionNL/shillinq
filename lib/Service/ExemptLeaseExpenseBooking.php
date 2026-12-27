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
use OCA\Shillinq\Util\ObjectRows;

/**
 * Books the month's expense of an administration's exempt leases.
 *
 * @spec openspec/specs/bookkeeping-lease-exemptions/spec.md#req-le-006-exempt-lease-gl-postings-shall-use-dedicated-account-subtypes
 */
class ExemptLeaseExpenseBooking {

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

		$accounts = $this->rows(schema: 'Account', administrationId: $administrationId);
		$bank     = $this->roles->accountFor(role: 'bank', administrationId: $administrationId);
		$booked   = array_column($this->rows(schema: 'JournalEntry', administrationId: $administrationId), 'journalNumber');

		$ids = [];
		foreach ($leases as $lease) {
			$journal = $this->expense->monthJournal(lease: $lease, accounts: $accounts, bankAccount: $bank, month: $month);
			if (in_array($journal['journalNumber'], $booked, true) === true) {
				continue;
			}

			$id = ObjectIdentifier::resolve(saved: $this->scoped(schema: 'JournalEntry')->saveObject($journal));
			$this->transitions->run(objectId: $id, action: 'postDirect');
			$ids[] = $id;
		}

		return $ids;
	}//end bookMonth()

	/**
	 * Whether an active exempt lease runs in a month: commenced on or before its end, ending on or after its start.
	 *
	 * @param array<string,mixed> $lease The LeaseContract.
	 * @param string              $month The month, as Y-m.
	 *
	 * @return bool
	 */
	private function runsIn(array $lease, string $month): bool {
		$exempt = isset(ExemptLeaseExpense::EXPENSE_SUBTYPE[(string) ($lease['classification'] ?? '')]);
		$start  = substr((string) ($lease['commencementDate'] ?? ''), 0, 7);
		$end    = substr((string) ($lease['endDate'] ?? ''), 0, 7);

		return $exempt === true
			&& ($lease['status'] ?? '') === 'active'
			&& $start !== '' && $start <= $month
			&& ($end === '' || $end >= $month);
	}//end runsIn()

	/**
	 * The administration's objects of a schema.
	 *
	 * @param string $schema           The schema.
	 * @param string $administrationId The administration.
	 *
	 * @return list<array<string,mixed>>
	 */
	private function rows(string $schema, string $administrationId): array {
		$rows = ObjectRows::all(rows: $this->scoped(schema: $schema)->findAll(['filters' => ['administrationId' => $administrationId]]));

		return array_values(array_filter($rows, 'is_array'));
	}//end rows()

	/**
	 * The object service scoped to the register and a schema.
	 *
	 * @param string $schema The schema.
	 *
	 * @return ObjectServiceInterface
	 */
	private function scoped(string $schema): ObjectServiceInterface {
		return $this->objectService->setRegister($this->settings->getRegisterSlug())->setSchema($schema);
	}//end scoped()
}//end class
