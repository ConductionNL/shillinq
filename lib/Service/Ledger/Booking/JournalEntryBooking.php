<?php

/**
 * Shillinq JournalEntryBooking
 *
 * A journal entry's posting as a booking of type 7 (memorial), balanced by BookingJournal (design D8, task 8.6).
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
 * Each line of a journal entry on its own ledger and its own side, no main ledger, and the posting
 * rows of the balanced journal.
 *
 * The lines are the ones the journal entry mapping resolves, after a partly deductible account's
 * split. A memorial names its own VAT lines (design D8c), so no VAT code is applied and none is
 * generated. An entry whose debits and credits differ is refused by the journal, not stored.
 *
 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
 */
final class JournalEntryBooking {

	/**
	 * Book on the administration's ledgers.
	 *
	 * @param MappedPostingLines $mapped The mapped lines on the administration's ledgers.
	 *
	 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
	 */
	public function __construct(
		private readonly MappedPostingLines $mapped,
	) {
	}//end __construct()

	/**
	 * The entry's type 7 posting: the same header, every line on its ledger and side, balanced or refused.
	 *
	 * @param array{header:array<string,mixed>,lines:list<array<string,mixed>>} $entry The mapped journal entry.
	 *
	 * @return array{header:array<string,mixed>,lines:list<array<string,mixed>>}
	 *
	 * @throws UnbalancedJournalException When the entry's debits and credits differ.
	 *
	 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
	 */
	public function posting(array $entry): array {
		$booking = [
			'type'    => BookingType::Memorial->value,
			'inExVat' => 'ex',
			'lines'   => array_map(fn (array $line): array => $this->mapped->bookingLine(line: $line, keepSide: true), $entry['lines']),
		];

		return $this->mapped->posted(header: $entry['header'], booking: $booking);
	}//end posting()
}//end class
