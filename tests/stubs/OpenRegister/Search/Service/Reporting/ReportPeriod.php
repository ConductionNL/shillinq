<?php

/**
 * Minimal unit-test stub of an OpenRegister report class; the real one runs inside a deployed Nextcloud.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

/**
 * Stub: a period with two bounds.
 */
class ReportPeriod {
	public function __construct(public readonly string $from, public readonly string $to) {
	}//end __construct()
}//end class
