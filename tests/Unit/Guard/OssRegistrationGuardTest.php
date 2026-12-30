<?php

/**
 * Unit tests for OssRegistrationGuard.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/bookkeeping-btw-oss-eu/spec.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Guard;

use OCA\Shillinq\Guard\OssRegistrationGuard;
use OCA\Shillinq\Guard\OssThresholdGuard;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\Shillinq\Guard\OssRegistrationGuard::class)]
#[UsesClass(\OCA\Shillinq\Guard\OssThresholdGuard::class)]
class OssRegistrationGuardTest extends TestCase {

	/**
	 * Build the guard over a real threshold guard.
	 *
	 * @return OssRegistrationGuard
	 */
	private function guard(): OssRegistrationGuard {
		return new OssRegistrationGuard(threshold: new OssThresholdGuard(logger: $this->createMock(originalClassName: LoggerInterface::class)));
	}//end guard()

	/**
	 * A registration with an identifier and an effective date may opt in; one without may not.
	 *
	 * @return void
	 */
	public function testVoluntaryOptInNeedsIdentifierAndEffectiveDate(): void {
		$this->assertTrue(condition: $this->guard()->canEnableVoluntary(['ossIdentifier' => 'NL1', 'effectiveDate' => '2026-07-01']));
		$this->assertFalse(condition: $this->guard()->canEnableVoluntary(['ossIdentifier' => 'NL1']));
	}//end testVoluntaryOptInNeedsIdentifierAndEffectiveDate()

	/**
	 * A threshold-driven registration may always deregister.
	 *
	 * @return void
	 */
	public function testNonVoluntaryRegistrationMayDeregister(): void {
		$this->assertTrue(condition: $this->guard()->canDeregister(['registrationStatus' => 'deregistered', 'deregistrationDate' => '2026-12-31']));
	}//end testNonVoluntaryRegistrationMayDeregister()

	/**
	 * A voluntary registration is held until its lock-in has ended, judged on the deregistration date.
	 *
	 * @return void
	 */
	public function testVoluntaryRegistrationIsHeldUntilTheLockInEnds(): void {
		$registration = ['voluntaryBelowThreshold' => true, 'lockInPeriodEndDate' => '2028-12-31'];

		$this->assertFalse(condition: $this->guard()->canDeregister($registration + ['deregistrationDate' => '2027-01-01']));
		$this->assertTrue(condition: $this->guard()->canDeregister($registration + ['deregistrationDate' => '2029-01-01']));
		$this->assertTrue(condition: $this->guard()->canDeregister($registration + ['deregistrationDate' => '2029-01-01T00:00:00+00:00']));
	}//end testVoluntaryRegistrationIsHeldUntilTheLockInEnds()

	/**
	 * Without a deregistration date the date is today.
	 *
	 * @return void
	 */
	public function testWithoutADateTodayIsUsed(): void {
		$this->assertFalse(condition: $this->guard()->canDeregister(['voluntaryBelowThreshold' => true, 'lockInPeriodEndDate' => '2999-01-01']));
		$this->assertTrue(condition: $this->guard()->canDeregister(['voluntaryBelowThreshold' => true, 'lockInPeriodEndDate' => '2000-01-01']));
	}//end testWithoutADateTodayIsUsed()
}//end class
