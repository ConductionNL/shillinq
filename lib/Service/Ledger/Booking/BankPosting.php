<?php

/**
 * Shillinq BankPosting
 *
 * A bank line as it is posted: the line, the bank's ledger account and, for a payment of open
 * items, the receivables or payables account it settles (task 8.5).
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
 * A bank line with the accounts it posts to: the bank's ledger and, for a payment, its control account.
 *
 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
 */
final class BankPosting {

	/**
	 * Hold the line and its accounts.
	 *
	 * @param array<string,mixed> $line           The bank line (`amount` signed, in euros).
	 * @param string              $bankAccount    The bank's ledger account number.
	 * @param string              $controlAccount The receivables or payables account a payment settles, empty otherwise.
	 */
	public function __construct(
		public readonly array $line,
		public readonly string $bankAccount,
		public readonly string $controlAccount = '',
	) {
	}//end __construct()

	/**
	 * The line's absolute amount in cents, half away from zero.
	 *
	 * @return integer
	 *
	 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
	 */
	public function cents(): int {
		return abs((int) round(((float) ($this->line['amount'] ?? 0)) * 100));
	}//end cents()

	/**
	 * Whether money comes in: a positive amount.
	 *
	 * @return boolean
	 *
	 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
	 */
	public function isMoneyIn(): bool {
		return round(((float) ($this->line['amount'] ?? 0)) * 100) > 0;
	}//end isMoneyIn()
}//end class
