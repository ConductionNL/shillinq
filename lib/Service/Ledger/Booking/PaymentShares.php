<?php

/**
 * Shillinq PaymentShares
 *
 * The share of a bank line each matched invoice takes, for a payment booked as type 3 or 4 (design D8d,
 * task 8.5c).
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
 * One share per matched invoice, adding up to the bank line to the cent.
 *
 * A match on one invoice books the whole line on it, also a part payment. A match on several
 * invoices pays each in full: their amounts must add up to the line to the cent, as the match
 * itself requires; a difference is refused. Each share carries the invoice it settles under the
 * given field.
 *
 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
 */
final class PaymentShares {

	/**
	 * The shares of a line over its matched invoices.
	 *
	 * @param float                                     $lineAmount The bank line amount in euros (sign ignored).
	 * @param list<array{id: string, amount: float|int}> $invoices   The matched invoices and their open amounts.
	 * @param string                                    $field      The field that names the invoice on a share.
	 *
	 * @return list<array{amount: float, carry: array<string,string>}> The shares for `BankLineBooking::paymentRows`.
	 *
	 * @throws DomainException When there is no invoice, or several do not add up to the line.
	 *
	 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
	 */
	public static function overInvoices(float $lineAmount, array $invoices, string $field): array {
		$line = abs(self::cents(amount: $lineAmount));
		if ($invoices === []) {
			throw new DomainException(message: 'A payment needs at least one invoice.');
		}

		if (count(value: $invoices) === 1) {
			return [self::share(cents: $line, id: (string) $invoices[0]['id'], field: $field)];
		}

		$cents = array_map(static fn (array $invoice): int => abs(self::cents(amount: $invoice['amount'])), $invoices);
		if (array_sum($cents) !== $line) {
			throw new DomainException(message: sprintf('The invoices add up to %d cents, the bank line is %d cents.', array_sum($cents), $line));
		}

		$shares = [];
		foreach ($invoices as $index => $invoice) {
			$shares[] = self::share(cents: $cents[$index], id: (string) $invoice['id'], field: $field);
		}

		return $shares;
	}//end overInvoices()

	/**
	 * One share.
	 *
	 * @param integer $cents The share in cents.
	 * @param string  $id    The invoice id.
	 * @param string  $field The field that names the invoice.
	 *
	 * @return array{amount: float, carry: array<string,string>}
	 */
	private static function share(int $cents, string $id, string $field): array {
		return ['amount' => round($cents / 100, 2), 'carry' => [$field => $id]];
	}//end share()

	/**
	 * A euro amount in cents, half away from zero.
	 *
	 * @param mixed $amount The amount in euros.
	 *
	 * @return integer
	 */
	private static function cents(mixed $amount): int {
		return (int) round(((float) $amount) * 100);
	}//end cents()
}//end class
