<?php

/**
 * Hours Forecast Recalculation
 *
 * Recalculates the year-end forecast of an urencriterium year, stores the new forecast
 * and status on the year, and raises the switch alert when the status got worse
 * (REQ-URC-003).
 *
 * @category Service
 * @package  OCA\Shillinq\Service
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

namespace OCA\Shillinq\Service;

use DateTimeImmutable;
use OCA\Shillinq\Guard\UrencriteriumYearGuard;

/**
 * Writes a recalculated forecast and, on a worsening status, the switch alert with its cause.
 *
 * @spec openspec/specs/zzp-urencriterium-tracker/spec.md#scenario-omslagalert-bij-ziekte
 */
final class HoursForecastRecalculation {

	/**
	 * The day-registration category of a sick day: registered, but not counted toward the criterion.
	 */
	public const SICK_CATEGORY = 'SICK';

	/**
	 * Construct the service.
	 *
	 * @param HoursForecastService  $forecast The forecast builder.
	 * @param HoursAlertService     $alerts   The alert builder.
	 * @param UrencriteriumYearGuard $guard   Classifies the status from hours, forecast and norm.
	 * @param SchemaRecordStore     $store    Saves objects in the register.
	 */
	public function __construct(
		private readonly HoursForecastService $forecast,
		private readonly HoursAlertService $alerts,
		private readonly UrencriteriumYearGuard $guard,
		private readonly SchemaRecordStore $store,
	) {
	}//end __construct()

	/**
	 * Recalculate the forecast of a year, store it, and raise a switch alert when the status worsened.
	 *
	 * @param array<string, mixed>                $year          The UrencriteriumYear record, with its id.
	 * @param array<string, mixed>                $forecastInput The forecast input: dailyTallies, asOf, vakanties...
	 * @param array{start?: string, end?: string} $sickPeriod    The sick period that triggered the recalculation, dates Y-m-d; empty when none did.
	 *
	 * @return array{year: array<string, mixed>, alert: array<string, mixed>|null} The stored year and the stored alert, null when not worsened.
	 *
	 * @spec openspec/specs/zzp-urencriterium-tracker/spec.md#scenario-omslagalert-bij-ziekte
	 */
	public function recalculate(array $year, array $forecastInput, array $sickPeriod=[]): array {
		$oldStatus = (string)($year['thresholdStatus'] ?? 'ON_RATE');
		$norm      = (int)($year['purposeNorm'] ?? 1225);
		$hours     = (float)($year['currentHours'] ?? 0.0);

		$forecast = $this->forecast->buildForecast(
			input: $forecastInput + ['currentHours' => $hours, 'purposeNorm' => $norm]
		);
		$total    = (float)$forecast['totalForecast'];
		$newStatus = $this->guard->bepaalDrempelStatus(currentHours: $hours, prognose: $total, norm: $norm);

		$updated = array_merge(
			$year,
			[
				'forecastYearEnd'     => $total,
				'prognoseConfidence'  => $forecast['prognoseConfidence'],
				'thresholdStatus'     => $newStatus,
				'calculatedOn'        => $forecast['calculatedOn'],
			]
		);
		$stored  = $this->store->saveObject(schema: 'UrencriteriumYear', object: $updated);

		if ($this->alerts->isSwitch(oldStatus: $oldStatus, newStatus: $newStatus) === false) {
			return ['year' => $stored, 'alert' => null];
		}

		$alert = $this->alerts->buildSwitchAlert(year: $updated, oldStatus: $oldStatus, newStatus: $newStatus);
		$alert = $this->alerts->withSickPeriod(alert: $alert, sickPeriod: $sickPeriod);

		return ['year' => $stored, 'alert' => $this->store->saveObject(schema: 'UrenAlert', object: $alert)];

	}//end recalculate()

	/**
	 * Recalculate the year of a registered sick day, naming the run of sick days around it as the cause.
	 *
	 * Any other registration, or a sick day without a tracked year, changes nothing.
	 *
	 * @param array<string, mixed> $registration The saved UrenDagregistratie record.
	 * @param string               $asOf         The day the forecast runs from, Y-m-d.
	 *
	 * @return array{year: array<string, mixed>, alert: array<string, mixed>|null}|null The result, null when nothing was recalculated.
	 *
	 * @spec openspec/specs/zzp-urencriterium-tracker/spec.md#scenario-omslagalert-bij-ziekte
	 */
	public function recalculateForSickDay(array $registration, string $asOf): ?array {
		$date = (string)($registration['date'] ?? '');
		if (($registration['category'] ?? '') !== self::SICK_CATEGORY || preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1) {
			return null;
		}

		$owner = [
			'administrationId' => (string)($registration['administrationId'] ?? ''),
			'enterpriseId'     => (string)($registration['enterpriseId'] ?? ''),
		];
		$year  = $this->store->findOne(
			schema: 'UrencriteriumYear',
			filters: $owner + ['calendarYear' => (int)substr($date, 0, 4)]
		);
		if ($year === null) {
			return null;
		}

		[$tallies, $sickDays] = self::talliesAndSickDays(
			registrations: $this->store->findAll(schema: 'UrenDagregistratie', filters: $owner),
			calendarYear: substr($date, 0, 4)
		);
		$sickDays[$date] = true;

		return $this->recalculate(
			year: $year,
			forecastInput: ['dailyTallies' => $tallies, 'asOf' => $asOf],
			sickPeriod: self::sickRun(sickDays: $sickDays, date: $date)
		);

	}//end recalculateForSickDay()

	/**
	 * The counted hours per day of one calendar year, and its sick days.
	 *
	 * @param array<int, array<string, mixed>> $registrations The day registrations.
	 * @param string                           $calendarYear  The year, four digits.
	 *
	 * @return array{0: array<string, float>, 1: array<string, true>} The tallies by date, and the sick dates.
	 */
	private static function talliesAndSickDays(array $registrations, string $calendarYear): array {
		$tallies  = [];
		$sickDays = [];
		foreach ($registrations as $row) {
			$day = (string)($row['date'] ?? '');
			if (str_starts_with($day, $calendarYear.'-') === false) {
				continue;
			}

			if (($row['category'] ?? '') === self::SICK_CATEGORY) {
				$sickDays[$day] = true;
				continue;
			}

			$tallies[$day] = (($tallies[$day] ?? 0.0) + (float)($row['countedHours'] ?? $row['hours'] ?? 0.0));
		}

		return [$tallies, $sickDays];

	}//end talliesAndSickDays()

	/**
	 * The unbroken run of sick days that contains a date.
	 *
	 * @param array<string, true> $sickDays The sick dates.
	 * @param string              $date     A sick date, Y-m-d.
	 *
	 * @return array{start: string, end: string} The first and last day of the run.
	 */
	private static function sickRun(array $sickDays, string $date): array {
		$day   = new DateTimeImmutable($date);
		$start = $day;
		while (isset($sickDays[$start->modify('-1 day')->format('Y-m-d')]) === true) {
			$start = $start->modify('-1 day');
		}

		$end = $day;
		while (isset($sickDays[$end->modify('+1 day')->format('Y-m-d')]) === true) {
			$end = $end->modify('+1 day');
		}

		return ['start' => $start->format('Y-m-d'), 'end' => $end->format('Y-m-d')];

	}//end sickRun()
}//end class
