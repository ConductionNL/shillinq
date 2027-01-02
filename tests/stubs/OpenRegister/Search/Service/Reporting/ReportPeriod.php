<?php

/**
 * Minimal unit-test stub of OpenRegister's ReportPeriod value object.
 *
 * The real class lives in OpenRegister (lib/Search/Service/Reporting/ReportPeriod.php)
 * and is present at runtime inside a deployed Nextcloud tree; this stub carries the
 * two dates so the leaf's unit tests can build a period without the engine.
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

/**
 * Stub ReportPeriod: a from and a to date, `Y-m-d`.
 */
final class ReportPeriod {

	/**
	 * The first day.
	 *
	 * @var string
	 */
	public readonly string $from;

	/**
	 * The last day.
	 *
	 * @var string
	 */
	public readonly string $to;

	/**
	 * Build the period.
	 *
	 * @param string $from The first day.
	 * @param string $to   The last day.
	 */
	public function __construct(string $from, string $to) {
		$this->from = $from;
		$this->to = $to;
	}//end __construct()
}//end class
