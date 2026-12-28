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
 * Whether an amount may be submitted, given its threshold and approval.
 */
class ApprovalThresholdPr4561Test extends TestCase
{

    /**
     * Subjects and whether they may be submitted.
     *
     * @return array<string, array{array<string, mixed>, bool}>
     */
    public static function subjectProvider(): array
    {
        return [
            'no threshold set'                       => [['amount' => 1000000.0], true],
            'amount under the threshold'             => [['amount' => 99.99, 'approvalThreshold' => 100], true],
            'amount exactly at the threshold'        => [['amount' => 100, 'approvalThreshold' => 100], true],
            'no amount counts as zero'               => [['approvalThreshold' => 100], true],
            'over, not approved'                     => [['amount' => 150, 'approvalThreshold' => 100], false],
            'over, approved for the same amount'     => [
                ['amount' => 150, 'approvalThreshold' => 100, 'approvedBy' => 'alice', 'approvedAmount' => 150],
                true,
            ],
            'over, approved within half a cent'      => [
                ['amount' => 150.004, 'approvalThreshold' => 100, 'approvedBy' => 'alice', 'approvedAmount' => '150.00'],
                true,
            ],
            'over, amount raised after the approval' => [
                ['amount' => 175, 'approvalThreshold' => 100, 'approvedBy' => 'alice', 'approvedAmount' => 150],
                false,
            ],
            'over, approver blank'                   => [
                ['amount' => 150, 'approvalThreshold' => 100, 'approvedBy' => '   ', 'approvedAmount' => 150],
                false,
            ],
            'over, approver is not a string'         => [
                ['amount' => 150, 'approvalThreshold' => 100, 'approvedBy' => 7, 'approvedAmount' => 150],
                false,
            ],
            'over, approved amount missing'          => [
                ['amount' => 150, 'approvalThreshold' => 100, 'approvedBy' => 'alice'],
                false,
            ],
            'over, approved amount not numeric'      => [
                ['amount' => 150, 'approvalThreshold' => 100, 'approvedBy' => 'alice', 'approvedAmount' => 'lots'],
                false,
            ],
        ];
    }//end subjectProvider()

    /**
     * Each subject is allowed or refused as the approval rule says.
     *
     * @param array<string, mixed> $subject  The VatReturn or BcfClaim.
     * @param bool                 $expected Whether it may be submitted.
     *
     * @return void
     */
    #[DataProvider('subjectProvider')]
    public function testAllows(array $subject, bool $expected): void
    {
        $this->assertSame($expected, (new ApprovalThreshold())->allows($subject, 'amount'));
    }//end testAllows()

    /**
     * The amount is read from the field the caller names.
     *
     * @return void
     */
    public function testReadsTheNamedAmountField(): void
    {
        $guard   = new ApprovalThreshold();
        $subject = ['amount' => 10, 'totalClaimed' => 500, 'approvalThreshold' => 100];

        $this->assertTrue($guard->allows($subject, 'amount'));
        $this->assertFalse($guard->allows($subject, 'totalClaimed'));
    }//end testReadsTheNamedAmountField()
}//end class
