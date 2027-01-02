<?php

/**
 * Unit tests for how LedgerActuals buckets posted lines by account and month.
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
 * @spec openspec/specs/budget-projection-engine/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\Shillinq\Service\LedgerActuals;
use PHPUnit\Framework\TestCase;

/**
 * Tests for postingMonths, transactionRefs and centsByAccountMonth.
 */
class LedgerActualsBucketsTest extends TestCase {

	/**
	 * A transaction is known by its object id and its number, both mapped to its posting month.
	 *
	 * @return void
	 */
	public function testPostingMonthsMapEveryReferenceOfATransaction(): void {
		$months = (new LedgerActuals())->postingMonths([
			['@self' => ['id' => 'uuid-1'], 'transactionNumber' => 'MEM-1', 'postingDate' => '2026-03-15'],
			['id' => 'uuid-2', 'postingDate' => '2026-04-01T08:00:00+00:00'],
			['id' => 'uuid-3', 'transactionNumber' => 'MEM-3'],
		]);

		$this->assertSame(['uuid-1' => '2026-03', 'MEM-1' => '2026-03', 'uuid-2' => '2026-04'], $months, 'no posting date means no month');
	}//end testPostingMonthsMapEveryReferenceOfATransaction()

	/**
	 * The references skip empty values and prefer the @self id over the plain id.
	 *
	 * @return void
	 */
	public function testTransactionRefsSkipEmptyValues(): void {
		$actuals = new LedgerActuals();
		$this->assertSame(['uuid-1', 'MEM-1'], $actuals->transactionRefs(['@self' => ['id' => 'uuid-1'], 'id' => 'other', 'transactionNumber' => 'MEM-1']));
		$this->assertSame(['MEM-1'], $actuals->transactionRefs(['transactionNumber' => 'MEM-1']));
		$this->assertSame([], $actuals->transactionRefs([]));
	}//end testTransactionRefsSkipEmptyValues()

	/**
	 * Debits add, credits subtract, per account and month; unknown or incomplete lines are left out.
	 *
	 * @return void
	 */
	public function testCentsByAccountMonthSignsAndSkips(): void {
		$monthByRef = ['t1' => '2026-03', 't2' => '2026-04'];
		$lines      = [
			['transactionId' => 't1', 'accountNumber' => '4000', 'amount' => 100.10, 'side' => 'debit'],
			['transactionId' => 't1', 'accountNumber' => '4000', 'amount' => '40.05', 'side' => 'credit'],
			['transactionId' => 't2', 'accountNumber' => '4000', 'amount' => 10, 'side' => 'debit'],
			['transactionId' => 't1', 'accountNumber' => '8000', 'amount' => 5, 'side' => 'credit'],
			['transactionId' => 't1', 'accountNumber' => '8000', 'amount' => 2],
			['transactionId' => 'unknown', 'accountNumber' => '4000', 'amount' => 999],
			['transactionId' => '', 'accountNumber' => '4000', 'amount' => 999],
			['transactionId' => 't1', 'accountNumber' => '', 'amount' => 999],
			['transactionId' => 't1', 'accountNumber' => '4000', 'amount' => 'n/a', 'side' => 'debit'],
		];

		$this->assertSame(
			['4000' => ['2026-03' => 6005, '2026-04' => 1000], '8000' => ['2026-03' => -300]],
			(new LedgerActuals())->centsByAccountMonth($lines, $monthByRef)
		);
	}//end testCentsByAccountMonthSignsAndSkips()
}//end class
