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
		$result = $this->wizard->compute(
			leases: $this->activeLeases(administrationId: (string)($transition['administrationId'] ?? '')),
			method: (string)($transition['method'] ?? 'modified-retrospective'),
			transitionDate: substr((string)($transition['transitionDate'] ?? ''), 0, 10),
			practicalExpedients: array_map('boolval', (array)($transition['practicalExpedients'] ?? []))
		);

		$lines   = $this->openingLines(result: $result, administrationId: (string)($transition['administrationId'] ?? ''));
		$journal = $this->journal(transition: $transition, result: $result);

		$journal['lines'] = $lines;

		$transition['journalEntryId'] = $this->records->postJournal(journal: $journal);

		return $this->recorded(transition: $transition, result: $result);

	}//end post()

	/**
	 * The administration's active leases.
	 *
	 * @param string $administrationId The administration.
	 *
	 * @return list<array<string,mixed>> The leases.
	 *
	 * @throws DomainException When there is none.
	 */
	private function activeLeases(string $administrationId): array {
		$leases = $this->records->records(schema: 'LeaseContract', filters: ['administrationId' => $administrationId, 'status' => 'active']);
		if ($leases === []) {
			throw new DomainException('The administration has no active lease to move onto IFRS 16.');
		}

		return $leases;

	}//end activeLeases()

	/**
	 * The record with the run's totals and the posted journal entry.
	 *
	 * @param array<string,mixed> $transition The record.
	 * @param array<string,mixed> $result     The wizard's result.
	 *
	 * @return array<string,mixed> The record to save.
	 */
	private function recorded(array $transition, array $result): array {
		return array_merge(
			$transition,
			[
				'totalRouAsset' => $result['totalRouAsset'],
				'totalLeaseLiability' => $result['totalLeaseLiability'],
				'openingRetainedEarningsAdjustment' => $result['openingRetainedEarningsAdjustment'],
				'leaseCount' => count($result['recognitions']),
				'disclosureNoteSeed' => $result['disclosureNoteSeed'],
			]
		);

	}//end recorded()

	/**
	 * The journal lines of every recognition, with a full retrospective catch-up on opening retained earnings.
	 *
	 * @param array<string,mixed> $result           The wizard's result.
	 * @param string              $administrationId The administration.
	 *
	 * @return list<array<string,mixed>> The balanced lines.
	 *
	 * @throws DomainException When the lines do not balance and the method allows no catch-up.
	 */
	private function openingLines(array $result, string $administrationId): array {
		$lines = $this->recognitionLines(result: $result, administrationId: $administrationId);
		$debit = $this->imbalance(lines: $lines);
		if ($debit === 0) {
			return $lines;
		}

		if ($result['method'] !== 'full-retrospective') {
			throw new DomainException('The opening entries do not balance and the modified retrospective method allows no catch-up.');
		}

		$lines[] = $this->catchUpLine(debit: $debit, administrationId: $administrationId);

		return $lines;

	}//end openingLines()

	/**
	 * The line that takes the imbalance to opening retained earnings.
	 *
	 * @param int    $debit            Debits less credits, in cents.
	 * @param string $administrationId The administration.
	 *
	 * @return array<string,mixed> The line.
	 */
	private function catchUpLine(int $debit, string $administrationId): array {
		return [
			'accountNumber' => $this->roleAccounts->accountFor(role: 'opening-retained-earnings', administrationId: $administrationId),
			'side' => $this->sideToBalance(debitMinusCredit: $debit),
			'amount' => (abs($debit) / 100),
			'description' => 'IFRS 16 full retrospective catch-up',
		];

	}//end catchUpLine()

	/**
	 * The journal lines of every recognition, on their ledger accounts.
	 *
	 * @param array<string,mixed> $result           The wizard's result.
	 * @param string              $administrationId The administration.
	 *
	 * @return list<array<string,mixed>> The lines.
	 */
	private function recognitionLines(array $result, string $administrationId): array {
		$lines = [];
		foreach ($result['recognitions'] as $entry) {
			foreach ($entry['recognition']['journalLines'] as $line) {
				$lines[] = [
					'accountNumber' => $this->leaseAccounts->accountForLine(line: $line, administrationId: $administrationId),
					'side' => $line['side'],
					'amount' => (round(((float)$line['amount']) * 100) / 100),
					'description' => (string)$line['narrative'],
				];
			}
		}

		return $lines;

	}//end recognitionLines()

	/**
	 * Debits less credits of the lines, in cents.
	 *
	 * @param list<array<string,mixed>> $lines The lines.
	 *
	 * @return int The imbalance in cents.
	 */
	private function imbalance(array $lines): int {
		$debit = 0;
		foreach ($lines as $line) {
			$debit += $this->signed(side: (string)$line['side'], cents: (int)round(((float)$line['amount']) * 100));
		}

		return $debit;

	}//end imbalance()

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
	 * @param array<string,mixed> $transition The record.
	 * @param array<string,mixed> $result     The wizard's result.
	 *
	 * @return array<string,mixed> The payload.
	 */
	private function journal(array $transition, array $result): array {
		$date = (string)$result['transitionDate'];

		return [
			'journalNumber'    => sprintf('IFRS16-%s-%s', $date, substr(hash('sha256', (string)($transition['id'] ?? $date)), 0, 8)),
			'entryDate'        => $date,
			'description'      => sprintf('IFRS 16 transition (%s)', (string)$result['method']),
			'lines'            => [],
			'journalType'      => 'manual',
			'approvalState'    => 'not-required',
			'administrationId' => (string)($transition['administrationId'] ?? ''),
			'state'            => 'draft',
		];

	}//end journal()
}//end class
