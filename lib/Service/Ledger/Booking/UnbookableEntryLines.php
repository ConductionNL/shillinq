<?php

/**
 * Shillinq UnbookableEntryLines
 *
 * Journal entry lines the journal path would refuse because their account number names no single ledger (task 8.6b1).
 *
 * @category Service
 * @package  OCA\Shillinq\Service\Ledger\Booking
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service\Ledger\Booking;

use DomainException;

/**
 * Lists the lines of journal entries whose account number no account carries, or two accounts share.
 *
 * A type 7 booking names every line's ledger by identity (`AccountLedgers`), so such a line is
 * refused once the JournalEntry post declarations say `booking: journal`. This lists them first,
 * so a bookkeeper fixes the chart before the switch. It only reads.
 *
 * @spec openspec/changes/ledger-booking-types/specs/bookkeeping-journal-entries/spec.md
 */
final class UnbookableEntryLines {

	/**
	 * Constructor.
	 *
	 * @param AccountLedgers $ledgers The administration's accounts by number.
	 *
	 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
	 */
	public function __construct(
		private readonly AccountLedgers $ledgers,
	) {
	}//end __construct()

	/**
	 * One row per refused line, in entry order.
	 *
	 * @param list<array<string,mixed>> $entries The journal entries.
	 *
	 * @return list<array{id:string,journalNumber:string,accountNumber:string,reason:string}>
	 *
	 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
	 */
	public function inEntries(array $entries): array {
		$rows = [];
		foreach ($entries as $entry) {
			$rows = array_merge($rows, $this->ofEntry(entry: $entry));
		}

		return $rows;
	}//end inEntries()

	/**
	 * The refused lines of one entry, each account number once.
	 *
	 * @param array<string,mixed> $entry The journal entry.
	 *
	 * @return list<array{id:string,journalNumber:string,accountNumber:string,reason:string}>
	 */
	private function ofEntry(array $entry): array {
		$numbers = array_map(static fn (mixed $line): string => trim((string) (((array) $line)['accountNumber'] ?? '')), (array) ($entry['lines'] ?? []));
		$rows    = [];
		foreach (array_unique($numbers) as $number) {
			$reason = $this->refusal(accountNumber: $number);
			if ($reason !== '') {
				$rows[] = [
					'id'            => (string) ($entry['id'] ?? ''),
					'journalNumber' => (string) ($entry['journalNumber'] ?? ''),
					'accountNumber' => $number,
					'reason'        => $reason,
				];
			}
		}

		return $rows;
	}//end ofEntry()

	/**
	 * Why the journal would refuse an account number, or '' when it names one ledger.
	 *
	 * @param string $accountNumber The line's account number.
	 *
	 * @return string
	 */
	private function refusal(string $accountNumber): string {
		try {
			$this->ledgers->ledgerIdOf(accountNumber: $accountNumber);
		} catch (DomainException $exception) {
			return $exception->getMessage();
		}

		return '';
	}//end refusal()
}//end class
