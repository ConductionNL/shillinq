<?php

/**
 * Tests for HoursCriterionAdjustments.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/hours-criterion-adjustments/tasks.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\Shillinq\Guard\UrenDagregistratieGuard;
use OCA\Shillinq\Service\HoursCriterionAdjustments;
use OCA\Shillinq\Service\UrenTallyService;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The three scenarios of REQ-URC-005, REQ-URC-008 and REQ-URC-014.
 */
final class HoursCriterionAdjustmentsTest extends TestCase {

	/**
	 * 320 WBSO hours count once in the year tally.
	 *
	 * @return void
	 */
	public function testWbsoHoursCountOnceInTheTally(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$tally  = new UrenTallyService(guard: new UrenDagregistratieGuard(logger: $logger), logger: $logger);

		$entries = (new HoursCriterionAdjustments())->withWbsoHours(entries: [], wbso: ['hours' => 320.0, 'date' => '2026-12-31']);
		$result  = $tally->tallyDag(entries: $entries);

		$this->assertSame(320.0, $result['totalHours']);
		$this->assertSame(320.0, $result['perCategory']['R_AND_D_WBSO']);
	}//end testWbsoHoursCountOnceInTheTally()

	/**
	 * S&O hours already in time tracking are not added a second time.
	 *
	 * @return void
	 */
	public function testWbsoHoursAlreadyTrackedAreNotDoubleCounted(): void {
		$tracked = [['category' => 'R_AND_D_WBSO', 'hours' => 120.0, 'date' => '2026-03-02']];

		$entries = (new HoursCriterionAdjustments())->withWbsoHours(entries: $tracked, wbso: ['hours' => 320.0, 'date' => '2026-12-31']);

		$this->assertCount(2, $entries);
		$this->assertSame(200.0, $entries[1]['hours']);

		$full = (new HoursCriterionAdjustments())->withWbsoHours(entries: $tracked, wbso: ['hours' => 100.0, 'date' => '2026-12-31']);
		$this->assertCount(1, $full);
	}//end testWbsoHoursAlreadyTrackedAreNotDoubleCounted()

	/**
	 * Leave from 1 May to 21 August with a benefit adds 16 weeks of average hours.
	 *
	 * @return void
	 */
	public function testPregnancyLeaveAddsSixteenWeeksOfAverageHours(): void {
		$entry = (new HoursCriterionAdjustments())->zezFictionEntry(
			leave: ['start' => '2026-05-01', 'end' => '2026-08-21', 'hasBenefit' => true],
			priorYearHours: 1040.0
		);

		$this->assertSame('FICTION_ZEZ', $entry['category']);
		$this->assertSame(320.0, $entry['hours']);
	}//end testPregnancyLeaveAddsSixteenWeeksOfAverageHours()

	/**
	 * Without a benefit, or with a shorter leave, the fiction changes accordingly.
	 *
	 * @return void
	 */
	public function testPregnancyLeaveWithoutBenefitAddsNothingAndShortLeaveIsProrated(): void {
		$adjust = new HoursCriterionAdjustments();

		$this->assertNull($adjust->zezFictionEntry(['start' => '2026-05-01', 'end' => '2026-08-21', 'hasBenefit' => false], 1040.0));
		$this->assertNull($adjust->zezFictionEntry(['start' => '2026-08-21', 'end' => '2026-05-01', 'hasBenefit' => true], 1040.0));

		$short = $adjust->zezFictionEntry(['start' => '2026-05-01', 'end' => '2026-05-14', 'hasBenefit' => true], 1040.0);
		$this->assertSame(40.0, $short['hours']);
	}//end testPregnancyLeaveWithoutBenefitAddsNothingAndShortLeaveIsProrated()

	/**
	 * Two businesses under 1225 each: none passes, the deduction is refused with a warning.
	 *
	 * @return void
	 */
	public function testNoBusinessMeetingTheThresholdRefusesTheDeduction(): void {
		$result = (new HoursCriterionAdjustments())->checkBusinesses(
			hoursPerBusiness: ['sole-proprietorship' => 920.0, 'partnership-share' => 450.0],
			threshold: 1225.0
		);

		$this->assertSame(['sole-proprietorship' => false, 'partnership-share' => false], $result['perBusiness']);
		$this->assertFalse($result['deductionAllowed']);
		$this->assertSame('NO_BUSINESS_MEETS_THRESHOLD', $result['warning']);
	}//end testNoBusinessMeetingTheThresholdRefusesTheDeduction()

	/**
	 * One business at the threshold allows the deduction without a warning.
	 *
	 * @return void
	 */
	public function testOneBusinessMeetingTheThresholdAllowsTheDeduction(): void {
		$result = (new HoursCriterionAdjustments())->checkBusinesses(
			hoursPerBusiness: ['sole-proprietorship' => 1225.0, 'partnership-share' => 450.0],
			threshold: 1225.0
		);

		$this->assertTrue($result['deductionAllowed']);
		$this->assertNull($result['warning']);
	}//end testOneBusinessMeetingTheThresholdAllowsTheDeduction()
}//end class
