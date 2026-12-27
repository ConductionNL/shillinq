<?php

/**
 * Exempt Lease Expense
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The straight-line expense of a short-term or low-value exempt lease and
 * the journal lines that post it (REQ-LE-002 to REQ-LE-004, REQ-LE-006): the
 * expense goes to the administration's account marked with the lease's
 * expense subtype, the payment comes from its bank account. An
 * administration without such an account gets the error REQ-LE-006 names,
 * so the operator knows which account to create.
 *
 * Pure: the caller hands in the administration's accounts and its bank
 * account, and books the lines.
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

use InvalidArgumentException;

/**
 * Straight-line expense lines for an exempt lease.
 *
 * @spec openspec/specs/bookkeeping-lease-exemptions/spec.md#req-le-006-exempt-lease-gl-postings-shall-use-dedicated-account-subtypes
 */
class ExemptLeaseExpense {

	/**
	 * The account subtype each exempt classification posts its expense to.
	 *
	 * @var array<string,string>
	 */
	public const EXPENSE_SUBTYPE = [
		LeaseExemptionClassifier::SHORT_TERM_EXEMPT => 'short-term-lease-expense',
		LeaseExemptionClassifier::LOW_VALUE_EXEMPT  => 'low-value-lease-expense',
	];

	/**
	 * The calculator that knows payment frequencies and cent rounding.
	 *
	 * @var LeaseAmortizationCalculator
	 */
	private LeaseAmortizationCalculator $calculator;

	/**
	 * Construct the service.
	 */
	public function __construct() {
		$this->calculator = new LeaseAmortizationCalculator();
	}//end __construct()

	/**
	 * The monthly straight-line expense: the total contractual payments spread over the term in months (REQ-LE-002).
	 *
	 * @param array<string,mixed> $lease The exempt LeaseContract.
	 *
	 * @return float
	 *
	 * @spec openspec/specs/bookkeeping-lease-exemptions/spec.md#req-le-002-short-term-exemption-ifrs-165-applies-to-leases-with-non-cancellable-term-12-months
	 */
	public function monthlyExpense(array $lease): float {
		$months = (int) ($lease['nonCancellableTermMonths'] ?? 0);
		if ($months <= 0) {
			return 0.0;
		}

		$perYear  = $this->calculator->periodsPerYear(paymentFrequency: (string) ($lease['paymentFrequency'] ?? 'monthly'));
		$payments = (int) round($months * $perYear / 12);
		$total    = $this->calculator->toCents(amount: $lease['basePaymentAmount'] ?? 0) * $payments;

		return $this->calculator->fromCents(cents: (int) round($total / $months));
	}//end monthlyExpense()

	/**
	 * The expense account of a classification among the administration's accounts.
	 *
	 * @param string                         $classification The lease's classification.
	 * @param list<array<string,mixed>>      $accounts       The administration's accounts.
	 *
	 * @return string The account number, the lowest when two carry the subtype.
	 *
	 * @throws InvalidArgumentException When the lease is not exempt.
	 * @throws ExemptLeaseAccountMissingException When no account carries the subtype.
	 *
	 * @spec openspec/specs/bookkeeping-lease-exemptions/spec.md#req-le-006-exempt-lease-gl-postings-shall-use-dedicated-account-subtypes
	 */
	public function expenseAccount(string $classification, array $accounts): string {
		$subtype = self::EXPENSE_SUBTYPE[$classification] ?? null;
		if ($subtype === null) {
			throw new InvalidArgumentException(message: 'A '.$classification.' lease is not exempt and posts no straight-line expense.');
		}

		$numbers = [];
		foreach ($accounts as $account) {
			$number = trim((string) ($account['accountNumber'] ?? ''));
			if ($number !== '' && ($account['leaseAccountSubtype'] ?? null) === $subtype) {
				$numbers[] = $number;
			}
		}

		if ($numbers === []) {
			throw new ExemptLeaseAccountMissingException(subtype: $subtype);
		}

		return (string) min($numbers);
	}//end expenseAccount()

	/**
	 * The journal lines of one exempt-lease payment: debit the expense account, credit the bank.
	 *
	 * @param array<string,mixed>       $lease       The exempt LeaseContract.
	 * @param list<array<string,mixed>> $accounts    The administration's accounts.
	 * @param string                    $bankAccount The bank account number that pays.
	 * @param float                     $amount      The payment.
	 *
	 * @return list<array{side:string,accountNumber:string,amount:float,narrative:string}>
	 *
	 * @throws ExemptLeaseAccountMissingException When no account carries the expense subtype.
	 *
	 * @spec openspec/specs/bookkeeping-lease-exemptions/spec.md#req-le-006-exempt-lease-gl-postings-shall-use-dedicated-account-subtypes
	 */
	public function paymentLines(array $lease, array $accounts, string $bankAccount, float $amount): array {
		$classification = (string) ($lease['classification'] ?? '');
		$expenseAccount = $this->expenseAccount(classification: $classification, accounts: $accounts);
		$amount         = $this->calculator->fromCents(cents: $this->calculator->toCents(amount: $amount));
		$narrative      = 'IFRS 16 '.$classification.' lease expense '.(string) ($lease['leaseNumber'] ?? '');

		return [
			['side' => 'debit', 'accountNumber' => $expenseAccount, 'amount' => $amount, 'narrative' => $narrative],
			['side' => 'credit', 'accountNumber' => $bankAccount, 'amount' => $amount, 'narrative' => $narrative],
		];
	}//end paymentLines()
	/**
	 * The journal entry of one month's straight-line expense of an exempt lease, ready to save and post.
	 *
	 * Its journal number is derived from the administration, the lease and the month, so a
	 * second run for the same month can find the entry it already booked.
	 *
	 * @param array<string,mixed>       $lease       The exempt LeaseContract.
	 * @param list<array<string,mixed>> $accounts    The administration's accounts.
	 * @param string                    $bankAccount The bank account number that pays.
	 * @param string                    $month       The month, as Y-m.
	 *
	 * @return array<string,mixed>
	 *
	 * @throws ExemptLeaseAccountMissingException When no account carries the expense subtype.
	 *
	 * @spec openspec/specs/bookkeeping-lease-exemptions/spec.md#req-le-006-exempt-lease-gl-postings-shall-use-dedicated-account-subtypes
	 */
	public function monthJournal(array $lease, array $accounts, string $bankAccount, string $month): array {
		$lines = $this->paymentLines(
			lease: $lease,
			accounts: $accounts,
			bankAccount: $bankAccount,
			amount: $this->monthlyExpense(lease: $lease)
		);
		$text  = $lines[0]['narrative'].' ('.$month.')';
		$admin = (string) ($lease['administrationId'] ?? '');
		$lease = (string) ($lease['id'] ?? ($lease['leaseNumber'] ?? ''));

		return [
			'journalNumber'    => 'LSE-'.substr(hash('sha256', $admin.'|'.$lease.'|'.$month), 0, 10),
			'entryDate'        => $month.'-01',
			'description'      => $text,
			'lines'            => array_map(
				static fn (array $line): array => [
					'accountNumber' => $line['accountNumber'],
					'side'          => $line['side'],
					'amount'        => $line['amount'],
					'description'   => $text,
				],
				$lines
			),
			'journalType'      => 'manual',
			'approvalState'    => 'not-required',
			'administrationId' => $admin,
			'state'            => 'draft',
		];
	}//end monthJournal()
}//end class
