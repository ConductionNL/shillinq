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
 * Stub: swaps every {"$param": name} marker in the sections for the supplied value.
 */
class ReportParameters {
	/**
	 * @param array<string,mixed> $template The template.
	 * @param array<string,mixed> $values   The values.
	 *
	 * @return array<string,mixed>
	 */
	public function bind(array $template, array $values): array {
		$template["sections"] = $this->swap(node: $template["sections"], values: $values);

		return $template;
	}//end bind()

	/**
	 * @param mixed               $node   A node.
	 * @param array<string,mixed> $values The values.
	 *
	 * @return mixed
	 */
	private function swap(mixed $node, array $values): mixed {
		if (is_array($node) === false) {
			return $node;
		}

		if (isset($node["\$param"]) === true) {
			return $values[$node["\$param"]];
		}

		return array_map(fn (mixed $child): mixed => $this->swap(node: $child, values: $values), $node);
	}//end swap()
}//end class
