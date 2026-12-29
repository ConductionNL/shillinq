<?php

/**
 * Unit tests for the utilisation per person.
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
 * @spec openspec/specs/bookkeeping-consultancy-project-accounting/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Shillinq\Service\HumaniqHoursReader;
use OCA\Shillinq\Service\ProjectUtilisation;
use OCA\Shillinq\Service\ShillinqRegister;
use OCP\IAppConfig;
use OCP\IUserManager;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * REQ-CPA-011/013: billable hours over capacity per assigned person, highest
 * first; absent hours are not zero.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
final class ProjectUtilisationTest extends TestCase {

	/**
	 * The service over the given assignments and humaniq answer.
	 *
	 * @param array<int,array<string,mixed>>        $assignments The ProjectAssignment rows.
	 * @param array<string,array<string,mixed>>|null $entries     Humaniq's entries, null when it does not answer.
	 *
	 * @return ProjectUtilisation The service.
	 */
	private function service(array $assignments, ?array $entries): ProjectUtilisation {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturn('shillinq');
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('setRegister')->willReturnSelf();
		$objects->method('setSchema')->with('ProjectAssignment')->willReturnSelf();
		$objects->expects(self::once())->method('findAll')
			->with(['filters' => ['administrationId' => 'ADM-001']])
			->willReturn($assignments);

		$hours = $this->createMock(HumaniqHoursReader::class);
		$hours->expects(self::once())->method('entriesInPeriod')
			->with('ADM-001', '2026-01-01', '2026-03-31')
			->willReturn($entries);

		$users = $this->createMock(IUserManager::class);
		$users->method('getDisplayName')->willReturnMap([['anna', 'Anna de Vries'], ['bram', null]]);

		return new ProjectUtilisation(
			new ShillinqRegister($config, $objects),
			$this->createMock(LoggerInterface::class),
			$hours,
			$users
		);

	}//end service()

	/**
	 * Billable hours over capacity per person, highest first.
	 *
	 * @return void
	 */
	public function testUtilisationPerAssignedPerson(): void {
		$assignments = [
			['personId' => 'anna', 'capacityHoursPerWeek' => 32, 'startDate' => '2025-06-01'],
			['personId' => 'anna', 'capacityHoursPerWeek' => 20, 'startDate' => '2026-02-01', 'endDate' => '2026-12-31'],
			['personId' => 'bram', 'startDate' => '2026-01-15', 'endDate' => '2026-02-28'],
			// Not in the quarter, cancelled, or without a person: no row.
			['personId' => 'cees', 'startDate' => '2026-04-01'],
			['personId' => 'dirk', 'state' => 'cancelled'],
			['capacityHoursPerWeek' => 40],
		];
		$entries = [
			'e1' => ['personId' => 'anna', 'hours' => 300.0, 'billable' => true, 'approvalState' => 'approved'],
			'e2' => ['personId' => 'anna', 'hours' => 20.0, 'billable' => false, 'approvalState' => 'approved'],
			'e3' => ['personId' => 'bram', 'hours' => 52.0, 'billable' => true, 'approvalState' => 'submitted'],
			'e4' => ['personId' => 'bram', 'hours' => 99.0, 'billable' => true, 'approvalState' => 'rejected'],
			'e5' => ['personId' => 'bram', 'hours' => null, 'billable' => true, 'approvalState' => 'approved'],
			'e6' => ['personId' => 'cees', 'hours' => 10.0, 'billable' => true, 'approvalState' => 'approved'],
		];

		$result = $this->service($assignments, $entries)->between('ADM-001', '2026-01-01', '2026-03-31');

		// Q1 2026 has 64 weekdays: 12.8 weeks. Anna 32 h x 12.8 = 409.6 h, Bram 40 h x 12.8 = 512 h.
		self::assertTrue($result['available']);
		self::assertSame(['anna', 'bram'], $result['personIds']);
		self::assertSame(['Anna de Vries', 'bram'], $result['people']);
		self::assertSame([73.2, 10.2], $result['utilisation']);
		self::assertSame([300.0, 52.0], $result['billableHours']);
		self::assertSame([409.6, 512.0], $result['capacityHours']);

	}//end testUtilisationPerAssignedPerson()

	/**
	 * Scenario REQ-CPA-011: 384 billable hours over a capacity of 40 h x 64 weekdays / 5 = 512 h is 75 %.
	 *
	 * @spec openspec/specs/bookkeeping-consultancy-project-accounting/spec.md#scenario-a-75-utilisation-surfaces
	 *
	 * @return void
	 */
	public function testASeventyFivePercentUtilisationSurfaces(): void {
		$assignments = [['personId' => 'user-1', 'capacityHoursPerWeek' => 40, 'startDate' => '2026-01-01']];
		$entries     = [
			'e1' => ['personId' => 'user-1', 'hours' => 300.0, 'billable' => true, 'approvalState' => 'approved'],
			'e2' => ['personId' => 'user-1', 'hours' => 84.0, 'billable' => true, 'approvalState' => 'approved'],
		];

		$result = $this->service($assignments, $entries)->between('ADM-001', '2026-01-01', '2026-03-31');

		self::assertSame(['user-1'], $result['personIds']);
		self::assertSame([384.0], $result['billableHours']);
		self::assertSame([512.0], $result['capacityHours']);
		self::assertSame([75.0], $result['utilisation']);

	}//end testASeventyFivePercentUtilisationSurfaces()

	/**
	 * When humaniq does not answer nobody is reported at 0 %.
	 *
	 * @return void
	 */
	public function testAbsentHoursAreNotZero(): void {
		$result = $this->service([['personId' => 'anna']], null)->between('ADM-001', '2026-01-01', '2026-03-31');

		self::assertFalse($result['available']);
		self::assertSame([], $result['people']);
		self::assertSame([], $result['utilisation']);

	}//end testAbsentHoursAreNotZero()

	/**
	 * Quarters and periods.
	 *
	 * @return void
	 */
	public function testQuarterAndPeriod(): void {
		$service = $this->getMockBuilder(ProjectUtilisation::class)->disableOriginalConstructor()->onlyMethods(['between'])->getMock();
		self::assertSame(['2026-10-01', '2026-12-31'], $service->quarterOf(new \DateTimeImmutable('2026-11-30')));
		self::assertSame(['2026-01-01', '2026-03-31'], $service->quarterOf(new \DateTimeImmutable('2026-01-01')));
		self::assertSame(['2026-01-01', '2026-01-31'], $service->period('2026-01-01', '2026-01-31', 366));
		self::assertNull($service->period('2026-01-31', '2026-01-01', 366));
		self::assertNull($service->period('2026-1-1', '2026-01-31', 366));
		self::assertNull($service->period('2026-01-01', '2027-01-02', 366));

	}//end testQuarterAndPeriod()

	/**
	 * Weekdays are Monday to Friday, both ends inclusive.
	 *
	 * @return void
	 */
	public function testWeekdays(): void {
		self::assertSame(64, ProjectUtilisation::weekdays('2026-01-01', '2026-03-31'));
		self::assertSame(5, ProjectUtilisation::weekdays('2026-06-01', '2026-06-07'));
		self::assertSame(0, ProjectUtilisation::weekdays('2026-06-06', '2026-06-07'));

	}//end testWeekdays()
}//end class
