<?php

/**
 * Unit tests for HoursForecastRecalculation.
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
 * @spec openspec/specs/zzp-urencriterium-tracker/spec.md#scenario-omslagalert-bij-ziekte
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Shillinq\Guard\UrencriteriumYearGuard;
use OCA\Shillinq\Service\HoursAlertService;
use OCA\Shillinq\Service\HoursForecastRecalculation;
use OCA\Shillinq\Service\HoursForecastService;
use OCA\Shillinq\Service\RecordStoreLog;
use OCA\Shillinq\Service\RegisterBinding;
use OCA\Shillinq\Service\SchemaRecordStore;
use OCA\Shillinq\Tests\Unit\Service\Support\ObjectEntityStub;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * A recalculation that worsens the status stores the switch alert with its cause; any other does not.
 */
final class HoursForecastRecalculationTest extends TestCase {

	/**
	 * The objects saved, as [schema, object] pairs.
	 *
	 * @var list<array{0: string, 1: array<string, mixed>}>
	 */
	private array $saved = [];

	/**
	 * The records the object service finds, per schema.
	 *
	 * @var array<string, list<array<string, mixed>>>
	 */
	private array $rows = [];

	/**
	 * Build the service over an object service that records what is saved.
	 *
	 * @return HoursForecastRecalculation
	 */
	private function build(): HoursForecastRecalculation {
		$this->saved   = [];
		$schema        = '';
		$objectService = $this->createMock(ObjectServiceInterface::class);
		$objectService->method('setRegister')->willReturnSelf();
		$objectService->method('setSchema')->willReturnCallback(
			function (string $name) use (&$schema, $objectService) {
				$schema = $name;
				return $objectService;
			}
		);
		$objectService->method('saveObject')->willReturnCallback(
			function (array $object) use (&$schema): ObjectEntityStub {
				$this->saved[] = [$schema, $object];
				return new ObjectEntityStub($object);
			}
		);
		$objectService->method('findAll')->willReturnCallback(
			function () use (&$schema): array {
				return ($this->rows[$schema] ?? []);
			}
		);
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn('shillinq');
		$logger = $this->createMock(LoggerInterface::class);

		return new HoursForecastRecalculation(
			forecast: new HoursForecastService(logger: $logger),
			alerts: new HoursAlertService(logger: $logger),
			guard: new UrencriteriumYearGuard(logger: $logger),
			store: new SchemaRecordStore(
				binding: new RegisterBinding(objectService: $objectService, appConfig: $appConfig),
				log: new RecordStoreLog(logger: $logger, source: 'test')
			)
		);

	}//end build()

	/**
	 * A year record.
	 *
	 * @param string $status Its stored status.
	 * @param float  $hours  Its hours so far.
	 *
	 * @return array<string, mixed>
	 */
	private function year(string $status, float $hours): array {
		return [
			'administrationId' => 'adm-1',
			'enterpriseId'     => 'ond-1',
			'purposeNorm'      => 1225,
			'currentHours'     => $hours,
			'thresholdStatus'  => $status,
		];

	}//end year()

	/**
	 * Two weeks of sickness take an entrepreneur on track to a risk: the alert is stored at once and names the sick period.
	 *
	 * @return void
	 */
	public function testAWorseningStatusStoresTheSwitchAlertWithTheSickPeriod(): void {
		$result = $this->build()->recalculate(
			year: $this->year(status: 'ON_RATE', hours: 1000.0),
			forecastInput: ['asOf' => '2026-09-30', 'sickPeriod' => ['start' => '2026-09-01', 'end' => '2026-09-14']]
		);

		self::assertSame('RISK', $result['year']['thresholdStatus']);
		self::assertSame(['UrencriteriumYear', 'UrenAlert'], array_column($this->saved, 0));
		self::assertNotNull($result['alert']);
		self::assertSame('APPORTIONMENT_RISK', $result['alert']['type']);
		self::assertStringContainsString('ziekteperiode van 2026-09-01 tot en met 2026-09-14', $result['alert']['cause']);

	}//end testAWorseningStatusStoresTheSwitchAlertWithTheSickPeriod()

	/**
	 * A recalculation that leaves the status as it was stores the year but no alert.
	 *
	 * @return void
	 */
	public function testAnUnchangedStatusStoresNoAlert(): void {
		$result = $this->build()->recalculate(
			year: $this->year(status: 'RISK', hours: 1000.0),
			forecastInput: ['asOf' => '2026-09-30', 'sickPeriod' => ['start' => '2026-09-01', 'end' => '2026-09-14']]
		);

		self::assertNull($result['alert']);
		self::assertSame(['UrencriteriumYear'], array_column($this->saved, 0));

	}//end testAnUnchangedStatusStoresNoAlert()

	/**
	 * A recalculation that improves the status stores no alert.
	 *
	 * @return void
	 */
	public function testAnImprovingStatusStoresNoAlert(): void {
		$result = $this->build()->recalculate(
			year: $this->year(status: 'RISK', hours: 1300.0),
			forecastInput: ['asOf' => '2026-09-30']
		);

		self::assertSame('ACHIEVED', $result['year']['thresholdStatus']);
		self::assertNull($result['alert']);
		self::assertSame(['UrencriteriumYear'], array_column($this->saved, 0));

	}//end testAnImprovingStatusStoresNoAlert()

	/**
	 * Two weeks of registered sick days: saving the last one stores the switch alert, naming the whole run.
	 *
	 * @return void
	 */
	public function testASavedSickDayRecalculatesAndNamesTheRunOfSickDays(): void {
		$service    = $this->build();
		$sick       = [];
		$this->rows = ['UrencriteriumYear' => [$this->year(status: 'ON_RATE', hours: 1000.0) + ['calendarYear' => 2026]]];
		for ($day = 1; $day <= 14; $day++) {
			$sick[] = ['administrationId' => 'adm-1', 'enterpriseId' => 'ond-1', 'date' => sprintf('2026-09-%02d', $day), 'category' => 'SICK', 'hours' => 8];
		}

		$this->rows['UrenDagregistratie'] = array_merge(
			$sick,
			[['administrationId' => 'adm-1', 'enterpriseId' => 'ond-1', 'date' => '2026-08-31', 'category' => 'BILLABLE_CLIENT_WORK', 'hours' => 8]]
		);

		$result = $service->recalculateForSickDay(registration: $sick[13], asOf: '2026-09-30');

		self::assertNotNull($result);
		self::assertSame('RISK', $result['year']['thresholdStatus']);
		self::assertSame(['UrencriteriumYear', 'UrenAlert'], array_column($this->saved, 0));
		self::assertStringContainsString('ziekteperiode van 2026-09-01 tot en met 2026-09-14', (string)$result['alert']['cause']);

	}//end testASavedSickDayRecalculatesAndNamesTheRunOfSickDays()

	/**
	 * A registration that is not a sick day changes nothing.
	 *
	 * @return void
	 */
	public function testARegistrationThatIsNotASickDayChangesNothing(): void {
		$service    = $this->build();
		$this->rows = ['UrencriteriumYear' => [$this->year(status: 'ON_RATE', hours: 1000.0)]];

		$result = $service->recalculateForSickDay(
			registration: ['administrationId' => 'adm-1', 'enterpriseId' => 'ond-1', 'date' => '2026-09-14', 'category' => 'ACQUISITION', 'hours' => 2],
			asOf: '2026-09-30'
		);

		self::assertNull($result);
		self::assertSame([], $this->saved);

	}//end testARegistrationThatIsNotASickDayChangesNothing()

	/**
	 * A sick day of a year nobody tracks changes nothing.
	 *
	 * @return void
	 */
	public function testASickDayWithoutATrackedYearChangesNothing(): void {
		$service    = $this->build();
		$this->rows = [];

		$result = $service->recalculateForSickDay(
			registration: ['administrationId' => 'adm-1', 'enterpriseId' => 'ond-1', 'date' => '2026-09-14', 'category' => 'SICK', 'hours' => 8],
			asOf: '2026-09-30'
		);

		self::assertNull($result);
		self::assertSame([], $this->saved);

	}//end testASickDayWithoutATrackedYearChangesNothing()
}//end class
