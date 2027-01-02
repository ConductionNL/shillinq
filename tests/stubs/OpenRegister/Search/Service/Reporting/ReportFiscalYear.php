<?php

/**
 * Minimal stub of ReportFiscalYear for static analysis, mirroring the signatures on openregister main
 * (lib/Search/Service/Reporting/ReportFiscalYear.php). Not loaded at runtime.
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

final class ReportFiscalYear {
	public function __construct(private int $startMonth) {
	}

	public function period(int $year): ReportPeriod {
		$startYear = ($this->startMonth > 1) ? ($year - 1) : $year;

		return new ReportPeriod(from: sprintf('%04d-%02d-01', $startYear, $this->startMonth), to: sprintf('%04d-12-31', $year));
	}
}
