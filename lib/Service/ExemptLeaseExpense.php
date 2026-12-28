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

		$numbers = $this->numbersOf(accounts: $accounts, subtype: $subtype);
		if ($numbers === []) {
			throw new ExemptLeaseAccountMissingException(subtype: $subtype);
		}

		return (string) min($numbers);
	}//end expenseAccount()

	/**
	 * The numbers of the accounts that carry a lease account subtype.
	 *
	 * @param list<array<string,mixed>> $accounts The administration's accounts.
	 * @param string                    $subtype  The subtype.
	 *
	 * @return list<string>
	 *
	 * @spec openspec/specs/bookkeeping-lease-exemptions/spec.md#req-le-002-short-term-exemption-ifrs-165-applies-to-leases-with-non-cancellable-term-12-months
	 */
	private function numbersOf(array $accounts, string $subtype): array {
		$carrying = array_filter($accounts, static fn (array $account): bool => ($account['leaseAccountSubtype'] ?? null) === $subtype);
		$numbers  = array_map(static fn (array $account): string => trim((string) ($account['accountNumber'] ?? '')), $carrying);

		return array_values(array_filter($numbers, static fn (string $number): bool => $number !== ''));
	}//end numbersOf()

	/**
	 * The journal lines of one exempt-lease payment: debit the expense account, credit the bank.
	 *
	 * @param ExemptLeasePosting $posting The lease, accounts, bank account and the payment amount.
	 *
	 * @return list<array{side:string,accountNumber:string,amount:float,narrative:string}>
	 *
	 * @throws ExemptLeaseAccountMissingException When no account carries the expense subtype.
	 *
	 * @spec openspec/specs/bookkeeping-lease-exemptions/spec.md#req-le-006-exempt-lease-gl-postings-shall-use-dedicated-account-subtypes
	 */
	public function paymentLines(ExemptLeasePosting $posting): array {
		$classification = (string) ($posting->lease['classification'] ?? '');
		$expenseAccount = $this->expenseAccount(classification: $classification, accounts: $posting->accounts);
		$amount         = $this->calculator->fromCents(cents: $this->calculator->toCents(amount: $posting->amount));
		$narrative      = 'IFRS 16 '.$classification.' lease expense '.(string) ($posting->lease['leaseNumber'] ?? '');

		return [
			['side' => 'debit', 'accountNumber' => $expenseAccount, 'amount' => $amount, 'narrative' => $narrative],
			['side' => 'credit', 'accountNumber' => $posting->bankAccount, 'amount' => $amount, 'narrative' => $narrative],
		];
	}//end paymentLines()
	/**
	 * The journal entry of one month's straight-line expense of an exempt lease, ready to save and post.
	 *
	 * Its journal number is derived from the administration, the lease and the month, so a
	 * second run for the same month can find the entry it already booked.
	 *
	 * @param ExemptLeasePosting $posting The lease, accounts, bank account and the month.
	 *
	 * @return array<string,mixed>
	 *
	 * @throws ExemptLeaseAccountMissingException When no account carries the expense subtype.
	 *
	 * @spec openspec/specs/bookkeeping-lease-exemptions/spec.md#req-le-006-exempt-lease-gl-postings-shall-use-dedicated-account-subtypes
	 */
	public function monthJournal(ExemptLeasePosting $posting): array {
		$lease = $posting->lease;
		$lines = $this->paymentLines(posting: $posting->withAmount(amount: $this->monthlyExpense(lease: $lease)));
		$text  = $lines[0]['narrative'].' ('.$posting->month.')';

		return [
			'journalNumber'    => $this->journalNumber(lease: $lease, month: $posting->month),
			'entryDate'        => $posting->month.'-01',
			'description'      => $text,
			'lines'            => $this->journalLines(lines: $lines, text: $text),
			'journalType'      => 'manual',
			'approvalState'    => 'not-required',
			'administrationId' => (string) ($lease['administrationId'] ?? ''),
			'state'            => 'draft',
		];
	}//end monthJournal()

	/**
	 * The journal number derived from the administration, the lease and the month.
	 *
	 * @param array<string,mixed> $lease The exempt LeaseContract.
	 * @param string              $month The month, as Y-m.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/bookkeeping-lease-exemptions/spec.md#req-le-002-short-term-exemption-ifrs-165-applies-to-leases-with-non-cancellable-term-12-months
	 */
	private function journalNumber(array $lease, string $month): string {
		$admin = (string) ($lease['administrationId'] ?? '');
		$key   = (string) ($lease['id'] ?? ($lease['leaseNumber'] ?? ''));

		return 'LSE-'.substr(hash('sha256', $admin.'|'.$key.'|'.$month), 0, 10);
	}//end journalNumber()

	/**
	 * The payment lines as journal lines that all carry the entry's description.
	 *
	 * @param list<array{side:string,accountNumber:string,amount:float,narrative:string}> $lines The payment lines.
	 * @param string                                                                     $text  The entry's description.
	 *
	 * @return list<array{accountNumber:string,side:string,amount:float,description:string}>
	 *
	 * @spec openspec/specs/bookkeeping-lease-exemptions/spec.md#req-le-002-short-term-exemption-ifrs-165-applies-to-leases-with-non-cancellable-term-12-months
	 */
	private function journalLines(array $lines, string $text): array {
		return array_map(
			static fn (array $line): array => [
				'accountNumber' => $line['accountNumber'],
				'side'          => $line['side'],
				'amount'        => $line['amount'],
				'description'   => $text,
			],
			$lines
		);
	}//end journalLines()
}//end class
