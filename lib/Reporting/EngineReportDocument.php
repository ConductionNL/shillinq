<?php

/**
 * The JSON document OpenRegister's report engine writes for a template, read by section key.
 *
 * @category Reporting
 * @package  OCA\Shillinq\Reporting
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/cash-flow-statement-template/specs/bookkeeping-financial-statements/spec.md#requirement-the-cash-flow-statement-is-a-report-template-on-the-engine-req-rcf-005
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Reporting;

use InvalidArgumentException;

/**
 * Reads the engine's `json` output (`{version, title, sections: [{key, type,
 * groups, metric}]}`): a metric section's value and a grouped section's
 * groups, by the section's key. A screen or route that shows a template's
 * figures reads them through this instead of decoding the document itself.
 *
 * @spec openspec/changes/cash-flow-statement-template/specs/bookkeeping-financial-statements/spec.md#requirement-the-cash-flow-statement-is-a-report-template-on-the-engine-req-rcf-005
 */
final class EngineReportDocument {

	/**
	 * Hold the sections by key.
	 *
	 * @param array<string, array<string, mixed>> $sections The sections, by key.
	 */
	private function __construct(
		private readonly array $sections,
	) {
	}//end __construct()

	/**
	 * Read the document the engine wrote.
	 *
	 * @param string $json The JSON document.
	 *
	 * @return self
	 *
	 * @throws InvalidArgumentException When it is not an engine document.
	 *
	 * @spec openspec/changes/cash-flow-statement-template/specs/bookkeeping-financial-statements/spec.md#requirement-the-cash-flow-statement-is-a-report-template-on-the-engine-req-rcf-005
	 */
	public static function fromJson(string $json): self {
		$document = json_decode($json, true);
		if (is_array($document) === false || is_array($document['sections'] ?? null) === false) {
			throw new InvalidArgumentException('The report engine did not return a document with sections.');
		}

		$sections = [];
		foreach ($document['sections'] as $section) {
			if (is_array($section) === true && is_string($section['key'] ?? null) === true && $section['key'] !== '') {
				$sections[$section['key']] = $section;
			}
		}

		return new self(sections: $sections);
	}//end fromJson()

	/**
	 * A metric section's value; null when the section is missing or has no value.
	 *
	 * @param string $key The section key.
	 *
	 * @return float|null
	 *
	 * @spec openspec/changes/cash-flow-statement-template/specs/bookkeeping-financial-statements/spec.md#requirement-the-cash-flow-statement-is-a-report-template-on-the-engine-req-rcf-005
	 */
	public function metric(string $key): ?float {
		$value = ($this->sections[$key]['metric']['value'] ?? null);
		if (is_int($value) === false && is_float($value) === false) {
			return null;
		}

		return (float)$value;
	}//end metric()

	/**
	 * A section's groups as label and value; empty when the section is missing.
	 *
	 * @param string $key The section key.
	 *
	 * @return array<int, array{key: string, value: float}>
	 *
	 * @spec openspec/changes/cash-flow-statement-template/specs/bookkeeping-financial-statements/spec.md#requirement-the-cash-flow-statement-is-a-report-template-on-the-engine-req-rcf-005
	 */
	public function groups(string $key): array {
		$groups = [];
		foreach ((array)($this->sections[$key]['groups'] ?? []) as $group) {
			if (is_array($group) === false || is_numeric($group['value'] ?? null) === false) {
				continue;
			}

			$groups[] = ['key' => (string)($group['key'] ?? ''), 'value' => (float)$group['value']];
		}

		return $groups;
	}//end groups()
}//end class
