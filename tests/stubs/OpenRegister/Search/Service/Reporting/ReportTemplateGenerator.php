<?php

/**
 * Minimal stub of ReportTemplateGenerator for static analysis, mirroring the signatures on openregister main
 * (lib/Search/Service/Reporting/ReportTemplateGenerator.php). Not loaded at runtime.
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

class ReportTemplateGenerator {
	/**
	 * @param array<string, mixed> $template
	 *
	 * @return array{mime: string, filename: string, bytes: string}
	 */
	public function generate(array $template, ReportPeriod $period, string $format): array {
		return ["mime" => "", "filename" => "", "bytes" => ""];
	}
}
