<?php

/**
 * Tests for FourEyesSubmissionGuard's wording of a refusal.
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

use OCA\Shillinq\Guard\FourEyesSubmissionGuard;
use OCA\Shillinq\Lifecycle\FourEyesPaymentRunGuard;
use PHPUnit\Framework\TestCase;

final class FourEyesSubmissionGuardTest extends TestCase {

	public function testSelfApprovalIsWordedForAReturn(): void {
		self::assertSame(
			FourEyesSubmissionGuard::MESSAGE_SELF_APPROVAL,
			FourEyesSubmissionGuard::wordingFor(message: FourEyesPaymentRunGuard::MESSAGE_SELF_APPROVAL)
		);
	}//end testSelfApprovalIsWordedForAReturn()

	public function testEveryOtherRefusalSaysItCannotBeDetermined(): void {
		foreach ([FourEyesPaymentRunGuard::MESSAGE_NO_APPROVER, FourEyesPaymentRunGuard::MESSAGE_INDETERMINATE, ''] as $message) {
			self::assertSame(FourEyesSubmissionGuard::MESSAGE_UNDETERMINED, FourEyesSubmissionGuard::wordingFor(message: $message));
		}
	}//end testEveryOtherRefusalSaysItCannotBeDetermined()
}//end class
