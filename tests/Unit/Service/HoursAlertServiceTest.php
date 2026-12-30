<?php

/**
 * Unit tests for HoursAlertService.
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
 * @spec openspec/changes/archive/2026-06-14-zzp-urencriterium-tracker/tasks.md#task-13
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\Shillinq\Service\HoursAlertService;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Covers REQ-URC-003: alert-trigger quarterly + drempel-omslag with handelingsperspectief.
 */
final class HoursAlertServiceTest extends TestCase {

	/**
	 * Build a service.
	 *
	 * @return HoursAlertService
	 */
	private function build(): HoursAlertService {
		return new HoursAlertService(logger: $this->createMock(LoggerInterface::class));
	}//end build()

	/**
	 * Quarter-end dates are detected.
	 *
	 * @return void
	 */
	public function testIsKwartaalEindeRecognisesAllFour(): void {
		$service = $this->build();
		self::assertTrue($service->isKwartaalEinde(date: '2026-03-31'));
		self::assertTrue($service->isKwartaalEinde(date: '2026-06-30'));
		self::assertTrue($service->isKwartaalEinde(date: '2026-09-30'));
		self::assertTrue($service->isKwartaalEinde(date: '2026-12-31'));
		self::assertFalse($service->isKwartaalEinde(date: '2026-04-15'));

	}//end testIsKwartaalEindeRecognisesAllFour()

	/**
	 * Omslag from OP_KOERS to RISICO triggers, BEHAALD → OP_KOERS does not.
	 *
	 * @return void
	 */
	public function testIsOmslagOnlyOnHigherSeverity(): void {
		$service = $this->build();

		self::assertTrue($service->isOmslag(oldStatus: 'ON_RATE', newStatus: 'RISK'));
		self::assertTrue($service->isOmslag(oldStatus: 'RISK', newStatus: 'CRITICAL'));
		self::assertTrue($service->isOmslag(oldStatus: 'ON_RATE', newStatus: 'CRITICAL'));

		// Going safer is NOT an omslag worth alerting on.
		self::assertFalse($service->isOmslag(oldStatus: 'CRITICAL', newStatus: 'RISK'));
		self::assertFalse($service->isOmslag(oldStatus: 'ACHIEVED', newStatus: 'ON_RATE'));

		// Unknown statuses don't alert.
		self::assertFalse($service->isOmslag(oldStatus: 'UNKNOWN', newStatus: 'CRITICAL'));

	}//end testIsOmslagOnlyOnHigherSeverity()

	/**
	 * Kwartaal-alert sets type, urgentie INFO, ≥3 acties.
	 *
	 * @return void
	 */
	public function testKwartaalAlertShape(): void {
		$alert = $this->build()->buildQuarterAlert(
			year: [
				'administrationId' => 'adm-1',
				'enterpriseId' => 'ond-1',
				'purposeNorm' => 1225,
				'currentHours' => 700.0,
				'forecastYearEnd' => 1150.0,
				'thresholdStatus' => 'RISK',
			],
			date: '2026-09-30'
		);

		self::assertSame('QUARTER_END', $alert['type']);
		self::assertSame('INFO', $alert['urgency']);
		self::assertSame('2026-09-30', $alert['triggerDate']);
		self::assertSame(75.0, $alert['deficit']);
		self::assertGreaterThanOrEqual(3, count($alert['actionPerspective']));

	}//end testKwartaalAlertShape()

	/**
	 * Q3 quarter-end with 916 hours and a 1180 forecast raises a quarter alert with a deficit and at least three actions.
	 *
	 * @return void
	 */
	public function testQ3EndWithForecastShortfallRaisesAlertWithActions(): void {
		$service = $this->build();
		self::assertTrue($service->isKwartaalEinde('2026-09-30'));

		$alert = $service->buildQuarterAlert(
			year: [
				'administrationId' => 'adm-1',
				'enterpriseId' => 'ond-1',
				'purposeNorm' => 1225,
				'currentHours' => 916.0,
				'forecastYearEnd' => 1180.0,
				'thresholdStatus' => 'RISK',
			],
			date: '2026-09-30'
		);

		self::assertSame('QUARTER_END', $alert['type']);
		self::assertSame('2026-09-30', $alert['triggerDate']);
		self::assertSame(45.0, $alert['deficit']);
		self::assertGreaterThanOrEqual(3, count($alert['actionPerspective']));
		self::assertContainsOnly('string', $alert['actionPerspective']);

	}//end testQ3EndWithForecastShortfallRaisesAlertWithActions()

	/**
	 * Q3 batch with forecast 1180 under norm 1225 adds FORECAST_RISK_DROP with at least three actions.
	 *
	 * @return void
	 */
	public function testQuarterBatchRaisesForecastRiskDropWhenUnderNorm(): void {
		$alerts = $this->build()->buildQuarterAlerts(
			year: ['enterpriseId' => 'ond-1', 'purposeNorm' => 1225, 'currentHours' => 916.0, 'forecastYearEnd' => 1180.0],
			date: '2026-09-30'
		);

		self::assertSame(['QUARTER_END', 'FORECAST_RISK_DROP'], array_column($alerts, 'type'));
		self::assertSame('WARNING', $alerts[1]['urgency']);
		self::assertSame(45.0, $alerts[1]['deficit']);
		self::assertGreaterThanOrEqual(3, count($alerts[1]['actionPerspective']));
	}//end testQuarterBatchRaisesForecastRiskDropWhenUnderNorm()

	/**
	 * A forecast at or over the norm raises only the quarter-end notice.
	 *
	 * @return void
	 */
	public function testQuarterBatchRaisesNoShortfallAlertAtNorm(): void {
		$alerts = $this->build()->buildQuarterAlerts(
			year: ['enterpriseId' => 'ond-1', 'purposeNorm' => 1225, 'currentHours' => 916.0, 'forecastYearEnd' => 1225.0],
			date: '2026-09-30'
		);

		self::assertSame(['QUARTER_END'], array_column($alerts, 'type'));
	}//end testQuarterBatchRaisesNoShortfallAlertAtNorm()

	/**
	 * Omslag to KRITIEK builds an OMSLAG_KRITIEK alert with urgentie KRITIEK.
	 *
	 * @return void
	 */
	public function testOmslagToKritiek(): void {
		$alert = $this->build()->bouwOmslagAlert(
			year: [
				'administrationId' => 'adm-1',
				'enterpriseId' => 'ond-1',
				'purposeNorm' => 1225,
				'currentHours' => 600.0,
				'forecastYearEnd' => 900.0,
				'thresholdStatus' => 'CRITICAL',
			],
			oldStatus: 'RISK',
			newStatus: 'CRITICAL'
		);

		self::assertSame('APPORTIONMENT_CRITICAL', $alert['type']);
		self::assertSame('CRITICAL', $alert['urgency']);
		self::assertStringContainsString('RISK', $alert['cause']);
		self::assertStringContainsString('CRITICAL', $alert['cause']);
		self::assertGreaterThanOrEqual(3, count($alert['actionPerspective']));

	}//end testOmslagToKritiek()

	/**
	 * Scenario "Omslagalert bij ziekte": two weeks of sickness tip ON_RATE into
	 * RISK, and the alert's cause names that sick period by its dates.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/zzp-urencriterium-tracker/spec.md#scenario-omslagalert-bij-ziekte
	 */
	public function testSwitchAlertNamesTheSickPeriod(): void {
		$service = $this->build();
		$alert   = $service->withSickPeriod(
			alert: $service->bouwOmslagAlert(
				year: [
					'administrationId' => 'adm-1',
					'enterpriseId' => 'ond-1',
					'purposeNorm' => 1225,
					'currentHours' => 700.0,
					'forecastYearEnd' => 1150.0,
					'thresholdStatus' => 'RISK',
				],
				oldStatus: 'ON_RATE',
				newStatus: 'RISK'
			),
			sickPeriod: ['start' => '2026-09-01', 'end' => '2026-09-14']
		);

		self::assertSame('APPORTIONMENT_RISK', $alert['type']);
		self::assertSame(gmdate('Y-m-d'), $alert['triggerDate'], 'the alert is raised at once');
		self::assertStringContainsString('ON_RATE', $alert['cause']);
		self::assertStringContainsString('RISK', $alert['cause']);
		self::assertStringContainsString('ziekteperiode van 2026-09-01 tot en met 2026-09-14', $alert['cause']);

	}//end testSwitchAlertNamesTheSickPeriod()

	/**
	 * A switch without a sick period, or with half a period, names only the statuses.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/zzp-urencriterium-tracker/spec.md#scenario-omslagalert-bij-ziekte
	 */
	public function testSwitchAlertWithoutACompleteSickPeriodNamesOnlyTheStatuses(): void {
		$year = ['administrationId' => 'adm-1', 'forecastYearEnd' => 1150.0];

		$plain = $this->build()->bouwOmslagAlert(year: $year, oldStatus: 'ON_RATE', newStatus: 'RISK');
		$half  = $this->build()->withSickPeriod(alert: $plain, sickPeriod: ['start' => '2026-09-01']);

		self::assertSame('Prognose-omslag van ON_RATE naar RISK', $plain['cause']);
		self::assertSame('Prognose-omslag van ON_RATE naar RISK', $half['cause']);

	}//end testSwitchAlertWithoutACompleteSickPeriodNamesOnlyTheStatuses()

	/**
	 * Handelingsperspectief always returns ≥3 acties even when BEHAALD.
	 *
	 * @return void
	 */
	public function testHandelingsperspectiefMinimumWhenBehaald(): void {
		$acties = $this->build()->handelingsperspectief(
			year: [
				'purposeNorm' => 1225,
				'currentHours' => 1250.0,
				'forecastYearEnd' => 1400.0,
				'thresholdStatus' => 'ACHIEVED',
			]
		);

		self::assertGreaterThanOrEqual(3, count($acties));

	}//end testHandelingsperspectiefMinimumWhenBehaald()

	/**
	 * Handelingsperspectief mentions fiscal verlies EUR when there is a tekort.
	 *
	 * @return void
	 */
	public function testHandelingsperspectiefMentionsFiscaalVerliesOnTekort(): void {
		$acties = $this->build()->handelingsperspectief(
			year: [
				'purposeNorm' => 1225,
				'currentHours' => 400.0,
				'forecastYearEnd' => 800.0,
			]
		);

		$joined = implode(' || ', $acties);
		self::assertStringContainsString('EUR', $joined);
		self::assertStringContainsString('acquisitie', strtolower($joined));

	}//end testHandelingsperspectiefMentionsFiscaalVerliesOnTekort()

}//end class
