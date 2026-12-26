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
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

final class FourEyesSubmissionGuardTest extends TestCase {

	private function guard(): FourEyesSubmissionGuard {
		return new FourEyesSubmissionGuard(container: $this->createMock(ContainerInterface::class), logger: $this->createMock(LoggerInterface::class));
	}//end guard()

	public function testAnUnknownApproverIsRefusedInTheWordsOfAReturn(): void {
		$result = $this->guard()->check(object: ['id' => 'r1'], action: 'approve', userId: '');
		self::assertFalse($result->isAllowed());
		self::assertSame(FourEyesSubmissionGuard::MESSAGE_NO_APPROVER, $result->getMessage());
	}//end testAnUnknownApproverIsRefusedInTheWordsOfAReturn()

	public function testAnUnreadableAuditTrailFailsClosedInTheWordsOfAReturn(): void {
		$result = $this->guard()->check(object: ['id' => 'r1'], action: 'approve', userId: 'fenna');
		self::assertFalse($result->isAllowed());
		self::assertSame(FourEyesSubmissionGuard::MESSAGE_INDETERMINATE, $result->getMessage());
	}//end testAnUnreadableAuditTrailFailsClosedInTheWordsOfAReturn()

	public function testThePaymentRunKeepsItsOwnWords(): void {
		self::assertNotSame(FourEyesPaymentRunGuard::MESSAGE_SELF_APPROVAL, FourEyesSubmissionGuard::MESSAGE_SELF_APPROVAL);
	}//end testThePaymentRunKeepsItsOwnWords()
}//end class
