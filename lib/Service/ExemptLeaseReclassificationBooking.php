<?php

/**
 * Exempt Lease Reclassification Booking
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Reclassifies a short-term-exempt lease whose term is extended past 12 months
 * (REQ-LE-007): the exempt expense booked so far is reversed, the lease becomes
 * capitalised, and the right-of-use asset and the lease liability open from the
 * extension date over the remaining term.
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
 * @spec openspec/specs/bookkeeping-lease-exemptions/spec.md#req-le-007-exempt-leases-do-not-have-fixed-asset-records-or-payment-schedules
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service;

use DateTimeImmutable;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Shillinq\Kernel\Contracts\ObjectTransitionRunnerInterface;
use OCA\Shillinq\Service\Ledger\ChartRoleAccounts;
use OCA\Shillinq\Util\ObjectIdentifier;

/**
 * Reverses the exempt postings of an extended short-term lease and opens its capitalised recognition.
 *
 * @spec openspec/specs/bookkeeping-lease-exemptions/spec.md#req-le-007-exempt-leases-do-not-have-fixed-asset-records-or-payment-schedules
 */
class ExemptLeaseReclassificationBooking {

	use ScopedLeaseRows;

	/**
	 * Construct the service.
	 *
	 * @param ExemptLeaseExpense              $expense        Rebuilds the booked month entries.
	 * @param ExemptLeaseReclassification     $reclassifier   Decides the reclassification and builds the reversals.
	 * @param LeaseRecognitionService         $recognition    Builds the opening balances of the capitalised lease.
	 * @param ObjectServiceInterface          $objectService  OpenRegister's object service.
	 * @param ObjectTransitionRunnerInterface $transitions    Posts a saved journal entry.
	 * @param RegisterLocation                $settings       The register slug.
	 * @param ChartRoleAccounts               $roles          Resolves the bank account.
	 */
	public function __construct(
		private readonly ExemptLeaseExpense $expense,
		private readonly ExemptLeaseReclassification $reclassifier,
		private readonly LeaseRecognitionService $recognition,
		private readonly ObjectServiceInterface $objectService,
		private readonly ObjectTransitionRunnerInterface $transitions,
		private readonly RegisterLocation $settings,
		private readonly ChartRoleAccounts $roles,
	) {
	}//end __construct()

	/**
	 * Reclassify a lease when extending it to a new total term ends its short-term exemption.
	 *
	 * @param array<string,mixed>      $lease The LeaseContract before the extension.
	 * @param array{months:int,from:string} $term  The total term after the extension, in months, and the date the extension is agreed, as Y-m-d.
	 *
	 * @return bool Whether the lease was reclassified.
	 *
	 * @throws ExemptLeaseAccountMissingException When the exempt expense account of a booked month is gone.
	 *
	 * @spec openspec/specs/bookkeeping-lease-exemptions/spec.md#req-le-007-exempt-leases-do-not-have-fixed-asset-records-or-payment-schedules
	 */
	public function reclassify(array $lease, array $term): bool {
		if ($this->reclassifier->endsExemption(lease: $lease, newTermMonths: $term['months']) === false) {
			return false;
		}

		$posting = $this->postingFor(lease: $lease, date: $term['from']);
		$stored  = array_column($this->rows(schema: 'JournalEntry', administrationId: (string) ($lease['administrationId'] ?? '')), null, 'journalNumber');

		// Resolve every recognition account first: a missing one refuses the whole reclassification before anything is posted.
		$recognition = $this->recognitionEntry(posting: $posting, term: $term);

		$this->reverseBooked(posting: $posting, stored: $stored);
		if (isset($stored[$recognition['journalNumber']]) === false) {
			$this->saveAndPost(journal: $recognition);
		}

		$lease['classification'] = LeaseExemptionClassifier::CAPITALISED;
		$this->scoped(schema: 'LeaseContract')->saveObject($lease);

		return true;
	}//end reclassify()

	/**
	 * The lease with its administration's accounts and bank account; the month is the extension date.
	 *
	 * @param array<string,mixed> $lease The LeaseContract.
	 * @param string              $date  The extension date.
	 *
	 * @return ExemptLeasePosting
	 *
	 * @spec openspec/specs/bookkeeping-lease-exemptions/spec.md#req-le-007-exempt-leases-do-not-have-fixed-asset-records-or-payment-schedules
	 */
	private function postingFor(array $lease, string $date): ExemptLeasePosting {
		$admin = (string) ($lease['administrationId'] ?? '');

		return new ExemptLeasePosting(
			lease: $lease,
			accounts: $this->rows(schema: 'Account', administrationId: $admin),
			bankAccount: $this->roles->accountFor(role: 'bank', administrationId: $admin),
			month: $date
		);
	}//end postingFor()

	/**
	 * Reverse the exempt expense booked for the months before the extension, once each.
	 *
	 * @param ExemptLeasePosting          $posting The lease and accounts; its month is the extension date.
	 * @param array<string,array<mixed>>  $stored  The administration's journal entries by number.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bookkeeping-lease-exemptions/spec.md#req-le-007-exempt-leases-do-not-have-fixed-asset-records-or-payment-schedules
	 */
	private function reverseBooked(ExemptLeasePosting $posting, array $stored): void {
		$booked = [];
		foreach ($this->months(lease: $posting->lease, until: $posting->month) as $month) {
			$entry = $this->expense->monthJournal(posting: $posting->withMonth(month: $month));
			if (isset($stored[$entry['journalNumber']]) === true) {
				$booked[] = $stored[$entry['journalNumber']];
			}
		}

		foreach ($this->reclassifier->reversals(journals: $booked, date: $posting->month) as $reversal) {
			if (isset($stored[$reversal['journalNumber']]) === false) {
				$this->saveAndPost(journal: $reversal);
			}
		}
	}//end reverseBooked()

	/**
	 * The journal entry that opens the right-of-use asset and lease liability for the rest of the extended term.
	 *
	 * @param ExemptLeasePosting            $posting The lease and accounts.
	 * @param array{months:int,from:string} $term    The total term after the extension and the extension date.
	 *
	 * @return array<string,mixed>
	 *
	 * @throws ExemptLeaseAccountMissingException When a recognition line has no account carrying its lease subtype.
	 *
	 * @spec openspec/specs/bookkeeping-lease-exemptions/spec.md#req-le-007-exempt-leases-do-not-have-fixed-asset-records-or-payment-schedules
	 */
	private function recognitionEntry(ExemptLeasePosting $posting, array $term): array {
		$opening = $this->recognition->recognise(lease: $this->remainingLease(lease: $posting->lease, term: $term));

		return [
			'journalNumber'    => $this->recognitionNumber(lease: $posting->lease, from: $term['from']),
			'entryDate'        => $term['from'],
			'description'      => 'IFRS 16 reclassification of lease '.(string) ($posting->lease['leaseNumber'] ?? '').' after extension',
			'lines'            => $this->recognitionLines(accounts: $posting->accounts, opening: $opening),
			'journalType'      => 'manual',
			'approvalState'    => 'not-required',
			'administrationId' => (string) ($posting->lease['administrationId'] ?? ''),
			'state'            => 'draft',
		];
	}//end recognitionEntry()

	/**
	 * The lease as it stands from the extension date: its remaining term, commencing then.
	 *
	 * @param array<string,mixed>           $lease The LeaseContract.
	 * @param array{months:int,from:string} $term  The total term after the extension and the extension date.
	 *
	 * @return array<string,mixed>
	 *
	 * @spec openspec/specs/bookkeeping-lease-exemptions/spec.md#req-le-007-exempt-leases-do-not-have-fixed-asset-records-or-payment-schedules
	 */
	private function remainingLease(array $lease, array $term): array {
		$elapsed = $this->monthsBetween(from: (string) ($lease['commencementDate'] ?? $term['from']), to: $term['from']);

		return array_merge($lease, ['nonCancellableTermMonths' => max(1, ($term['months'] - $elapsed)), 'commencementDate' => $term['from']]);
	}//end remainingLease()

	/**
	 * The journal number of the recognition entry, derived from the administration, the lease and the extension date.
	 *
	 * @param array<string,mixed> $lease The LeaseContract.
	 * @param string              $from  The extension date.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/bookkeeping-lease-exemptions/spec.md#req-le-007-exempt-leases-do-not-have-fixed-asset-records-or-payment-schedules
	 */
	private function recognitionNumber(array $lease, string $from): string {
		$admin = (string) ($lease['administrationId'] ?? '');
		$key   = (string) ($lease['id'] ?? ($lease['leaseNumber'] ?? ''));

		return 'LRC-'.substr(hash('sha256', $admin.'|'.$key.'|'.$from), 0, 10);
	}//end recognitionNumber()

	/**
	 * The recognition's journal lines, each posted to the account that carries its lease subtype.
	 *
	 * @param list<array<string,mixed>> $accounts The administration's accounts.
	 * @param array<string,mixed>       $opening  The recognition result.
	 *
	 * @return list<array<string,mixed>>
	 *
	 * @spec openspec/specs/bookkeeping-lease-exemptions/spec.md#req-le-007-exempt-leases-do-not-have-fixed-asset-records-or-payment-schedules
	 */
	private function recognitionLines(array $accounts, array $opening): array {
		$byType = array_column($accounts, 'accountNumber', 'leaseAccountSubtype');

		return array_map(
			fn (array $line): array => [
				'accountNumber' => $this->accountFor(byType: $byType, subtype: (string) $line['leaseAccountSubtype']),
				'side'          => $line['side'],
				'amount'        => $line['amount'],
				'description'   => $line['narrative'],
			],
			$opening['journalLines']
		);
	}//end recognitionLines()

	/**
	 * The account number that carries a lease subtype.
	 *
	 * @param array<string,mixed> $byType  The administration's account numbers by lease subtype.
	 * @param string              $subtype The lease subtype.
	 *
	 * @return string
	 *
	 * @throws ExemptLeaseAccountMissingException When no account carries the subtype.
	 *
	 * @spec openspec/specs/bookkeeping-lease-exemptions/spec.md#req-le-007-exempt-leases-do-not-have-fixed-asset-records-or-payment-schedules
	 */
	private function accountFor(array $byType, string $subtype): string {
		$number = (string) ($byType[$subtype] ?? '');
		if ($number === '') {
			throw new ExemptLeaseAccountMissingException(subtype: $subtype);
		}

		return $number;
	}//end accountFor()

	/**
	 * Save a journal entry as a draft and post it.
	 *
	 * @param array<string,mixed> $journal The journal entry.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bookkeeping-lease-exemptions/spec.md#req-le-007-exempt-leases-do-not-have-fixed-asset-records-or-payment-schedules
	 */
	private function saveAndPost(array $journal): void {
		unset($journal['id'], $journal['uuid'], $journal['@self']);
		$journal['state'] = 'draft';

		$id = ObjectIdentifier::resolve(saved: $this->scoped(schema: 'JournalEntry')->saveObject($journal));
		$this->transitions->run(objectId: $id, action: 'postDirect');
	}//end saveAndPost()

	/**
	 * The months, as Y-m, from the lease's commencement through the month of a date, at most 24.
	 *
	 * @param array<string,mixed> $lease The LeaseContract.
	 * @param string              $until The date the months run to.
	 *
	 * @return list<string>
	 *
	 * @spec openspec/specs/bookkeeping-lease-exemptions/spec.md#req-le-007-exempt-leases-do-not-have-fixed-asset-records-or-payment-schedules
	 */
	private function months(array $lease, string $until): array {
		$start = substr((string) ($lease['commencementDate'] ?? ''), 0, 7);
		$stop  = substr($until, 0, 7);
		if ($this->isRange(start: $start, stop: $stop) === false) {
			return [];
		}

		$cursor = new DateTimeImmutable($start.'-01');
		$months = [];
		for ($step = 0; $step < 24 && $cursor->format('Y-m') <= $stop; $step++) {
			$months[] = $cursor->format('Y-m');
			$cursor   = $cursor->modify('+1 month');
		}

		return $months;
	}//end months()

	/**
	 * Whether two months, as Y-m, are both given and in order.
	 *
	 * @param string $start The first month.
	 * @param string $stop  The last month.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/bookkeeping-lease-exemptions/spec.md#req-le-007-exempt-leases-do-not-have-fixed-asset-records-or-payment-schedules
	 */
	private function isRange(string $start, string $stop): bool {
		return $start !== '' && $stop !== '' && $start <= $stop;
	}//end isRange()

	/**
	 * Whole months from one date to another, never negative.
	 *
	 * @param string $from The earlier date.
	 * @param string $to   The later date.
	 *
	 * @return int
	 *
	 * @spec openspec/specs/bookkeeping-lease-exemptions/spec.md#req-le-007-exempt-leases-do-not-have-fixed-asset-records-or-payment-schedules
	 */
	private function monthsBetween(string $from, string $to): int {
		$diff = (new DateTimeImmutable($from))->diff(new DateTimeImmutable($to));

		return max(0, (($diff->y * 12) + $diff->m));
	}//end monthsBetween()
}//end class
