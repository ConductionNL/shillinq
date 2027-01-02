<?php

/**
 * Unit tests for LedgerActuals.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/budget-projection-engine/spec.md#req-bpe-009
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\Shillinq\Service\LedgerActuals;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The posting-month index, the per-account monthly cents and the period filter
 * of the GL actuals the budget projection reads.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
#[CoversClass(LedgerActuals::class)]
#[UsesClass(\OCA\Shillinq\Support\Cents::class)]
final class LedgerActualsTest extends TestCase {

	/**
	 * The class under test.
	 *
	 * @var LedgerActuals
	 */
	private LedgerActuals $actuals;

	/**
	 * Build the class under test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->actuals = new LedgerActuals();
	}//end setUp()

	/**
	 * A transaction is named by its object id, else its id, then its number.
	 *
	 * @return void
	 */
	public function testATransactionIsNamedByItsObjectIdOrIdAndItsNumber(): void {
		self::assertSame(['obj-1', 'T-1'], $this->actuals->transactionRefs(['@self' => ['id' => 'obj-1'], 'id' => 'plain', 'transactionNumber' => 'T-1']));
		self::assertSame(['plain'], $this->actuals->transactionRefs(['id' => 'plain']));
		self::assertSame(['T-2'], $this->actuals->transactionRefs(['transactionNumber' => 'T-2']));
		self::assertSame([], $this->actuals->transactionRefs([]));
	}//end testATransactionIsNamedByItsObjectIdOrIdAndItsNumber()

	/**
	 * Every reference of a dated transaction maps to its posting month, and the later one wins.
	 *
	 * @return void
	 */
	public function testEveryReferenceOfADatedTransactionMapsToItsPostingMonth(): void {
		$months = $this->actuals->postingMonths(
			[
				['id' => 'a', 'transactionNumber' => 'T-1', 'postingDate' => '2026-03-15'],
				['id' => 'b', 'postingDate' => ''],
				['id' => 'c'],
				['id' => 'd', 'transactionNumber' => 'T-1', 'postingDate' => '2026-04-02T09:00:00+00:00'],
			]
		);

		self::assertSame(['a' => '2026-03', 'T-1' => '2026-04', 'd' => '2026-04'], $months);
	}//end testEveryReferenceOfADatedTransactionMapsToItsPostingMonth()

	/**
	 * Debits add and credits subtract, per account and month, skipping what cannot be placed.
	 *
	 * @return void
	 */
	public function testLinesAreBucketedPerAccountAndMonthWithCreditsNegative(): void {
		$lines = [
			['transactionId' => 't1', 'accountNumber' => '4000', 'amount' => '10.50', 'side' => 'debit'],
			['transactionId' => 't1', 'accountNumber' => '4000', 'amount' => '2.25'],
			['transactionId' => 't1', 'accountNumber' => '4000', 'amount' => '1.00', 'side' => 'credit'],
			['transactionId' => 't2', 'accountNumber' => '4000', 'amount' => '5', 'side' => 'debit'],
			['transactionId' => 't1', 'accountNumber' => '8000', 'amount' => '3', 'side' => 'credit'],
			['transactionId' => 'unposted', 'accountNumber' => '4000', 'amount' => '99'],
			['transactionId' => '', 'accountNumber' => '4000', 'amount' => '99'],
			['transactionId' => 't1', 'accountNumber' => '', 'amount' => '99'],
		];

		$buckets = $this->actuals->centsByAccountMonth($lines, ['t1' => '2026-03', 't2' => '2026-04']);

		self::assertSame(
			['4000' => ['2026-03' => 1175, '2026-04' => 500], '8000' => ['2026-03' => -300]],
			$buckets
		);
	}//end testLinesAreBucketedPerAccountAndMonthWithCreditsNegative()

	/**
	 * Only the administration's posted transactions dated inside the period are kept.
	 *
	 * @return void
	 */
	public function testOnlyThePostedTransactionsOfTheAdministrationInsideThePeriodAreKept(): void {
		$transactions = [
			['id' => 'first-day', 'administrationId' => 'adm', 'state' => 'posted', 'postingDate' => '2026-01-01'],
			['id' => 'last-day', 'administrationId' => 'adm', 'state' => 'posted', 'postingDate' => '2026-01-31T23:00:00Z'],
			['id' => 'day-after', 'administrationId' => 'adm', 'state' => 'posted', 'postingDate' => '2026-02-01'],
			['id' => 'before', 'administrationId' => 'adm', 'state' => 'posted', 'postingDate' => '2025-12-31'],
			['id' => 'draft', 'administrationId' => 'adm', 'state' => 'draft', 'postingDate' => '2026-01-10'],
			['id' => 'other-adm', 'administrationId' => 'other', 'state' => 'posted', 'postingDate' => '2026-01-10'],
			['id' => 'undated', 'administrationId' => 'adm', 'state' => 'posted'],
		];
		$scope = ['administrationId' => 'adm', 'from' => '2026-01-01', 'to' => '2026-01-31', 'inclusive' => true];

		$inclusive = array_column($this->actuals->postedBetween($transactions, $scope), 'id');
		self::assertSame(['first-day', 'last-day'], $inclusive);

		$exclusive = array_column($this->actuals->postedBetween($transactions, ['to' => '2026-02-01', 'inclusive' => false] + $scope), 'id');
		self::assertSame(['first-day', 'last-day'], $exclusive);

		$exclusiveSameDay = array_column($this->actuals->postedBetween($transactions, ['to' => '2026-01-31', 'inclusive' => false] + $scope), 'id');
		self::assertSame(['first-day'], $exclusiveSameDay);
	}//end testOnlyThePostedTransactionsOfTheAdministrationInsideThePeriodAreKept()
}//end class
