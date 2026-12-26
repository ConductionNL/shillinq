<?php

/**
 * Shillinq BookedPosting
 *
 * A mapped posting rebuilt from a booking's balanced journal lines, in cents (design D8).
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
 * The shared step of the bookings that keep a mapper's header: balance the booking without VAT
 * codes, and turn each journal line back into a posting row in cents.
 *
 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
 */
final class BookedPosting {

	/**
	 * The posting with the mapper's header and the rows of the balanced booking.
	 *
	 * @param array<string,mixed> $header  The mapped posting's header.
	 * @param array<string,mixed> $booking The booking to balance.
	 *
	 * @return array{header:array<string,mixed>,lines:list<array<string,mixed>>}
	 *
	 * @throws UnbalancedJournalException When the booking does not balance.
	 *
	 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
	 */
	public function posting(array $header, array $booking): array {
		$lines = (new BookingJournal(vatCodes: []))->lines(booking: $booking);

		return ['header' => $header, 'lines' => array_values(array_map(self::row(...), $lines))];
	}//end posting()

	/**
	 * A mapped line's fields other than its side and amount, which the journal decides.
	 *
	 * @param array<string,mixed> $line A mapped line.
	 *
	 * @return array<string,mixed>
	 *
	 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
	 */
	public function carry(array $line): array {
		unset($line['side'], $line['cents']);

		return $line;
	}//end carry()

	/**
	 * A journal line as a posting row in cents.
	 *
	 * @param array<string,mixed> $line A journal line.
	 *
	 * @return array<string,mixed>
	 */
	private static function row(array $line): array {
		$line['cents'] = (int) $line['amount'];
		unset($line['amount']);

		return $line;
	}//end row()
}//end class
