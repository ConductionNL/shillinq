<?php

/**
 * Shillinq PaymentMemorials
 *
 * Hand-booked payment memorials in open periods: the entries a match's payment posting would count twice (task 8.5c3).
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

/**
 * Picks, from an administration's journal entries, the posted memorials booked by hand that move a bank
 * account against a receivables or payables account, dated in a period that is still open.
 *
 * It reads plain arrays and writes nothing (design D8d).
 *
 * @spec openspec/changes/ledger-booking-types/specs/bookkeeping-journal-entries/spec.md
 */
final class PaymentMemorials {

	/**
	 * Period states in which a posting still lands.
	 *
	 * @var list<string>
	 */
	private const OPEN_STATES = ['open', 'closing'];

	/**
	 * Constructor.
	 *
	 * @param list<string> $bankAccounts    The bank's ledger account numbers.
	 * @param list<string> $controlAccounts The receivables and payables account numbers.
	 */
	public function __construct(
		private readonly array $bankAccounts,
		private readonly array $controlAccounts,
	) {
	}//end __construct()

	/**
	 * One row per hand-booked payment memorial dated in an open period, oldest first.
	 *
	 * @param list<array<string,mixed>> $entries The administration's journal entries.
	 * @param list<array<string,mixed>> $periods The administration's fiscal periods.
	 *
	 * @return list<array{id:string,journalNumber:string,entryDate:string,bankAccount:string,controlAccount:string,amount:float}>
	 *
	 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
	 */
	public function inOpenPeriods(array $entries, array $periods): array {
		$isOpen = static fn (array $period): bool => in_array((string) ($period['state'] ?? 'open'), self::OPEN_STATES, true);
		$open   = array_values(array_filter($periods, $isOpen));
		$rows = [];
		foreach ($entries as $entry) {
			$row = $this->row(entry: $entry);
			if ($row !== null && self::isHandBooked(entry: $entry) === true && self::inAny(date: $row['entryDate'], periods: $open) === true) {
				$rows[] = $row;
			}
		}

		usort($rows, static fn (array $a, array $b): int => [$a['entryDate'], $a['journalNumber']] <=> [$b['entryDate'], $b['journalNumber']]);
		return $rows;
	}//end inOpenPeriods()

	/**
	 * A posted manual entry with no source ledger: booked by hand, not by a posting rule.
	 *
	 * @param array<string,mixed> $entry The journal entry.
	 *
	 * @return bool
	 */
	private static function isHandBooked(array $entry): bool {
		$manual = in_array((string) ($entry['journalType'] ?? 'manual'), ['manual', ''], true);

		return $manual === true && ($entry['state'] ?? '') === 'posted' && (string) ($entry['sourceApp'] ?? '') === '';
	}//end isHandBooked()

	/**
	 * The entry as a row when it moves a bank account against a control account, else null.
	 * A control account that is also a bank account counts as the bank.
	 *
	 * @param array<string,mixed> $entry The journal entry.
	 *
	 * @return array{id:string,journalNumber:string,entryDate:string,bankAccount:string,controlAccount:string,amount:float}|null
	 */
	private function row(array $entry): ?array {
		$bank    = self::firstOn(lines: (array) ($entry['lines'] ?? []), accounts: $this->bankAccounts);
		$control = self::firstOn(lines: (array) ($entry['lines'] ?? []), accounts: array_values(array_diff($this->controlAccounts, $this->bankAccounts)));
		if ($bank === null || $control === null) {
			return null;
		}

		return [
			'id'             => (string) ($entry['id'] ?? ''),
			'journalNumber'  => (string) ($entry['journalNumber'] ?? ''),
			'entryDate'      => substr((string) ($entry['entryDate'] ?? ''), 0, 10),
			'bankAccount'    => (string) $bank['accountNumber'],
			'controlAccount' => (string) $control['accountNumber'],
			'amount'         => round((float) ($bank['amount'] ?? 0), 2),
		];
	}//end row()

	/**
	 * The first line booked on one of the accounts.
	 *
	 * @param array<mixed> $lines    The entry's lines.
	 * @param list<string> $accounts The account numbers.
	 *
	 * @return array<string,mixed>|null
	 */
	private static function firstOn(array $lines, array $accounts): ?array {
		foreach ($lines as $line) {
			if (is_array($line) === true && in_array((string) ($line['accountNumber'] ?? ''), $accounts, true) === true) {
				return $line;
			}
		}

		return null;
	}//end firstOn()

	/**
	 * Whether a date falls in one of the periods, bounds included.
	 *
	 * @param string                    $date    The entry date, Y-m-d.
	 * @param list<array<string,mixed>> $periods The open periods.
	 *
	 * @return bool
	 */
	private static function inAny(string $date, array $periods): bool {
		foreach ($periods as $period) {
			if (self::covers(period: $period, date: $date) === true) {
				return true;
			}
		}

		return false;
	}//end inAny()

	/**
	 * Whether the period runs over the date; a period without an end date runs on.
	 *
	 * @param array<string,mixed> $period The period.
	 * @param string              $date   The date, Y-m-d.
	 *
	 * @return bool
	 */
	private static function covers(array $period, string $date): bool {
		$start = substr((string) ($period['startDate'] ?? ''), 0, 10);
		$end   = substr((string) ($period['endDate'] ?? ''), 0, 10);

		return $date !== '' && $start <= $date && ($end === '' || $date <= $end);
	}//end covers()
}//end class
