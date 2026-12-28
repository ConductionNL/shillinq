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

use OCA\Shillinq\Guard\UrencriteriumYearGuard;

/**
 * Writes a recalculated forecast and, on a worsening status, the switch alert with its cause.
 *
 * @spec openspec/specs/zzp-urencriterium-tracker/spec.md#scenario-omslagalert-bij-ziekte
 */
final class HoursForecastRecalculation {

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
	 * @return array{year: array<string, mixed>, alert: array<string, mixed>|null} The stored year, and the stored alert (null when the status did not worsen).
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
}//end class
