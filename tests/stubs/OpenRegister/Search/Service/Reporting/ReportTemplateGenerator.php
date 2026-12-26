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
 * Stub: the generator; tests subclass it to answer a fixed document.
 */
class ReportTemplateGenerator {
	/**
	 * @param array<string,mixed> $template The template.
	 * @param ReportPeriod        $period   The period.
	 * @param string              $format   The format.
	 *
	 * @return array{mime:string,filename:string,bytes:string}
	 */
	public function generate(array $template, ReportPeriod $period, string $format): array {
		return ["mime" => "application/json", "filename" => "report.json", "bytes" => "{}"];
	}//end generate()
}//end class
