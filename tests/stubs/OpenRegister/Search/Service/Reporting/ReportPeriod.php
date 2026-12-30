<?php

/**
 * Minimal stub of ReportPeriod for static analysis, mirroring the signatures on openregister main
 * (lib/Search/Service/Reporting/ReportPeriod.php). Not loaded at runtime.
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

final class ReportPeriod {
	public readonly string $from;
	public readonly string $to;

	public function __construct(string $from, string $to) {
		$this->from = $from;
		$this->to   = $to;
	}
}
