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

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Shillinq\Kernel\Contracts\RegisterLocationInterface;
use OCA\Shillinq\Util\ObjectIdentifier;

/**
 * Saves the quarter-end hours alerts of one day.
 *
 * @spec openspec/specs/zzp-urencriterium-tracker/spec.md#requirement-req-urc-003-drempel-alerts-op-kritieke-momenten
 */
class HoursQuarterAlertRun {

	private const YEAR_SCHEMA = 'UrencriteriumYear';

	private const ALERT_SCHEMA = 'UrenAlert';

	/**
	 * Constructor.
	 *
	 * @param ObjectServiceInterface    $objectService    OpenRegister object access
	 * @param RegisterLocationInterface $registerLocation Shillinq's register
	 * @param HoursAlertService         $alerts           Builds the alerts
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
		private readonly RegisterLocationInterface $registerLocation,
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
		$counts = ['years' => 0, 'saved' => 0, 'alreadySaved' => 0];
		if ($this->alerts->isKwartaalEinde(date: $today) === false) {
			return $counts;
		}

		$calendarYear = (int)substr($today, 0, 4);
		foreach ($this->records(schema: self::YEAR_SCHEMA, filters: ['calendarYear' => $calendarYear]) as $year) {
			if ((int)($year['calendarYear'] ?? 0) !== $calendarYear || (string)($year['enterpriseId'] ?? '') === '') {
				continue;
			}

			$counts['years']++;
			$saved = $this->savedTypes(enterpriseId: (string)$year['enterpriseId'], triggerDate: $today);
			foreach ($this->alerts->buildQuarterAlerts(year: $year, date: $today) as $alert) {
				if (isset($saved[$alert['type']]) === true) {
					$counts['alreadySaved']++;
					continue;
				}

				$this->scoped(schema: self::ALERT_SCHEMA)->saveObject($alert);
				$saved[$alert['type']] = true;
				$counts['saved']++;
			}
		}

		return $counts;

	}//end run()

	/**
	 * The alert types already saved for an enterprise on a trigger date.
	 *
	 * @param string $enterpriseId The enterprise
	 * @param string $triggerDate  The trigger date, as Y-m-d
	 *
	 * @return array<string, true>
	 */
	private function savedTypes(string $enterpriseId, string $triggerDate): array {
		$types   = [];
		$filters = ['enterpriseId' => $enterpriseId, 'triggerDate' => $triggerDate];
		foreach ($this->records(schema: self::ALERT_SCHEMA, filters: $filters) as $alert) {
			if ((string)($alert['enterpriseId'] ?? '') === $enterpriseId && (string)($alert['triggerDate'] ?? '') === $triggerDate) {
				$types[(string)($alert['type'] ?? '')] = true;
			}
		}

		return $types;

	}//end savedTypes()

	/**
	 * The objects of a schema that match the filters.
	 *
	 * @param string               $schema  The schema slug
	 * @param array<string, mixed> $filters The filters
	 *
	 * @return list<array<string, mixed>>
	 */
	private function records(string $schema, array $filters): array {
		$records = [];
		foreach ($this->scoped(schema: $schema)->findAll(['filters' => $filters, 'limit' => 10000]) as $row) {
			$record = ObjectIdentifier::recordWithId(candidate: $row);
			if ($record !== null) {
				$records[] = $record;
			}
		}

		return $records;

	}//end records()

	/**
	 * The object service scoped to Shillinq's register and a schema.
	 *
	 * @param string $schema The schema slug
	 *
	 * @return ObjectServiceInterface
	 */
	private function scoped(string $schema): ObjectServiceInterface {
		return $this->objectService->setRegister($this->registerLocation->getRegisterSlug())->setSchema($schema);

	}//end scoped()
}//end class
