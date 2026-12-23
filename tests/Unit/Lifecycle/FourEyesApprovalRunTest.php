<?php

/**
 * FourEyesApprovalRunTest — a four-eyes approval run keeps its run, approver and action.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Lifecycle
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Lifecycle;

use OCA\Shillinq\Lifecycle\FourEyesApprovalRun;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Lifecycle\FourEyesApprovalRun.
 */
#[CoversClass(FourEyesApprovalRun::class)]
final class FourEyesApprovalRunTest extends TestCase {

	/**
	 * The constructed values are kept.
	 *
	 * @return void
	 */
	public function testKeepsRunApproverAndAction(): void {
		$run = new FourEyesApprovalRun(paymentRunId: 'pr-1', approverId: 'alice', action: 'approve');

		self::assertSame(expected: 'pr-1', actual: $run->paymentRunId);
		self::assertSame(expected: 'alice', actual: $run->approverId);
		self::assertSame(expected: 'approve', actual: $run->action);
	}//end testKeepsRunApproverAndAction()
}//end class
