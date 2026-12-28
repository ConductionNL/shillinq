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
	 * @param array<string, mixed> $year          The UrencriteriumYear record, with its id.
	 * @param array<string, mixed> $forecastInput The forecast input (dailyTallies, asOf, vakanties...), plus an
	 *                                            optional `sickPeriod` {start, end} that triggered the recalculation.
	 *
	 * @return array{year: array<string, mixed>, alert: array<string, mixed>|null} The stored year and the stored alert, null when not worsened.
	 *
	 * @spec openspec/specs/zzp-urencriterium-tracker/spec.md#scenario-omslagalert-bij-ziekte
	 */
	public function recalculate(array $year, array $forecastInput): array {
		$oldStatus = (string)($year['thresholdStatus'] ?? 'ON_RATE');
		$updated   = $this->recalculatedYear(year: $year, forecastInput: $forecastInput);
		$stored    = $this->store->saveObject(schema: 'UrencriteriumYear', object: $updated);

		if ($this->alerts->isSwitch(oldStatus: $oldStatus, newStatus: $updated['thresholdStatus']) === false) {
			return ['year' => $stored, 'alert' => null];
		}

		$alert = $this->alerts->withSickPeriod(
			alert: $this->alerts->buildSwitchAlert(year: $updated, oldStatus: $oldStatus),
			sickPeriod: (array)($forecastInput['sickPeriod'] ?? [])
		);

		return ['year' => $stored, 'alert' => $this->store->saveObject(schema: 'UrenAlert', object: $alert)];

	}//end recalculate()

	/**
	 * The year with its recalculated forecast and status.
	 *
	 * @param array<string, mixed> $year          The UrencriteriumYear record.
	 * @param array<string, mixed> $forecastInput The forecast input.
	 *
	 * @return array<string, mixed> The year, with thresholdStatus the new status.
	 */
	private function recalculatedYear(array $year, array $forecastInput): array {
		$norm     = (int)($year['purposeNorm'] ?? 1225);
		$hours    = (float)($year['currentHours'] ?? 0.0);
		$forecast = $this->forecast->buildForecast(input: ['currentHours' => $hours, 'purposeNorm' => $norm] + $forecastInput);
		$total    = (float)$forecast['totalForecast'];

		return array_merge(
			$year,
			[
				'forecastYearEnd'    => $total,
				'prognoseConfidence' => $forecast['prognoseConfidence'],
				'thresholdStatus'    => $this->guard->bepaalDrempelStatus(currentHours: $hours, prognose: $total, norm: $norm),
				'calculatedOn'       => $forecast['calculatedOn'],
			]
		);

	}//end recalculatedYear()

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
		$date = self::sickDate(registration: $registration);
		if ($date === null) {
			return null;
		}

		$owner = self::ownerOf(registration: $registration);
		$year  = $this->store->findOne(schema: 'UrencriteriumYear', filters: $owner + ['calendarYear' => (int)substr($date, 0, 4)]);
		if ($year === null) {
			return null;
		}

		$rows = $this->registrationsOfYear(owner: $owner + ['date' => $date]);

		$sickPeriod = self::sickRun(sickDays: self::sickDays(rows: $rows) + [$date => true], date: $date);

		return $this->recalculate(year: $year, forecastInput: ['dailyTallies' => self::tallies(rows: $rows), 'asOf' => $asOf, 'sickPeriod' => $sickPeriod]);

	}//end recalculateForSickDay()

	/**
	 * The administration and enterprise a registration belongs to.
	 *
	 * @param array<string, mixed> $registration The day registration.
	 *
	 * @return array{administrationId: string, enterpriseId: string} The owner filters.
	 */
	private static function ownerOf(array $registration): array {
		return [
			'administrationId' => (string)($registration['administrationId'] ?? ''),
			'enterpriseId'     => (string)($registration['enterpriseId'] ?? ''),
		];

	}//end ownerOf()

	/**
	 * The day registrations of an enterprise in the calendar year of a date.
	 *
	 * @param array{administrationId: string, enterpriseId: string, date: string} $owner The enterprise and the date.
	 *
	 * @return array<int, array<string, mixed>> The registrations of that year.
	 */
	private function registrationsOfYear(array $owner): array {
		$date = $owner['date'];
		unset($owner['date']);

		return self::rowsOfYear(rows: $this->store->findAll(schema: 'UrenDagregistratie', filters: $owner), date: $date);

	}//end registrationsOfYear()

	/**
	 * The date of a sick-day registration, null for any other registration.
	 *
	 * @param array<string, mixed> $registration The day registration.
	 *
	 * @return string|null The date, Y-m-d.
	 */
	private static function sickDate(array $registration): ?string {
		$date = (string)($registration['date'] ?? '');
		if (($registration['category'] ?? '') !== self::SICK_CATEGORY || preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1) {
			return null;
		}

		return $date;

	}//end sickDate()

	/**
	 * The registrations in the calendar year of a date.
	 *
	 * @param array<int, array<string, mixed>> $rows The day registrations.
	 * @param string                           $date A date in the year, Y-m-d.
	 *
	 * @return array<int, array<string, mixed>> The registrations of that year.
	 */
	private static function rowsOfYear(array $rows, string $date): array {
		$prefix = substr($date, 0, 5);
		return array_values(array_filter($rows, static fn (array $row): bool => str_starts_with((string)($row['date'] ?? ''), $prefix)));

	}//end rowsOfYear()

	/**
	 * The counted hours per day, sick days left out.
	 *
	 * @param array<int, array<string, mixed>> $rows The day registrations.
	 *
	 * @return array<string, float> The tallies by date.
	 */
	private static function tallies(array $rows): array {
		$tallies = [];
		foreach ($rows as $row) {
			if (($row['category'] ?? '') !== self::SICK_CATEGORY) {
				$day           = (string)($row['date'] ?? '');
				$tallies[$day] = (($tallies[$day] ?? 0.0) + (float)($row['countedHours'] ?? $row['hours'] ?? 0.0));
			}
		}

		return $tallies;

	}//end tallies()

	/**
	 * The sick dates among the registrations.
	 *
	 * @param array<int, array<string, mixed>> $rows The day registrations.
	 *
	 * @return array<string, true> The sick dates.
	 */
	private static function sickDays(array $rows): array {
		$sick = array_filter($rows, static fn (array $row): bool => ($row['category'] ?? '') === self::SICK_CATEGORY);
		return array_fill_keys(array_map(static fn (array $row): string => (string)($row['date'] ?? ''), $sick), true);

	}//end sickDays()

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
