<?php

/**
 * Shillinq AccountLedgers
 *
 * Finds the ledger identity of an account number for a native booking's line (design D8, task 8.3).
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
 * An administration's accounts by account number, each named by its identity.
 *
 * A native document names its accounts by number; a journal line names its
 * ledger by identity. A number no account carries, or that two accounts share,
 * is refused with the number (and both identities) named: a line is never
 * joined to a ledger by luck.
 *
 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
 */
final class AccountLedgers {

	/**
	 * Identities per account number.
	 *
	 * @var array<string,list<string>>
	 */
	private readonly array $byNumber;

	/**
	 * Index the accounts by number.
	 *
	 * @param array<int,array<string,mixed>> $accounts Account objects of one administration: `id` and `accountNumber`.
	 *
	 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
	 */
	public function __construct(array $accounts) {
		$byNumber = [];
		foreach ($accounts as $account) {
			$number   = trim((string) ($account['accountNumber'] ?? ''));
			$identity = (string) ($account['id'] ?? ($account['uuid'] ?? ''));
			if ($number !== '' && $identity !== '') {
				$byNumber[$number][$identity] = $identity;
			}
		}

		$this->byNumber = array_map(callback: 'array_values', array: $byNumber);
	}//end __construct()

	/**
	 * The ledger identity of an account number.
	 *
	 * @param string $accountNumber The account number a document names.
	 *
	 * @return string
	 *
	 * @throws DomainException When no account, or more than one, carries the number.
	 *
	 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
	 */
	public function ledgerIdOf(string $accountNumber): string {
		$identities = ($this->byNumber[trim($accountNumber)] ?? []);
		if ($identities === []) {
			throw new DomainException(message: sprintf('No account carries number %s.', $accountNumber));
		}

		if (count(value: $identities) > 1) {
			$shared = implode(separator: ', ', array: $identities);
			throw new DomainException(message: sprintf('Account number %s is shared by %s; name the ledger by identity.', $accountNumber, $shared));
		}

		return $identities[0];
	}//end ledgerIdOf()
	/**
	 * The account number of a ledger identity: how a generated VAT line, which names only its ledger, gets its number.
	 *
	 * @param string $ledgerId The ledger's identity.
	 *
	 * @return string
	 *
	 * @throws DomainException When no account has the identity.
	 *
	 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
	 */
	public function accountNumberOf(string $ledgerId): string {
		foreach ($this->byNumber as $number => $identities) {
			if (in_array(needle: $ledgerId, haystack: $identities, strict: true) === true) {
				return (string) $number;
			}
		}

		throw new DomainException(message: sprintf('No account has identity %s.', $ledgerId));
	}//end accountNumberOf()
}//end class
