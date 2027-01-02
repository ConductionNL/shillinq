<?php

/**
 * Unit tests for VatSubmissionGuard.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Guard
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-07-13-missing-lifecycle-guards/tasks.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Guard;

use OCA\Shillinq\Guard\VatSubmissionGuard;
use OCA\Shillinq\Kernel\Contracts\VatPositionServiceInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

final class VatSubmissionGuardTest extends TestCase {
	private VatSubmissionGuard $guard;

	protected function setUp(): void {
		parent::setUp();
		$this->guard = $this->guardFor(payable: null, fromWritten: true);
	}//end setUp()

	/**
	 * A guard whose ledger gives the amount the return itself writes (the old tests), or a fixed one.
	 */
	private function guardFor(?float $payable, bool $fromWritten = false): VatSubmissionGuard {
		$returns = $this->createMock(VatPositionServiceInterface::class);
		$returns->method('payableOf')->willReturnCallback(
			static fn (array $return): ?float => ($fromWritten === true) ? (float)($return['amount'] ?? 0) : $payable
		);
		return new VatSubmissionGuard(returns: $returns, logger: $this->createMock(LoggerInterface::class));
	}//end guardFor()

	public function testSubmitAllowedBelowThreshold(): void {
		self::assertTrue($this->guard->requireApproval(['amount' => 1000, 'approvalThreshold' => 5000]));
	}//end testSubmitAllowedBelowThreshold()

	public function testSubmitAllowedWhenNoThresholdConfigured(): void {
		self::assertTrue($this->guard->requireApproval(['amount' => 999999, 'approvalThreshold' => null]));
	}//end testSubmitAllowedWhenNoThresholdConfigured()

	public function testSubmitDeniedAboveThreshold(): void {
		self::assertFalse($this->guard->requireApproval(['amount' => 8000, 'approvalThreshold' => 5000]));
	}//end testSubmitDeniedAboveThreshold()

	public function testSubmitAllowedAboveThresholdWhenApprovedForThisAmount(): void {
		self::assertTrue($this->guard->requireApproval(['state' => 'submitted', 'amount' => 8000, 'approvalThreshold' => 5000, 'approvedBy' => 'controller', 'approvedAmount' => 8000]));
	}//end testSubmitAllowedAboveThresholdWhenApprovedForThisAmount()

	public function testSubmitDeniedWhenAmountChangedAfterApproval(): void {
		self::assertFalse($this->guard->requireApproval(['state' => 'submitted', 'amount' => 8500, 'approvalThreshold' => 5000, 'approvedBy' => 'controller', 'approvedAmount' => 8000]));
	}//end testSubmitDeniedWhenAmountChangedAfterApproval()

	public function testSubmitDeniedWithAnApprovedAmountButNoApprover(): void {
		self::assertFalse($this->guard->requireApproval(['state' => 'submitted', 'amount' => 8000, 'approvalThreshold' => 5000, 'approvedAmount' => 8000]));
	}//end testSubmitDeniedWithAnApprovedAmountButNoApprover()

	public function testSubmitDeniedWhenApprovedWithoutARecordedAmount(): void {
		self::assertFalse($this->guard->requireApproval(['state' => 'submitted', 'amount' => 8000, 'approvalThreshold' => 5000, 'approvedBy' => 'controller']));
	}//end testSubmitDeniedWhenApprovedWithoutARecordedAmount()

	/**
	 * A return whose ledger lines total 8000 is refused above the 5000 threshold, though its written amount says 4000.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bookkeeping-vat-btw-filing/spec.md#scenario-a-lowered-amount-does-not-skip-the-approval
	 */
	public function testALoweredWrittenAmountDoesNotSkipTheApproval(): void {
		$guard = $this->guardFor(payable: 8000.0);
		self::assertFalse($guard->requireApproval(['state' => 'draft', 'amount' => 4000, 'approvalThreshold' => 5000]));
	}//end testALoweredWrittenAmountDoesNotSkipTheApproval()

	public function testAReturnApprovedForTheComputedAmountSubmits(): void {
		$guard = $this->guardFor(payable: 8000.0);
		self::assertTrue($guard->requireApproval(['state' => 'approved', 'amount' => 4000, 'approvalThreshold' => 5000, 'approvedBy' => 'controller', 'approvedAmount' => 8000]));
	}//end testAReturnApprovedForTheComputedAmountSubmits()

	public function testAReturnApprovedForAnOldAmountIsRefusedWhenTheLedgerMoved(): void {
		$guard = $this->guardFor(payable: 9000.0);
		self::assertFalse($guard->requireApproval(['state' => 'approved', 'amount' => 8000, 'approvalThreshold' => 5000, 'approvedBy' => 'controller', 'approvedAmount' => 8000]));
	}//end testAReturnApprovedForAnOldAmountIsRefusedWhenTheLedgerMoved()

	public function testAReturnWhoseAmountCannotBeComputedIsRefused(): void {
		$guard = $this->guardFor(payable: null);
		self::assertFalse($guard->requireApproval(['state' => 'draft', 'amount' => 100, 'approvalThreshold' => 5000]));
	}//end testAReturnWhoseAmountCannotBeComputedIsRefused()

	public function testALedgerFailureRefusesTheSubmission(): void {
		$returns = $this->createMock(VatPositionServiceInterface::class);
		$returns->method('payableOf')->willThrowException(new \RuntimeException('ledger unavailable'));
		$guard = new VatSubmissionGuard(returns: $returns, logger: $this->createMock(LoggerInterface::class));
		self::assertFalse($guard->requireApproval(['state' => 'draft', 'amount' => 100, 'approvalThreshold' => 5000]));
	}//end testALedgerFailureRefusesTheSubmission()

	public function testNoThresholdAllowsWhenTheAmountCannotBeComputed(): void {
		$guard = $this->guardFor(payable: null);
		self::assertTrue($guard->requireApproval(['state' => 'draft', 'amount' => 100, 'approvalThreshold' => null]));
		self::assertTrue($guard->requireApproval(['state' => 'draft', 'amount' => 100]));
	}//end testNoThresholdAllowsWhenTheAmountCannotBeComputed()

	public function testNoThresholdNeverAsksTheLedger(): void {
		$returns = $this->createMock(VatPositionServiceInterface::class);
		$returns->expects($this->never())->method('payableOf');
		$guard = new VatSubmissionGuard(returns: $returns, logger: $this->createMock(LoggerInterface::class));
		self::assertTrue($guard->requireApproval(['state' => 'draft', 'amount' => 100, 'approvalThreshold' => null]));
	}//end testNoThresholdNeverAsksTheLedger()
}//end class
