<?php

/**
 * Minimal unit-test stub of OpenRegister's ReportParameters.
 *
 * The real class lives in OpenRegister (lib/Search/Service/Reporting/ReportParameters.php);
 * this stub has its `bind()` signature so the leaf's unit tests can mock it.
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

/**
 * Stub ReportParameters.
 */
class ReportParameters {

	/**
	 * Bind the supplied values into the template's filters.
	 *
	 * @param array<string, mixed> $template The template.
	 * @param array<string, mixed> $values   The supplied values by parameter name.
	 *
	 * @return array<string, mixed> The template with every marker replaced.
	 */
	public function bind(array $template, array $values): array {
		return $template;
	}//end bind()
}//end class
