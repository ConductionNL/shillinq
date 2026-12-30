<?php

/**
 * Tests for HoursQuarterAlertRun: the quarter-end hours alerts are saved once,
 * only on a quarter end, and the forecast-shortfall alert only under the norm.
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
 * @spec openspec/specs/zzp-urencriterium-tracker/spec.md#requirement-req-urc-003-drempel-alerts-op-kritieke-momenten
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\Shillinq\Service\HoursAlertService;
use OCA\Shillinq\Service\HoursQuarterAlertRun;
use OCA\Shillinq\Service\PublicSector\PublicSectorRecords;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(HoursQuarterAlertRun::class)]
#[UsesClass(HoursAlertService::class)]
final class HoursQuarterAlertRunTest extends TestCase {

	/**
	 * Objects per schema slug, as the fake object service holds them.
	 *
	 * @var array<string, list<array<string, mixed>>>
	 */
	private array $store = [];

	/**
	 * A run over an object service that keeps its objects in $this->store.
	 *
	 * @return HoursQuarterAlertRun
	 */
	private function alertRun(): HoursQuarterAlertRun {
		$records = $this->createMock(PublicSectorRecords::class);
		$records->method('records')->willReturnCallback(
			function (string $schema, array $filters): array {
				return array_values(
					array_filter(
						($this->store[$schema] ?? []),
						static function (array $row) use ($filters): bool {
							foreach ($filters as $key => $value) {
								if (($row[$key] ?? null) !== $value) {
									return false;
								}
							}

							return true;
						}
					)
				);
			}
		);
		$records->method('create')->willReturnCallback(
			function (string $schema, array $object): string {
				$object['id'] = 'alert-' . count($this->store[$schema] ?? []);
				$this->store[$schema][] = $object;
				return $object['id'];
			}
		);

		return new HoursQuarterAlertRun(
			records: $records,
			alerts: new HoursAlertService(logger: $this->createMock(LoggerInterface::class))
		);

	}//end alertRun()

	/**
	 * One hours-criterion year of enterprise ent-1 in 2026.
	 *
	 * @param float $forecast The year-end forecast
	 *
	 * @return void
	 */
	private function givenYear(float $forecast): void {
		$this->store['UrencriteriumYear'] = [
			[
				'id'              => 'year-1',
				'administrationId' => 'adm-1',
				'enterpriseId'    => 'ent-1',
				'calendarYear'    => 2026,
				'purposeNorm'     => 1225,
				'currentHours'    => 916,
				'forecastYearEnd' => $forecast,
				'thresholdStatus' => 'RISK',
			],
		];

	}//end givenYear()

	/**
	 * The types of the saved alerts.
	 *
	 * @return list<string>
	 */
	private function savedTypes(): array {
		return array_column(($this->store['UrenAlert'] ?? []), 'type');

	}//end savedTypes()

	/**
	 * Under the norm on 30 September: a quarter-end and a forecast-shortfall
	 * alert, and a second run that day saves no duplicates.
	 *
	 * @return void
	 */
	public function testAQuarterEndUnderTheNormSavesBothAlertsOnce(): void {
		$this->givenYear(forecast: 1180.0);
		$run = $this->alertRun();

		$first = $run->run(today: '2026-09-30');

		$this->assertSame(['QUARTER_END', 'FORECAST_RISK_DROP'], $this->savedTypes());
		$this->assertSame(['years' => 1, 'saved' => 2, 'alreadySaved' => 0], $first);
		foreach ($this->store['UrenAlert'] as $alert) {
			$this->assertSame('ent-1', $alert['enterpriseId']);
			$this->assertSame('2026-09-30', $alert['triggerDate']);
		}

		$second = $run->run(today: '2026-09-30');

		$this->assertCount(2, $this->store['UrenAlert']);
		$this->assertSame(['years' => 1, 'saved' => 0, 'alreadySaved' => 2], $second);

	}//end testAQuarterEndUnderTheNormSavesBothAlertsOnce()

	/**
	 * At or above the norm only the quarter-end alert is saved.
	 *
	 * @return void
	 */
	public function testAQuarterEndAtTheNormSavesOnlyTheQuarterEndAlert(): void {
		$this->givenYear(forecast: 1225.0);

		$counts = $this->alertRun()->run(today: '2026-12-31');

		$this->assertSame(['QUARTER_END'], $this->savedTypes());
		$this->assertSame(1, $counts['saved']);

	}//end testAQuarterEndAtTheNormSavesOnlyTheQuarterEndAlert()

	/**
	 * A day that is not a quarter end saves nothing.
	 *
	 * @return void
	 */
	public function testADayThatIsNotAQuarterEndSavesNothing(): void {
		$this->givenYear(forecast: 1180.0);

		$counts = $this->alertRun()->run(today: '2026-09-29');

		$this->assertSame([], $this->savedTypes());
		$this->assertSame(['years' => 0, 'saved' => 0, 'alreadySaved' => 0], $counts);

	}//end testADayThatIsNotAQuarterEndSavesNothing()

	/**
	 * A year of another calendar year gets no alert.
	 *
	 * @return void
	 */
	public function testAnotherCalendarYearGetsNoAlert(): void {
		$this->givenYear(forecast: 1180.0);

		$counts = $this->alertRun()->run(today: '2027-03-31');

		$this->assertSame([], $this->savedTypes());
		$this->assertSame(0, $counts['years']);

	}//end testAnotherCalendarYearGetsNoAlert()

	/**
	 * A run that is a day late (1 October) saves the 30 September alerts with
	 * that trigger date, and a run on 2 October saves no duplicates.
	 *
	 * @return void
	 */
	public function testALateRunCatchesUpTheMissedQuarterEndWithoutDuplicates(): void {
		$this->givenYear(forecast: 1180.0);
		$run = $this->alertRun();

		$late = $run->run(today: '2026-10-01');

		$this->assertSame(['QUARTER_END', 'FORECAST_RISK_DROP'], $this->savedTypes());
		$this->assertSame(['years' => 1, 'saved' => 2, 'alreadySaved' => 0], $late);
		foreach ($this->store['UrenAlert'] as $alert) {
			$this->assertSame('2026-09-30', $alert['triggerDate']);
		}

		$next = $run->run(today: '2026-10-02');

		$this->assertCount(2, $this->store['UrenAlert']);
		$this->assertSame(['years' => 1, 'saved' => 0, 'alreadySaved' => 2], $next);

	}//end testALateRunCatchesUpTheMissedQuarterEndWithoutDuplicates()

	/**
	 * A quarter end more than the catch-up days ago is left alone.
	 *
	 * @return void
	 */
	public function testAQuarterEndLongPastIsNotCaughtUp(): void {
		$this->givenYear(forecast: 1180.0);

		$counts = $this->alertRun()->run(today: '2026-10-04');

		$this->assertSame([], $this->savedTypes());
		$this->assertSame(0, $counts['years']);

	}//end testAQuarterEndLongPastIsNotCaughtUp()
}//end class
