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
}//end class
