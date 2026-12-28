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
use OCA\Shillinq\Util\ObjectRows;

/**
 * Reverses the exempt postings of an extended short-term lease and opens its capitalised recognition.
 *
 * @spec openspec/specs/bookkeeping-lease-exemptions/spec.md#req-le-007-exempt-leases-do-not-have-fixed-asset-records-or-payment-schedules
 */
class ExemptLeaseReclassificationBooking {

	/**
	 * Construct the service.
	 *
	 * @param ObjectServiceInterface          $objectService  OpenRegister's object service.
	 * @param ObjectTransitionRunnerInterface $transitions    Posts a saved journal entry.
	 * @param RegisterLocation                $settings       The register slug.
	 * @param ChartRoleAccounts               $roles          Resolves the bank account.
	 * @param ExemptLeaseExpense              $expense        Rebuilds the booked month entries.
	 * @param ExemptLeaseReclassification     $reclassifier   Decides the reclassification and builds the reversals.
	 * @param LeaseRecognitionService         $recognition    Builds the opening balances of the capitalised lease.
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
		private readonly ObjectTransitionRunnerInterface $transitions,
		private readonly RegisterLocation $settings,
		private readonly ChartRoleAccounts $roles,
		private readonly ExemptLeaseExpense $expense,
		private readonly ExemptLeaseReclassification $reclassifier,
		private readonly LeaseRecognitionService $recognition,
	) {
	}//end __construct()

	/**
	 * Reclassify a lease when extending it to a new total term ends its short-term exemption.
	 *
	 * @param array<string,mixed> $lease          The LeaseContract before the extension.
	 * @param int                 $newTermMonths  The total term after the extension, in months.
	 * @param string              $extensionDate  The date the extension is agreed, as Y-m-d.
	 *
	 * @return bool Whether the lease was reclassified.
	 *
	 * @throws ExemptLeaseAccountMissingException When the exempt expense account of a booked month is gone.
	 *
	 * @spec openspec/specs/bookkeeping-lease-exemptions/spec.md#req-le-007-exempt-leases-do-not-have-fixed-asset-records-or-payment-schedules
	 */
	public function reclassify(array $lease, int $newTermMonths, string $extensionDate): bool {
		if ($this->reclassifier->endsExemption(lease: $lease, newTermMonths: $newTermMonths) === false) {
			return false;
		}

		$admin    = (string) ($lease['administrationId'] ?? '');
		$accounts = $this->rows(schema: 'Account', administrationId: $admin);
		$journals = $this->rows(schema: 'JournalEntry', administrationId: $admin);

		$this->reverseBooked(lease: $lease, accounts: $accounts, journals: $journals, extensionDate: $extensionDate);
		$this->openRecognition(lease: $lease, accounts: $accounts, journals: $journals, term: ['months' => $newTermMonths, 'from' => $extensionDate]);

		$lease['classification'] = LeaseExemptionClassifier::CAPITALISED;
		$this->scoped(schema: 'LeaseContract')->saveObject($lease);

		return true;
	}//end reclassify()

	/**
	 * Post the reversal of every month of the lease already booked, once each.
	 *
	 * @param array<string,mixed>       $lease         The exempt lease.
	 * @param list<array<string,mixed>> $accounts      The administration's accounts.
	 * @param list<array<string,mixed>> $journals      The administration's journal entries.
	 * @param string                    $extensionDate The reversal date, as Y-m-d.
	 *
	 * @return void
	 */
	private function reverseBooked(array $lease, array $accounts, array $journals, string $extensionDate): void {
		$admin  = (string) ($lease['administrationId'] ?? '');
		$bank   = $this->roles->accountFor(role: 'bank', administrationId: $admin);
		$stored = array_column($journals, null, 'journalNumber');

		$booked = [];
		foreach ($this->months(lease: $lease, until: $extensionDate) as $month) {
			$entry = $this->expense->monthJournal(lease: $lease, accounts: $accounts, bankAccount: $bank, month: $month);
			if (isset($stored[$entry['journalNumber']]) === true) {
				$booked[] = $stored[$entry['journalNumber']];
			}
		}

		foreach ($this->reclassifier->reversals(journals: $booked, date: $extensionDate) as $reversal) {
			if (isset($stored[$reversal['journalNumber']]) === true) {
				continue;
			}

			$this->saveAndPost(journal: $reversal);
		}
	}//end reverseBooked()

	/**
	 * Book the right-of-use asset and the lease liability from the extension date over the remaining term.
	 *
	 * @param array<string,mixed>       $lease    The exempt lease.
	 * @param list<array<string,mixed>> $accounts The administration's accounts.
	 * @param list<array<string,mixed>> $journals The administration's journal entries.
	 * @param array{months:int,from:string} $term The new total term and the extension date.
	 *
	 * @return void
	 */
	private function openRecognition(array $lease, array $accounts, array $journals, array $term): void {
		$admin  = (string) ($lease['administrationId'] ?? '');
		$key    = (string) ($lease['id'] ?? ($lease['leaseNumber'] ?? ''));
		$number = 'LRC-'.substr(hash('sha256', $admin.'|'.$key.'|'.$term['from']), 0, 10);
		if (in_array($number, array_column($journals, 'journalNumber'), true) === true) {
			return;
		}

		$elapsed   = $this->monthsBetween(from: (string) ($lease['commencementDate'] ?? $term['from']), to: $term['from']);
		$remaining = array_merge($lease, ['nonCancellableTermMonths' => max(1, ($term['months'] - $elapsed)), 'commencementDate' => $term['from']]);
		$opening   = $this->recognition->recognise(lease: $remaining);
		$byType    = array_column($accounts, 'accountNumber', 'leaseAccountSubtype');

		$lines = array_map(
			static fn (array $line): array => [
				'accountNumber' => (string) ($byType[$line['leaseAccountSubtype']] ?? ''),
				'side'          => $line['side'],
				'amount'        => $line['amount'],
				'description'   => $line['narrative'],
			],
			$opening['journalLines']
		);

		$this->saveAndPost(
			journal: [
				'journalNumber'    => $number,
				'entryDate'        => $term['from'],
				'description'      => 'IFRS 16 reclassification of lease '.(string) ($lease['leaseNumber'] ?? '').' after extension',
				'lines'            => $lines,
				'journalType'      => 'manual',
				'approvalState'    => 'not-required',
				'administrationId' => (string) ($lease['administrationId'] ?? ''),
				'state'            => 'draft',
			]
		);
	}//end openRecognition()

	/**
	 * Save a journal entry and post it.
	 *
	 * @param array<string,mixed> $journal The journal entry.
	 *
	 * @return void
	 */
	private function saveAndPost(array $journal): void {
		unset($journal['id'], $journal['uuid'], $journal['@self']);
		$journal['state'] = 'draft';
		$id = ObjectIdentifier::resolve(saved: $this->scoped(schema: 'JournalEntry')->saveObject($journal));
		$this->transitions->run(objectId: $id, action: 'postDirect');
	}//end saveAndPost()

	/**
	 * The months, as Y-m, from the lease's commencement up to the month of a date.
	 *
	 * @param array<string,mixed> $lease The lease.
	 * @param string              $until The date, as Y-m-d.
	 *
	 * @return list<string>
	 */
	private function months(array $lease, string $until): array {
		$start = substr((string) ($lease['commencementDate'] ?? ''), 0, 7);
		$stop  = substr($until, 0, 7);
		if ($start === '' || $stop === '' || $start > $stop) {
			return [];
		}

		$months = [];
		$cursor = new DateTimeImmutable($start.'-01');
		for ($step = 0; $step < 24 && $cursor->format('Y-m') <= $stop; $step++) {
			$months[] = $cursor->format('Y-m');
			$cursor   = $cursor->modify('+1 month');
		}

		return $months;
	}//end months()

	/**
	 * The whole months from one date to another, at least 0.
	 *
	 * @param string $from The earlier date, as Y-m-d.
	 * @param string $to   The later date, as Y-m-d.
	 *
	 * @return int
	 */
	private function monthsBetween(string $from, string $to): int {
		$diff = (new DateTimeImmutable($from))->diff(new DateTimeImmutable($to));

		return max(0, (($diff->y * 12) + $diff->m));
	}//end monthsBetween()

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
