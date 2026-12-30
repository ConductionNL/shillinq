<?php

/**
 * Lease Transition Posting
 *
 * Moves an administration's active leases onto IFRS 16 and posts the opening journal.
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
 * @spec openspec/specs/bookkeeping-ifrs-rj-dual-gaap/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service;

use DomainException;
use OCA\Shillinq\Service\Asset\AssetRecords;
use OCA\Shillinq\Service\Ledger\ChartRoleAccounts;
use OCA\Shillinq\Service\Ledger\LeaseLineAccounts;

/**
 * Runs the IFRS 16 transition computed by LeaseTransitionWizard and posts it as one journal entry.
 *
 * @spec openspec/specs/bookkeeping-ifrs-rj-dual-gaap/spec.md
 */
final class LeaseTransitionPosting {

	/**
	 * Constructor.
	 *
	 * @param AssetRecords          $records       The register.
	 * @param LeaseTransitionWizard $wizard        Computes the recognition per lease.
	 * @param LeaseLineAccounts     $leaseAccounts Resolves a lease line to a ledger account.
	 * @param ChartRoleAccounts     $roleAccounts  Resolves the opening retained earnings account.
	 */
	public function __construct(
		private readonly AssetRecords $records,
		private readonly LeaseTransitionWizard $wizard,
		private readonly LeaseLineAccounts $leaseAccounts,
		private readonly ChartRoleAccounts $roleAccounts,
	) {
	}//end __construct()

	/**
	 * Compute and post the transition, and return the record with its totals and journal.
	 *
	 * @param array<string,mixed> $transition The LeaseTransition record: administration, date, method, expedients.
	 *
	 * @return array<string,mixed> The record to save.
	 *
	 * @throws DomainException When there is no active lease or the opening entries do not balance.
	 *
	 * @spec openspec/specs/bookkeeping-ifrs-rj-dual-gaap/spec.md
	 */
	public function post(array $transition): array {
		$administrationId = (string)($transition['administrationId'] ?? '');
		$method           = (string)($transition['method'] ?? 'modified-retrospective');
		$date             = substr((string)($transition['transitionDate'] ?? ''), 0, 10);
		$expedients       = array_map('boolval', (array)($transition['practicalExpedients'] ?? []));

		$leases = $this->records->records(schema: 'LeaseContract', filters: ['administrationId' => $administrationId, 'status' => 'active']);
		if ($leases === []) {
			throw new DomainException('The administration has no active lease to move onto IFRS 16.');
		}

		$result = $this->wizard->compute(
			leases: $leases,
			method: $method,
			transitionDate: $date,
			practicalExpedients: $expedients
		);

		$lines = $this->openingLines(result: $result, administrationId: $administrationId, method: $result['method']);

		$transition['journalEntryId']      = $this->records->postJournal(journal: $this->journal(transition: $transition, result: $result, lines: $lines));
		$transition['totalRouAsset']       = $result['totalRouAsset'];
		$transition['totalLeaseLiability'] = $result['totalLeaseLiability'];
		$transition['openingRetainedEarningsAdjustment'] = $result['openingRetainedEarningsAdjustment'];
		$transition['leaseCount']          = count($result['recognitions']);
		$transition['disclosureNoteSeed']  = $result['disclosureNoteSeed'];

		return $transition;

	}//end post()

	/**
	 * The journal lines of every recognition, with a full retrospective catch-up on opening retained earnings.
	 *
	 * @param array<string,mixed> $result           The wizard's result.
	 * @param string              $administrationId The administration.
	 * @param string              $method           The transition method.
	 *
	 * @return list<array<string,mixed>> The balanced lines.
	 *
	 * @throws DomainException When the lines do not balance.
	 */
	private function openingLines(array $result, string $administrationId, string $method): array {
		$lines = [];
		$debit = 0;
		foreach ($result['recognitions'] as $entry) {
			foreach ($entry['recognition']['journalLines'] as $line) {
				$cents  = (int)round(((float)$line['amount']) * 100);
				$debit  += $this->signed(side: (string)$line['side'], cents: $cents);
				$lines[] = [
					'accountNumber' => $this->leaseAccounts->accountForLine(line: $line, administrationId: $administrationId),
					'side' => $line['side'],
					'amount' => ($cents / 100),
					'description' => (string)$line['narrative'],
				];
			}
		}

		if ($debit === 0) {
			return $lines;
		}

		if ($method !== 'full-retrospective') {
			throw new DomainException('The opening entries do not balance and the modified retrospective method allows no catch-up.');
		}

		$lines[] = [
			'accountNumber' => $this->roleAccounts->accountFor(role: 'opening-retained-earnings', administrationId: $administrationId),
			'side' => $this->sideToBalance(debitMinusCredit: $debit),
			'amount' => (abs($debit) / 100),
			'description' => 'IFRS 16 full retrospective catch-up',
		];

		return $lines;

	}//end openingLines()

	/**
	 * Debits count positive and credits negative.
	 *
	 * @param string $side  The line's side.
	 * @param int    $cents The amount in cents.
	 *
	 * @return int The signed cents.
	 */
	private function signed(string $side, int $cents): int {
		if ($side === 'debit') {
			return $cents;
		}

		return -$cents;

	}//end signed()

	/**
	 * The side of the line that brings an unbalanced entry to zero.
	 *
	 * @param int $debitMinusCredit The imbalance in cents.
	 *
	 * @return string The side.
	 */
	private function sideToBalance(int $debitMinusCredit): string {
		if ($debitMinusCredit > 0) {
			return 'credit';
		}

		return 'debit';

	}//end sideToBalance()

	/**
	 * The journal entry payload.
	 *
	 * @param array<string,mixed>       $transition The record.
	 * @param array<string,mixed>       $result     The wizard's result.
	 * @param list<array<string,mixed>> $lines      The lines.
	 *
	 * @return array<string,mixed> The payload.
	 */
	private function journal(array $transition, array $result, array $lines): array {
		$date = (string)$result['transitionDate'];

		return [
			'journalNumber'    => sprintf('IFRS16-%s-%s', $date, substr(hash('sha256', (string)($transition['id'] ?? $date)), 0, 8)),
			'entryDate'        => $date,
			'description'      => sprintf('IFRS 16 transition (%s)', (string)$result['method']),
			'lines'            => $lines,
			'journalType'      => 'manual',
			'approvalState'    => 'not-required',
			'administrationId' => (string)($transition['administrationId'] ?? ''),
			'state'            => 'draft',
		];

	}//end journal()
}//end class
