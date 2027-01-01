<?php

/**
 * Unit tests for ApprovalThreshold.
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
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Guard;

use OCA\Shillinq\Guard\ApprovalThreshold;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Tests for ApprovalThreshold: at or below the threshold, or without one, an
 * amount may be submitted; above it only when approved for exactly that amount.
 */
class ApprovalThresholdPr4576Test extends TestCase {

	/**
	 * Cases: [subject, expected].
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: bool}>
	 */
	public static function subjects(): array {
		return [
			'no threshold'               => [['totalAmount' => 99999.0], true],
			'below threshold'            => [['totalAmount' => 500.0, 'approvalThreshold' => 1000], true],
			'exactly at threshold'       => [['totalAmount' => 1000.0, 'approvalThreshold' => 1000], true],
			'above, not approved'        => [['totalAmount' => 1500.0, 'approvalThreshold' => 1000], false],
			'above, approved same'       => [['totalAmount' => 1500.0, 'approvalThreshold' => 1000, 'approvedBy' => 'alice', 'approvedAmount' => 1500.0], true],
			'above, approved for less'   => [['totalAmount' => 1500.0, 'approvalThreshold' => 1000, 'approvedBy' => 'alice', 'approvedAmount' => 1200.0], false],
			'above, amount edited after' => [['totalAmount' => 1600.0, 'approvalThreshold' => 1000, 'approvedBy' => 'alice', 'approvedAmount' => 1500.0], false],
			'above, blank approver'      => [['totalAmount' => 1500.0, 'approvalThreshold' => 1000, 'approvedBy' => '  ', 'approvedAmount' => 1500.0], false],
			'above, no approver'         => [['totalAmount' => 1500.0, 'approvalThreshold' => 1000, 'approvedAmount' => 1500.0], false],
			'above, non-numeric approval' => [['totalAmount' => 1500.0, 'approvalThreshold' => 1000, 'approvedBy' => 'alice', 'approvedAmount' => 'lots'], false],
			'cent rounding tolerated'    => [['totalAmount' => 1500.004, 'approvalThreshold' => 1000, 'approvedBy' => 'alice', 'approvedAmount' => 1500.0], true],
			'one cent off refused'       => [['totalAmount' => 1500.01, 'approvalThreshold' => 1000, 'approvedBy' => 'alice', 'approvedAmount' => 1500.0], false],
		];
	}//end subjects()

	/**
	 * The guard decides as the table says.
	 *
	 * @param array<string, mixed> $subject  The VatReturn or BcfClaim.
	 * @param bool                 $expected Whether it may be submitted.
	 *
	 * @return void
	 */
	#[DataProvider('subjects')]
	public function testAllows(array $subject, bool $expected): void {
		$this->assertSame($expected, (new ApprovalThreshold())->allows(subject: $subject, amountField: 'totalAmount'));
	}//end testAllows()

	/**
	 * The amount is read from the named field.
	 *
	 * @return void
	 */
	public function testReadsTheNamedAmountField(): void {
		$subject = ['claimAmount' => 5000.0, 'totalAmount' => 1.0, 'approvalThreshold' => 1000];
		$this->assertFalse((new ApprovalThreshold())->allows(subject: $subject, amountField: 'claimAmount'));
		$this->assertTrue((new ApprovalThreshold())->allows(subject: $subject, amountField: 'totalAmount'));
	}//end testReadsTheNamedAmountField()
}//end class
