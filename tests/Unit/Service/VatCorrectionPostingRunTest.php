<?php

/**
 * Unit tests for VatCorrectionPostingRun.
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
 * @spec openspec/specs/bookkeeping-vat-btw-filing/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\Shillinq\Service\VatCorrectionPostingRun;
use PHPUnit\Framework\TestCase;

/**
 * Tests the per-call state of a VAT correction posting.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
final class VatCorrectionPostingRunTest extends TestCase {

	/**
	 * A new run keeps its scope and starts empty.
	 *
	 * @return void
	 */
	public function testNewRunStartsEmpty(): void {
		$run = new VatCorrectionPostingRun('admin-1', 'corr-9');

		$this->assertSame('admin-1', $run->administrationId);
		$this->assertSame('corr-9', $run->vatCorrectionId);
		$this->assertSame('', $run->clearingAccount);
		$this->assertSame('', $run->transactionId);
		$this->assertSame(0, $run->lineNumber);
		$this->assertSame(0, $run->totalDebitCt);
		$this->assertSame(0, $run->totalCreditCt);
	}//end testNewRunStartsEmpty()

	/**
	 * Debit amounts add to the debit total only.
	 *
	 * @return void
	 */
	public function testDebitLinesAddToTheDebitTotal(): void {
		$run = new VatCorrectionPostingRun('admin-1', 'corr-9');
		$run->addToSide('debit', 1250);
		$run->addToSide('debit', 50);

		$this->assertSame(1300, $run->totalDebitCt);
		$this->assertSame(0, $run->totalCreditCt);
	}//end testDebitLinesAddToTheDebitTotal()

	/**
	 * Any side other than debit adds to the credit total, and negative deltas subtract.
	 *
	 * @return void
	 */
	public function testCreditLinesAddToTheCreditTotal(): void {
		$run = new VatCorrectionPostingRun('admin-1', 'corr-9');
		$run->addToSide('credit', 900);
		$run->addToSide('credit', -400);

		$this->assertSame(500, $run->totalCreditCt);
		$this->assertSame(0, $run->totalDebitCt);
	}//end testCreditLinesAddToTheCreditTotal()

	/**
	 * Two runs do not share totals.
	 *
	 * @return void
	 */
	public function testRunsKeepSeparateTotals(): void {
		$first = new VatCorrectionPostingRun('admin-1', 'corr-1');
		$second = new VatCorrectionPostingRun('admin-1', 'corr-2');
		$first->addToSide('debit', 700);

		$this->assertSame(0, $second->totalDebitCt);
	}//end testRunsKeepSeparateTotals()
}//end class
