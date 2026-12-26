<?php

/**
 * Tests for SubmissionApprovalListener's detection of a direct approval write.
 *
 * @category Tests
 * @package  OCA\Shillinq\Tests\Unit\Guard
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Guard;

use OCA\Shillinq\Guard\SubmissionApprovalListener;
use PHPUnit\Framework\TestCase;

final class SubmissionApprovalListenerTest extends TestCase {

	public function testAWriteThatLeavesTheApprovalAloneChangesNothing(): void {
		$stored = ['amount' => 8000, 'approvedBy' => 'joris', 'approvedAmount' => 8000];
		self::assertSame([], SubmissionApprovalListener::changedApproval(old: $stored, new: [...$stored, 'notes' => 'x', 'approvedAmount' => 8000.0]));
	}//end testAWriteThatLeavesTheApprovalAloneChangesNothing()

	public function testAClientThatSetsTheApprovedAmountIsNamed(): void {
		self::assertSame(['approvedAmount'], SubmissionApprovalListener::changedApproval(old: ['approvedAmount' => 8000], new: ['approvedAmount' => 9000]));
	}//end testAClientThatSetsTheApprovedAmountIsNamed()

	public function testANewObjectWithAnApprovalIsNamed(): void {
		self::assertSame(['approvedBy', 'approvedAt'], SubmissionApprovalListener::changedApproval(old: [], new: ['approvedBy' => 'me', 'approvedAt' => '2026-12-26T00:00:00Z']));
	}//end testANewObjectWithAnApprovalIsNamed()
}//end class
