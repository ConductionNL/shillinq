<?php

/**
 * Minimal stub of ReportParameters for static analysis, mirroring the signatures on openregister main
 * (lib/Search/Service/Reporting/ReportParameters.php). Not loaded at runtime.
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

final class ReportParameters {
	/**
	 * @param array<string, mixed> $template
	 * @param array<string, mixed> $values
	 *
	 * @return array<string, mixed>
	 */
	public function bind(array $template, array $values): array {
		// Records the bound values so a test can see what a caller bound.
		$template['boundValues'] = $values;

		return $template;
	}
}
