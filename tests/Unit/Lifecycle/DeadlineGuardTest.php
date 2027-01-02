<?php

/**
 * Unit tests for DeadlineGuard.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Lifecycle
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/contract-management-tenders/specs/tender-management/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Lifecycle;

use DateTimeImmutable;
use OCA\Shillinq\Lifecycle\DeadlineGuard;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Tests for DeadlineGuard covering the publication term (REQ-TND-002), the
 * standstill before the award (REQ-TND-006) and the late bid (REQ-TND-007).
 */
class DeadlineGuardTest extends TestCase {

	/**
	 * The guard under test.
	 *
	 * @var DeadlineGuard
	 */
	private DeadlineGuard $guard;

	/**
	 * Set up fixtures.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		// phpcs:ignore CustomSniffs.Functions.NamedParameters
		$this->guard = new DeadlineGuard($this->createMock(LoggerInterface::class));
	}//end setUp()

	/**
	 * An ISO date-time the given number of days from now.
	 *
	 * @param int $days Days from now, negative for the past.
	 *
	 * @return string The ISO-8601 date-time.
	 */
	private function daysFromNow(int $days): string {
		$sign = '+';
		if ($days < 0) {
			$sign = '';
		}

		return (new DateTimeImmutable('now'))->modify($sign . $days . ' days')->format(DATE_ATOM);
	}//end daysFromNow()

	/**
	 * A tender with a source and a future deadline may be published.
	 *
	 * @return void
	 */
	public function testPublishNeedsSourceAndFutureDeadline(): void {
		$object = ['publicationSource' => 'tenderned', 'bidDeadline' => $this->daysFromNow(days: 30)];
		// phpcs:ignore CustomSniffs.Functions.NamedParameters
		$this->assertTrue($this->guard->canPublish('t1', $object));
	}//end testPublishNeedsSourceAndFutureDeadline()

	/**
	 * A deadline in the past, a missing source, a missing deadline and no object all refuse.
	 *
	 * @return void
	 */
	public function testPublishRefusesMissingOrPastInput(): void {
		// phpcs:disable CustomSniffs.Functions.NamedParameters
		$this->assertFalse($this->guard->canPublish('t1', ['publicationSource' => 'tenderned', 'bidDeadline' => $this->daysFromNow(days: -1)]));
		$this->assertFalse($this->guard->canPublish('t1', ['publicationSource' => ' ', 'bidDeadline' => $this->daysFromNow(days: 30)]));
		$this->assertFalse($this->guard->canPublish('t1', ['publicationSource' => 'tenderned']));
		$this->assertFalse($this->guard->canPublish('t1', null));
		// phpcs:enable CustomSniffs.Functions.NamedParameters
	}//end testPublishRefusesMissingOrPastInput()

	/**
	 * A deadline that is not a date denies the transition instead of throwing.
	 *
	 * @return void
	 */
	public function testPublishDeniesUnparseableDeadline(): void {
		// phpcs:ignore CustomSniffs.Functions.NamedParameters
		$this->assertFalse($this->guard->canPublish('t1', ['publicationSource' => 'tenderned', 'bidDeadline' => 'not a date']));
	}//end testPublishDeniesUnparseableDeadline()

	/**
	 * The award is refused until the standstill period has ended.
	 *
	 * @return void
	 */
	public function testAwardIsRefusedDuringStandstill(): void {
		$object = ['standstillDays' => 20, 'provisionalAwardAt' => $this->daysFromNow(days: -5)];
		// phpcs:ignore CustomSniffs.Functions.NamedParameters
		$this->assertFalse($this->guard->canAward('t1', $object));
	}//end testAwardIsRefusedDuringStandstill()

	/**
	 * The award is allowed once the standstill period has ended.
	 *
	 * @return void
	 */
	public function testAwardIsAllowedAfterStandstill(): void {
		$object = ['standstillDays' => 20, 'provisionalAwardAt' => $this->daysFromNow(days: -21)];
		// phpcs:ignore CustomSniffs.Functions.NamedParameters
		$this->assertTrue($this->guard->canAward('t1', $object));
	}//end testAwardIsAllowedAfterStandstill()

	/**
	 * The last day of the standstill still blocks, the moment it ends allows.
	 *
	 * @return void
	 */
	public function testAwardBoundaryIsTheEndOfTheStandstill(): void {
		// phpcs:disable CustomSniffs.Functions.NamedParameters
		$this->assertFalse($this->guard->canAward('t1', ['standstillDays' => 20, 'provisionalAwardAt' => $this->daysFromNow(days: -19)]));
		$justOver = (new DateTimeImmutable('now'))->modify('-20 days -1 minute')->format(DATE_ATOM);
		$this->assertTrue($this->guard->canAward('t1', ['standstillDays' => 20, 'provisionalAwardAt' => $justOver]));
		// phpcs:enable CustomSniffs.Functions.NamedParameters
	}//end testAwardBoundaryIsTheEndOfTheStandstill()

	/**
	 * A regime without a standstill may award at once.
	 *
	 * @return void
	 */
	public function testAwardWithoutStandstillIsAllowed(): void {
		// phpcs:disable CustomSniffs.Functions.NamedParameters
		$this->assertTrue($this->guard->canAward('t1', ['standstillDays' => 0]));
		$this->assertTrue($this->guard->canAward('t1', []));
		// phpcs:enable CustomSniffs.Functions.NamedParameters
	}//end testAwardWithoutStandstillIsAllowed()

	/**
	 * A standstill without a provisional award date, or no object, refuses the award.
	 *
	 * @return void
	 */
	public function testAwardRefusesWhenTheStandstillCannotBeDated(): void {
		// phpcs:disable CustomSniffs.Functions.NamedParameters
		$this->assertFalse($this->guard->canAward('t1', ['standstillDays' => 20]));
		$this->assertFalse($this->guard->canAward('t1', null));
		$this->assertFalse($this->guard->canAward('t1', ['standstillDays' => 20, 'provisionalAwardAt' => 'garbage']));
		// phpcs:enable CustomSniffs.Functions.NamedParameters
	}//end testAwardRefusesWhenTheStandstillCannotBeDated()

	/**
	 * A bid on time is admitted; a late bid needs a written reason.
	 *
	 * @return void
	 */
	public function testAdmitNeedsAReasonForALateBid(): void {
		// phpcs:disable CustomSniffs.Functions.NamedParameters
		$this->assertTrue($this->guard->canAdmit('b1', ['timeliness' => 'on-time']));
		$this->assertTrue($this->guard->canAdmit('b1', []));
		$this->assertFalse($this->guard->canAdmit('b1', ['timeliness' => 'late']));
		$this->assertFalse($this->guard->canAdmit('b1', ['timeliness' => 'late', 'admissibilityNotes' => '  ']));
		$this->assertTrue($this->guard->canAdmit('b1', ['timeliness' => 'late', 'admissibilityNotes' => 'Platform outage at the closing time.']));
		$this->assertFalse($this->guard->canAdmit('b1', null));
		// phpcs:enable CustomSniffs.Functions.NamedParameters
	}//end testAdmitNeedsAReasonForALateBid()
}//end class
