<?php

/**
 * Exempt Lease Posting
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * What one exempt-lease posting needs: the lease, the administration's
 * accounts, the bank account that pays, the month and the amount.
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
 * @spec openspec/specs/bookkeeping-lease-exemptions/spec.md#req-le-006-exempt-lease-gl-postings-shall-use-dedicated-account-subtypes
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service;

/**
 * The inputs of one exempt-lease posting.
 *
 * @spec openspec/specs/bookkeeping-lease-exemptions/spec.md#req-le-006-exempt-lease-gl-postings-shall-use-dedicated-account-subtypes
 */
final class ExemptLeasePosting {

	/**
	 * Construct the posting.
	 *
	 * @param array<string,mixed>       $lease       The exempt LeaseContract.
	 * @param list<array<string,mixed>> $accounts    The administration's accounts.
	 * @param string                    $bankAccount The bank account number that pays.
	 * @param string                    $month       The month, as Y-m (a month journal only).
	 * @param float                     $amount      The payment (a payment's lines only).
	 */
	public function __construct(
		public readonly array $lease,
		public readonly array $accounts,
		public readonly string $bankAccount,
		public readonly string $month = '',
		public readonly float $amount = 0.0,
	) {
	}//end __construct()

	/**
	 * The same posting for another lease.
	 *
	 * @param array<string,mixed> $lease The exempt LeaseContract.
	 *
	 * @return self
	 *
	 * @spec openspec/specs/bookkeeping-lease-exemptions/spec.md#req-le-006-exempt-lease-gl-postings-shall-use-dedicated-account-subtypes
	 */
	public function withLease(array $lease): self {
		return new self(lease: $lease, accounts: $this->accounts, bankAccount: $this->bankAccount, month: $this->month, amount: $this->amount);
	}//end withLease()

	/**
	 * The same posting for another month.
	 *
	 * @param string $month The month, as Y-m.
	 *
	 * @return self
	 *
	 * @spec openspec/specs/bookkeeping-lease-exemptions/spec.md#req-le-006-exempt-lease-gl-postings-shall-use-dedicated-account-subtypes
	 */
	public function withMonth(string $month): self {
		return new self(lease: $this->lease, accounts: $this->accounts, bankAccount: $this->bankAccount, month: $month, amount: $this->amount);
	}//end withMonth()

	/**
	 * The same posting for another amount.
	 *
	 * @param float $amount The payment.
	 *
	 * @return self
	 *
	 * @spec openspec/specs/bookkeeping-lease-exemptions/spec.md#req-le-006-exempt-lease-gl-postings-shall-use-dedicated-account-subtypes
	 */
	public function withAmount(float $amount): self {
		return new self(lease: $this->lease, accounts: $this->accounts, bankAccount: $this->bankAccount, month: $this->month, amount: $amount);
	}//end withAmount()
}//end class
