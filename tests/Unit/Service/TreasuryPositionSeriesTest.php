<?php

/**
 * Unit tests for the treasury position series.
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
 * @spec openspec/specs/bookkeeping-wet-fido-treasury/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use DateTimeImmutable;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Shillinq\Service\TreasuryPositionSeries;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The series reads one administration's SchatkistPosition records, keeps the
 * window up to today, orders them by business day and carries the threshold
 * amount as the reference line.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
final class TreasuryPositionSeriesTest extends TestCase {

	/**
	 * Build the series over the given rows, today being 2026-06-10.
	 *
	 * @param array<int,mixed>  $rows    The rows findAll answers.
	 * @param RuntimeException|null $failure A failure findAll throws instead.
	 *
	 * @return TreasuryPositionSeries The series.
	 */
	private function series(array $rows, ?RuntimeException $failure=null): TreasuryPositionSeries {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturn('shillinq');

		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('setRegister')->with('shillinq')->willReturnSelf();
		$objects->method('setSchema')->with('SchatkistPosition')->willReturnSelf();
		$find = $objects->expects(self::once())->method('findAll')
			->with(['filters' => ['administrationId' => 'ADM-001']]);
		if ($failure !== null) {
			$find->willThrowException($failure);
		} else {
			$find->willReturn($rows);
		}

		$time = $this->createMock(ITimeFactory::class);
		$time->method('now')->willReturn(new DateTimeImmutable('2026-06-10 14:30:00'));

		return new TreasuryPositionSeries($config, $this->createMock(LoggerInterface::class), $objects, $time);

	}//end series()

	/**
	 * In-window days come oldest first with the latest applying threshold.
	 *
	 * @return void
	 */
	public function testOrdersTheWindowAndCarriesTheThreshold(): void {
		$result = $this->series(
			[
				[
					'businessDate'           => '2026-06-10',
					'position'               => 1600000,
					'thresholdAmountApplies' => true,
					'thresholdAmountAmount'  => 1500000,
					'aboveThreshold'         => true,
				],
				['businessDate' => '2026-06-08', 'position' => 900000.456, 'thresholdAmountApplies' => true, 'thresholdAmountAmount' => 1400000],
				['businessDate' => '2026-06-01', 'position' => 1200000, 'thresholdAmountApplies' => false],
				// Outside the 10-day window, and after today.
				['businessDate' => '2026-05-31', 'position' => 5],
				['businessDate' => '2026-06-11', 'position' => 6],
				// No usable date.
				['businessDate' => 'yesterday', 'position' => 7],
				'not a row',
			]
		)->series('ADM-001', 10);

		self::assertSame(['2026-06-01', '2026-06-08', '2026-06-10'], $result['dates']);
		self::assertSame([1200000.0, 900000.46, 1600000.0], $result['position']);
		self::assertSame(1500000.0, $result['threshold']);
		self::assertSame('EUR', $result['currency']);
		self::assertSame(1, $result['daysAboveThreshold']);

	}//end testOrdersTheWindowAndCarriesTheThreshold()

	/**
	 * Without an applying threshold there is no reference line.
	 *
	 * @return void
	 */
	public function testNoThresholdWhenItAppliesOnNoDay(): void {
		$result = $this->series(
			[
				[
					'businessDate'           => '2026-06-09T00:00:00+00:00',
					'position'               => 10,
					'currency'               => 'EUR',
					'thresholdAmountApplies' => false,
					'thresholdAmountAmount'  => 99,
				],
			]
		)->series('ADM-001', 90);

		self::assertSame(['2026-06-09'], $result['dates']);
		self::assertNull($result['threshold']);
		self::assertSame(0, $result['daysAboveThreshold']);

	}//end testNoThresholdWhenItAppliesOnNoDay()

	/**
	 * A failing read answers an empty series instead of an error.
	 *
	 * @return void
	 */
	public function testAFailingReadIsAnEmptySeries(): void {
		$result = $this->series([], new RuntimeException('no schema'))->series('ADM-001', 90);

		self::assertSame([], $result['dates']);
		self::assertSame([], $result['position']);
		self::assertNull($result['threshold']);

	}//end testAFailingReadIsAnEmptySeries()
}//end class
