<?php

/**
 * Shillinq BookingContext
 *
 * An administration's linked VAT codes, ledgers and account numbers by role, as a booking builder reads them (design D8).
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
 * What a native booking builder needs of its administration: the VAT code of a tariff in a
 * direction, the ledger identity of an account number, and the account number of a role.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) VatCodeTable is a pure lookup with no state to inject.
 *
 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
 */
final class BookingContext {

	/**
	 * Hold the administration's codes, ledgers and roles.
	 *
	 * @param array<string,array<string,mixed>> $codes   Linked VAT codes by code, as VatCodeTable answers them.
	 * @param array{ledgers: AccountLedgers, accounts: array<string,string>} $books The ledgers and account numbers by role.
	 * @param array<string,array<string,mixed>> $pending The unlinked codes with their tariff and direction, so a refusal names them.
	 *
	 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
	 */
	public function __construct(
		private readonly array $codes,
		private readonly array $books,
		private readonly array $pending = [],
	) {
	}//end __construct()

	/**
	 * The one linked VAT code that applies a tariff in a direction.
	 *
	 * When only an unlinked code applies the tariff, the refusal names that code.
	 *
	 * @param string $tariff    The tariff code.
	 * @param string $direction `output` (sales) or `input` (purchases).
	 *
	 * @return string
	 *
	 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
	 */
	public function codeFor(string $tariff, string $direction): string {
		$table = ['codes' => $this->codes, 'pending' => $this->pending];

		return VatCodeTable::codeIn(table: $table, use: ['tariffCode' => $tariff, 'direction' => $direction]);
	}//end codeFor()

	/**
	 * The account number of a role; '' when the administration names none.
	 *
	 * @param string $role The role, such as `payables`.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
	 */
	public function accountOf(string $role): string {
		return (string) ($this->books['accounts'][$role] ?? '');
	}//end accountOf()

	/**
	 * The ledger identity of an account number.
	 *
	 * @param string $accountNumber The account number.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
	 */
	public function ledgerOf(string $accountNumber): string {
		return $this->books['ledgers']->ledgerIdOf(accountNumber: $accountNumber);
	}//end ledgerOf()
}//end class
