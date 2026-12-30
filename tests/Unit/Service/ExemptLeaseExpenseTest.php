<?php

/**
 * ExemptLeaseExpenseTest — exempt-lease expense posts straight-line to its dedicated account.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use InvalidArgumentException;
use OCA\Shillinq\Service\ExemptLeaseAccountMissingException;
use OCA\Shillinq\Service\ExemptLeaseExpense;
use OCA\Shillinq\Service\ExemptLeasePosting;
use OCA\Shillinq\Service\LeaseAmortizationCalculator;
use OCA\Shillinq\Support\Cents;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Service\ExemptLeaseExpense and its missing-account exception.
 */
#[CoversClass(ExemptLeaseExpense::class)]
#[CoversClass(ExemptLeaseAccountMissingException::class)]
#[UsesClass(ExemptLeasePosting::class)]
#[UsesClass(LeaseAmortizationCalculator::class)]
#[UsesClass(Cents::class)]
final class ExemptLeaseExpenseTest extends TestCase {

	/**
	 * An administration's accounts: two short-term expense accounts and one low-value one.
	 *
	 * @var list<array<string,mixed>>
	 */
	private const ACCOUNTS = [
		['accountNumber' => '4420', 'leaseAccountSubtype' => 'short-term-lease-expense'],
		['accountNumber' => '4410', 'leaseAccountSubtype' => 'short-term-lease-expense'],
		['accountNumber' => '4430', 'leaseAccountSubtype' => 'low-value-lease-expense'],
		['accountNumber' => '1020', 'postingRole' => 'bank'],
	];

	/**
	 * A 12-month vehicle lease of 500 a month: 500 a month straight-line.
	 *
	 * @return void
	 */
	public function testMonthlyExpenseIsTheTotalSpreadOverTheTerm(): void {
		$expense = new ExemptLeaseExpense();

		$monthly   = ['nonCancellableTermMonths' => 12, 'paymentFrequency' => 'monthly', 'basePaymentAmount' => 500];
		$quarterly = ['nonCancellableTermMonths' => 12, 'paymentFrequency' => 'quarterly', 'basePaymentAmount' => 1000];

		self::assertSame(expected: 500.0, actual: $expense->monthlyExpense(lease: $monthly));
		self::assertSame(expected: 333.33, actual: $expense->monthlyExpense(lease: $quarterly));
		self::assertSame(expected: 0.0, actual: $expense->monthlyExpense(lease: ['nonCancellableTermMonths' => 0]));
	}//end testMonthlyExpenseIsTheTotalSpreadOverTheTerm()

	/**
	 * Scenario: a short-term-exempt payment debits the short-term expense account and credits the bank.
	 *
	 * @return void
	 */
	public function testShortTermPaymentPostsToTheShortTermExpenseAccount(): void {
		$lease = ['classification' => 'short-term-exempt', 'leaseNumber' => 'VH-1'];

		$lines = (new ExemptLeaseExpense())->paymentLines(posting: new ExemptLeasePosting(lease: $lease, accounts: self::ACCOUNTS, bankAccount: '1020', amount: 500.0));

		self::assertSame(expected: ['debit', '4410', 500.0], actual: [$lines[0]['side'], $lines[0]['accountNumber'], $lines[0]['amount']]);
		self::assertSame(expected: ['credit', '1020', 500.0], actual: [$lines[1]['side'], $lines[1]['accountNumber'], $lines[1]['amount']]);
		self::assertStringContainsString(needle: 'VH-1', haystack: $lines[0]['narrative']);
	}//end testShortTermPaymentPostsToTheShortTermExpenseAccount()

	/**
	 * A low-value-exempt lease posts to the low-value expense account.
	 *
	 * @return void
	 */
	public function testLowValueLeasePostsToTheLowValueExpenseAccount(): void {
		$account = (new ExemptLeaseExpense())->expenseAccount(classification: 'low-value-exempt', accounts: self::ACCOUNTS);

		self::assertSame(expected: '4430', actual: $account);
	}//end testLowValueLeasePostsToTheLowValueExpenseAccount()

	/**
	 * Scenario: without a short-term expense account the posting fails with the error the spec names.
	 *
	 * @return void
	 */
	public function testMissingAccountRaisesTheSpecError(): void {
		try {
			(new ExemptLeaseExpense())->expenseAccount(classification: 'short-term-exempt', accounts: [self::ACCOUNTS[2]]);
			self::fail(message: 'A missing short-term expense account must raise an error.');
		} catch (ExemptLeaseAccountMissingException $e) {
			self::assertSame(expected: 'short-term-lease-expense', actual: $e->subtype());
			self::assertSame(
				expected: 'GL account for short-term lease expense not found. Operator action required: create account in Chart of Accounts'
					.' with `is-lease-account=true`, subtype=`short-term-lease-expense`.',
				actual: $e->getMessage()
			);
		}
	}//end testMissingAccountRaisesTheSpecError()

	/**
	 * A capitalised lease posts no straight-line expense.
	 *
	 * @return void
	 */
	public function testCapitalisedLeaseIsRefused(): void {
		$this->expectException(exception: InvalidArgumentException::class);

		(new ExemptLeaseExpense())->expenseAccount(classification: 'IFRS16-capitalised', accounts: self::ACCOUNTS);
	}//end testCapitalisedLeaseIsRefused()
	/**
	 * A month's journal debits the expense account with the monthly expense and has a stable number per lease and month.
	 *
	 * @return void
	 */
	public function testMonthJournalBooksTheMonthlyExpenseOnce(): void {
		$expense = new ExemptLeaseExpense();
		$lease   = [
			'id'                       => 'lease-1',
			'leaseNumber'              => 'VH-1',
			'administrationId'         => 'adm-1',
			'classification'           => 'short-term-exempt',
			'nonCancellableTermMonths' => 12,
			'paymentFrequency'         => 'monthly',
			'basePaymentAmount'        => 500,
		];

		$journal = $expense->monthJournal(posting: new ExemptLeasePosting(lease: $lease, accounts: self::ACCOUNTS, bankAccount: '1020', month: '2024-02'));
		$again   = $expense->monthJournal(posting: new ExemptLeasePosting(lease: $lease, accounts: self::ACCOUNTS, bankAccount: '1020', month: '2024-02'));
		$next    = $expense->monthJournal(posting: new ExemptLeasePosting(lease: $lease, accounts: self::ACCOUNTS, bankAccount: '1020', month: '2024-03'));

		self::assertSame(expected: '2024-02-01', actual: $journal['entryDate']);
		self::assertSame(expected: 'adm-1', actual: $journal['administrationId']);
		[$debit, $credit] = $journal['lines'];
		self::assertSame(expected: ['4410', 'debit', 500.0], actual: [$debit['accountNumber'], $debit['side'], $debit['amount']]);
		self::assertSame(expected: ['1020', 'credit', 500.0], actual: [$credit['accountNumber'], $credit['side'], $credit['amount']]);
		self::assertSame(expected: $journal['journalNumber'], actual: $again['journalNumber']);
		self::assertNotSame(expected: $journal['journalNumber'], actual: $next['journalNumber']);
	}//end testMonthJournalBooksTheMonthlyExpenseOnce()

	/**
	 * A posting copied with another amount keeps everything else.
	 *
	 * @return void
	 */
	public function testAPostingCopiedWithAnotherAmountKeepsTheRest(): void {
		$posting = new ExemptLeasePosting(lease: ['leaseNumber' => 'L-1'], accounts: self::ACCOUNTS, bankAccount: '1020', month: '2024-02');

		$copy = $posting->withAmount(amount: 12.5);

		self::assertSame(expected: [12.5, '1020', '2024-02', ['leaseNumber' => 'L-1']], actual: [$copy->amount, $copy->bankAccount, $copy->month, $copy->lease]);
		self::assertSame(expected: 0.0, actual: $posting->amount);

		$other = $posting->withLease(lease: ['leaseNumber' => 'L-2']);

		self::assertSame(expected: [['leaseNumber' => 'L-2'], '1020', '2024-02'], actual: [$other->lease, $other->bankAccount, $other->month]);
	}//end testAPostingCopiedWithAnotherAmountKeepsTheRest()
}//end class
