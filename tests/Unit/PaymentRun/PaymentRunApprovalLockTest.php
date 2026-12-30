<?php

/**
 * Unit tests for PaymentRunApprovalLock.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\PaymentRun
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/payment-run-four-eyes/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\PaymentRun;

use OCA\Shillinq\PaymentRun\PaymentRunApprovalLock;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The run's state is read from its lifecycle state, else its status mirror.
 */
#[CoversClass(\OCA\Shillinq\PaymentRun\PaymentRunApprovalLock::class)]
final class PaymentRunApprovalLockTest extends TestCase {
	/**
	 * The lifecycle state wins, is trimmed and lower-cased; the status is the fallback.
	 *
	 * @return void
	 */
	public function testTheStateIsReadAndNormalised(): void {
		$lock = new PaymentRunApprovalLock();

		$this->assertSame('approved', $lock->state(['lifecycleState' => ' Approved ', 'status' => 'draft']));
		$this->assertSame('draft', $lock->state(['status' => 'DRAFT']));
		$this->assertSame('', $lock->state([]));
	}//end testTheStateIsReadAndNormalised()

	/**
	 * A state that is not a string reads as no state.
	 *
	 * @return void
	 */
	public function testANonStringStateReadsAsNone(): void {
		$lock = new PaymentRunApprovalLock();

		$this->assertSame('', $lock->state(['lifecycleState' => ['approved']]));
		$this->assertSame('', $lock->state(['status' => 3]));
	}//end testANonStringStateReadsAsNone()

	/**
	 * The digest ignores key order, formatting of amounts and blank text, and names every digested field.
	 *
	 * @return void
	 */
	public function testTheDigestIsStableAcrossKeyOrderAndAmountFormatting(): void {
		$lock = new PaymentRunApprovalLock();
		$run  = ['administrationId' => 'adm-1', 'totalAmount' => 100, 'paymentLines' => [['iban' => 'NL01', 'amount' => 100]], 'note' => ''];
		$same = ['paymentLines' => [['amount' => '100.00', 'iban' => 'NL01']], 'totalAmount' => '100.00', 'administrationId' => 'adm-1', 'note' => 'ignored'];

		$this->assertSame($lock->digest($run), $lock->digest($same));
		$this->assertNotSame($lock->digest($run), $lock->digest(array_merge($run, ['totalAmount' => 100.01])));
		$this->assertNotSame($lock->digest($run), $lock->digest(array_merge($run, ['currency' => 'USD'])));
	}//end testTheDigestIsStableAcrossKeyOrderAndAmountFormatting()

	/**
	 * A run is approved before the lock existed only while no approval field carries a value.
	 *
	 * @return void
	 */
	public function testARunWithoutAnyApprovalFieldWasApprovedBeforeTheLock(): void {
		$lock = new PaymentRunApprovalLock();

		$this->assertTrue($lock->approvedBeforeLock([]));
		$this->assertTrue($lock->approvedBeforeLock(['approvedBy' => '  ', 'approvedAt' => null, 'approvedLinesDigest' => '']));
		$this->assertFalse($lock->approvedBeforeLock(['approvedBy' => 'controller']));
		$this->assertFalse($lock->approvedBeforeLock(['approvedAt' => '2026-12-01T10:00:00Z']));
		$this->assertFalse($lock->approvedBeforeLock(['approvedLinesDigest' => 'abc']));
	}//end testARunWithoutAnyApprovalFieldWasApprovedBeforeTheLock()

	/**
	 * Only a real change of a locked field is reported; formatting of the same value is not a change.
	 *
	 * @return void
	 */
	public function testOnlyRealChangesToLockedFieldsAreReported(): void {
		$lock = new PaymentRunApprovalLock();
		$old  = ['runNumber' => 'PR-1', 'totalAmount' => 100, 'currency' => 'EUR', 'title' => 'March run'];

		$this->assertSame([], $lock->changedLockedFields($old, array_merge($old, ['totalAmount' => '100.00', 'title' => 'Renamed'])));
		$this->assertSame(['currency', 'totalAmount'], $lock->changedLockedFields($old, array_merge($old, ['totalAmount' => 101, 'currency' => 'USD'])));
		$this->assertSame(['approvedBy'], $lock->changedLockedFields($old, array_merge($old, ['approvedBy' => 'someone'])));
		$this->assertSame(['paymentLines'], $lock->changedLockedFields(array_merge($old, ['paymentLines' => [['a' => 1]]]), $old));
	}//end testOnlyRealChangesToLockedFieldsAreReported()
}//end class
