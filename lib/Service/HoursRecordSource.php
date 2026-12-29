<?php

/**
 * Hours record source
 *
 * @category Service
 * @package  OCA\Shillinq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://shillinq.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/hours-to-humaniq/tasks.md#4-repoint-each-consumer-statutory-ones-last
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service;

use RuntimeException;

/**
 * Chooses the hour records a statutory guard counts, by the administration's setting.
 *
 * An administration on the default keeps the UrenRegistratie records it was handed.
 * One that has been switched to humaniq gets its humaniq hours for the year, mapped
 * to the same record shape. When humaniq does not answer, the choice fails loudly:
 * a statutory count must never fall back to zero or to the other source silently.
 *
 * @spec openspec/changes/hours-to-humaniq/tasks.md#4-repoint-each-consumer-statutory-ones-last
 */
class HoursRecordSource {

	/**
	 * Wire collaborators.
	 *
	 * @param HoursSourceSetting $setting Which source an administration reads.
	 * @param HumaniqHoursReader $reader  Humaniq's hours.
	 * @param HumaniqGuardRecords $mapping Maps humaniq entries to the records the guard reads.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly HoursSourceSetting $setting,
		private readonly HumaniqHoursReader $reader,
		private readonly HumaniqGuardRecords $mapping = new HumaniqGuardRecords(),
	) {
	}//end __construct()

	/**
	 * The records a guard counts for one administration and calendar year.
	 *
	 * @param string                                  $administrationId The administration, empty when unknown.
	 * @param int                                     $year             The calendar year.
	 * @param array<int|string, array<string, mixed>> $registered       The UrenRegistratie records the caller holds.
	 *
	 * @return array<int|string, array<string, mixed>> The records to count.
	 *
	 * @throws RuntimeException When the administration reads humaniq and humaniq does not answer.
	 *
	 * @spec openspec/changes/hours-to-humaniq/tasks.md#4-repoint-each-consumer-statutory-ones-last
	 */
	public function recordsFor(string $administrationId, int $year, array $registered): array {
		if ($this->setting->sourceFor(administrationId: $administrationId) !== HoursSourceSetting::HUMANIQ) {
			return $registered;
		}

		$entries = $this->reader->entriesInPeriod(
			administrationId: $administrationId,
			from: sprintf('%04d-01-01', $year),
			until: sprintf('%04d-12-31', $year)
		);
		if ($entries === null) {
			throw new RuntimeException('Humaniq does not answer, so the hours of administration ' . $administrationId . ' cannot be counted.');
		}

		return $this->mapping->fromEntries(entries: $entries);
	}//end recordsFor()
}//end class
