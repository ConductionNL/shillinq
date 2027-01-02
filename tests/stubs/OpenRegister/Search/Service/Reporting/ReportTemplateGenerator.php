<?php

/**
 * Minimal unit-test stub of OpenRegister's ReportTemplateGenerator.
 *
 * The real class lives in OpenRegister (lib/Search/Service/Reporting/ReportTemplateGenerator.php);
 * this stub has its `generate()` signature so the leaf's unit tests can mock it.
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

/**
 * Stub ReportTemplateGenerator.
 */
class ReportTemplateGenerator {

	/**
	 * Render a template over a period.
	 *
	 * @param array<string, mixed> $template The template.
	 * @param ReportPeriod         $period   The period.
	 * @param string               $format   The output format.
	 *
	 * @return array{bytes: string, mimeType?: string, filename?: string}
	 */
	public function generate(array $template, ReportPeriod $period, string $format): array {
		return ['bytes' => ''];
	}//end generate()
}//end class
