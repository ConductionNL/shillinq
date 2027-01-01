<?php

/**
 * Hours Quarter Alert Run
 *
 * On a quarter-end date, builds the quarter-end and forecast-shortfall alerts
 * for every hours-criterion year of the running year and saves each alert
 * once per enterprise, type and trigger date (zzp-urencriterium-tracker,
 * REQ-URC-003). Any other date saves nothing.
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
 * @spec openspec/specs/zzp-urencriterium-tracker/spec.md#requirement-req-urc-003-drempel-alerts-op-kritieke-momenten
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service;

use OCA\Shillinq\Service\PublicSector\PublicSectorRecords;

/**
 * Saves the quarter-end hours alerts of one day.
 *
 * @spec openspec/specs/zzp-urencriterium-tracker/spec.md#requirement-req-urc-003-drempel-alerts-op-kritieke-momenten
 */
class HoursQuarterAlertRun {

	private const YEAR_SCHEMA = 'UrencriteriumYear';

	private const ALERT_SCHEMA = 'UrenAlert';

	/**
	 * How many days back a missed quarter end is still caught up.
	 *
	 * @var int
	 */
	private const CATCH_UP_DAYS = 3;

	/**
	 * Constructor.
	 *
	 * @param PublicSectorRecords $records Reads and saves register objects
	 * @param HoursAlertService   $alerts  Builds the alerts
	 */
	public function __construct(
		private readonly PublicSectorRecords $records,
		private readonly HoursAlertService $alerts,
	) {
	}//end __construct()

	/**
	 * Builds and saves the alerts for the given day.
	 *
	 * @param string $today The day, as Y-m-d
	 *
	 * @return array{years: int, saved: int, alreadySaved: int}
	 *
	 * @spec openspec/specs/zzp-urencriterium-tracker/spec.md#requirement-req-urc-003-drempel-alerts-op-kritieke-momenten
	 */
	public function run(string $today): array {
		$counts     = ['years' => 0, 'saved' => 0, 'alreadySaved' => 0];
		$quarterEnd = $this->latestQuarterEnd(today: $today);
		if ($quarterEnd === null) {
			return $counts;
		}

		foreach ($this->years(today: $quarterEnd) as $year) {
			[$saved, $alreadySaved] = $this->saveYear(year: $year, today: $quarterEnd);
			$counts['years']++;
			$counts['saved']        += $saved;
			$counts['alreadySaved'] += $alreadySaved;
		}

		return $counts;

	}//end run()

	/**
	 * The latest quarter end from the given day back over the catch-up days, or null when there is none.
	 *
	 * A cron that runs late still finds the quarter end it missed.
	 *
	 * @param string $today The day, as Y-m-d
	 *
	 * @return string|null The quarter end, as Y-m-d
	 *
	 * @spec openspec/specs/zzp-urencriterium-tracker/spec.md#requirement-req-urc-003-drempel-alerts-op-kritieke-momenten
	 */
	private function latestQuarterEnd(string $today): ?string {
		$day = \DateTimeImmutable::createFromFormat('!Y-m-d', $today);
		if ($day === false) {
			return null;
		}

		for ($back = 0; $back <= self::CATCH_UP_DAYS; $back++) {
			$date = $day->modify('-'.$back.' days')->format('Y-m-d');
			if ($this->alerts->isKwartaalEinde(date: $date) === true) {
				return $date;
			}
		}

		return null;
	}//end latestQuarterEnd()

	/**
	 * The hours-criterion years of the calendar year of a day.
	 *
	 * @param string $today The day, as Y-m-d
	 *
	 * @return list<array<string, mixed>>
	 *
	 * @spec openspec/specs/zzp-urencriterium-tracker/spec.md#requirement-req-urc-003-drempel-alerts-op-kritieke-momenten
	 */
	private function years(string $today): array {
		$calendarYear = (int)substr($today, 0, 4);
		$years        = $this->records->records(schema: self::YEAR_SCHEMA, filters: ['calendarYear' => $calendarYear]);

		return array_values(
			array_filter(
				$years,
				static fn (array $year): bool => (int)($year['calendarYear'] ?? 0) === $calendarYear && (string)($year['enterpriseId'] ?? '') !== ''
			)
		);

	}//end years()

	/**
	 * Saves the alerts of one year that are not saved yet for the day.
	 *
	 * @param array<string, mixed> $year  The hours-criterion year
	 * @param string               $today The day, as Y-m-d
	 *
	 * @return array{0: int, 1: int} The alerts saved and the alerts already saved
	 *
	 * @spec openspec/specs/zzp-urencriterium-tracker/spec.md#requirement-req-urc-003-drempel-alerts-op-kritieke-momenten
	 */
	private function saveYear(array $year, string $today): array {
		$known = $this->savedTypes(enterpriseId: (string)$year['enterpriseId'], triggerDate: $today);
		$counts = [0, 0];
		foreach ($this->alerts->buildQuarterAlerts(year: $year, date: $today) as $alert) {
			if (isset($known[$alert['type']]) === true) {
				$counts[1]++;
				continue;
			}

			$this->records->create(schema: self::ALERT_SCHEMA, object: $alert);
			$known[$alert['type']] = true;
			$counts[0]++;
		}

		return $counts;

	}//end saveYear()

	/**
	 * The alert types already saved for an enterprise on a trigger date.
	 *
	 * @param string $enterpriseId The enterprise
	 * @param string $triggerDate  The trigger date, as Y-m-d
	 *
	 * @return array<string, true>
	 *
	 * @spec openspec/specs/zzp-urencriterium-tracker/spec.md#requirement-req-urc-003-drempel-alerts-op-kritieke-momenten
	 */
	private function savedTypes(string $enterpriseId, string $triggerDate): array {
		$types   = [];
		$filters = ['enterpriseId' => $enterpriseId, 'triggerDate' => $triggerDate];
		foreach ($this->records->records(schema: self::ALERT_SCHEMA, filters: $filters) as $alert) {
			if ((string)($alert['enterpriseId'] ?? '') === $enterpriseId && (string)($alert['triggerDate'] ?? '') === $triggerDate) {
				$types[(string)($alert['type'] ?? '')] = true;
			}
		}

		return $types;

	}//end savedTypes()
}//end class
