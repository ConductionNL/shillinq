<?php

/**
 * Unit tests for ApprovalThreshold: when a submission needs a recorded approval.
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
 * @spec openspec/changes/submission-approval-evidence/design.md#d3-the-guard-checks-the-recorded-amount
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Guard;

use OCA\Shillinq\Guard\ApprovalThreshold;
use PHPUnit\Framework\TestCase;

/**
 * The rule both submission guards apply to a VatReturn or BcfClaim.
 */
class ApprovalThresholdTest extends TestCase {

	/**
	 * Judge a subject whose amount sits in the `amount` field.
	 *
	 * @param array<string, mixed> $subject The subject.
	 *
	 * @return bool
	 */
	private function allows(array $subject): bool {
		return (new ApprovalThreshold())->allows(subject: $subject, amountField: 'amount');
	}//end allows()

	/**
	 * A subject without a threshold may always be submitted.
	 *
	 * @return void
	 */
	public function testWithoutThresholdItMaySubmit(): void {
		self::assertTrue($this->allows(['amount' => 1000000]));
	}//end testWithoutThresholdItMaySubmit()

	/**
	 * An amount at or below the threshold needs no approval.
	 *
	 * @return void
	 */
	public function testAtOrBelowThresholdItMaySubmit(): void {
		self::assertTrue($this->allows(['amount' => 500, 'approvalThreshold' => 500]));
		self::assertTrue($this->allows(['amount' => 499.99, 'approvalThreshold' => 500]));
	}//end testAtOrBelowThresholdItMaySubmit()

	/**
	 * Above the threshold with no approval recorded it may not be submitted.
	 *
	 * @return void
	 */
	public function testAboveThresholdWithoutApprovalIsRefused(): void {
		self::assertFalse($this->allows(['amount' => 500.01, 'approvalThreshold' => 500]));
	}//end testAboveThresholdWithoutApprovalIsRefused()

	/**
	 * An approval for exactly the current amount lets it through.
	 *
	 * @return void
	 */
	public function testApprovedForTheCurrentAmountMaySubmit(): void {
		$subject = ['amount' => 900, 'approvalThreshold' => 500, 'approvedBy' => 'marieke', 'approvedAmount' => 900];
		self::assertTrue($this->allows($subject));
		self::assertTrue($this->allows(['approvedAmount' => '900.004'] + $subject));
	}//end testApprovedForTheCurrentAmountMaySubmit()

	/**
	 * An approval of another amount, or without an approver, does not count.
	 *
	 * @return void
	 */
	public function testApprovalOfAnotherAmountOrWithoutApproverIsRefused(): void {
		$subject = ['amount' => 900, 'approvalThreshold' => 500, 'approvedBy' => 'marieke', 'approvedAmount' => 900];
		self::assertFalse($this->allows(['approvedAmount' => 800] + $subject));
		self::assertFalse($this->allows(['approvedBy' => '  '] + $subject));
		self::assertFalse($this->allows(['approvedBy' => null] + $subject));
		self::assertFalse($this->allows(['approvedAmount' => 'n/a'] + $subject));
	}//end testApprovalOfAnotherAmountOrWithoutApproverIsRefused()

	/**
	 * A missing amount counts as zero, so it never needs an approval.
	 *
	 * @return void
	 */
	public function testMissingAmountCountsAsZero(): void {
		self::assertTrue($this->allows(['approvalThreshold' => 100]));
	}//end testMissingAmountCountsAsZero()

	/**
	 * An approver that is not a string, or an approved amount that is missing, does not count.
	 *
	 * @return void
	 */
	public function testNonStringApproverOrMissingApprovedAmountIsRefused(): void {
		$over = ['amount' => 150, 'approvalThreshold' => 100];
		self::assertFalse($this->allows($over + ['approvedBy' => 7, 'approvedAmount' => 150]));
		self::assertFalse($this->allows($over + ['approvedBy' => 'alice']));
	}//end testNonStringApproverOrMissingApprovedAmountIsRefused()

	/**
	 * The amount is read from the field the caller names.
	 *
	 * @return void
	 */
	public function testReadsTheNamedAmountField(): void {
		$guard   = new ApprovalThreshold();
		$subject = ['amount' => 10, 'totalClaimed' => 500, 'approvalThreshold' => 100];

		self::assertTrue($guard->allows(subject: $subject, amountField: 'amount'));
		self::assertFalse($guard->allows(subject: $subject, amountField: 'totalClaimed'));
	}//end testReadsTheNamedAmountField()
}//end class
