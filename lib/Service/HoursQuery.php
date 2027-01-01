<?php

/**
 * Hours query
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

/**
 * Which hours a statutory guard counts: one administration, one person, one calendar year.
 *
 * @spec openspec/changes/hours-to-humaniq/tasks.md#4-repoint-each-consumer-statutory-ones-last
 */
final class HoursQuery {

	/**
	 * Wire the query.
	 *
	 * @param string $administrationId The administration whose hours source decides the records, empty when unknown.
	 * @param string $personId         The person whose hours are summed.
	 * @param int    $year             The calendar year.
	 *
	 * @return void
	 */
	public function __construct(
		public readonly string $administrationId,
		public readonly string $personId,
		public readonly int $year,
	) {
	}//end __construct()
}//end class
