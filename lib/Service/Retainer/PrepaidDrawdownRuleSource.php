<?php

/**
 * Prepaid Drawdown Rule Source
 *
 * Reads the drawdown sources from the register fragment
 * (`x-shillinq-drawdown-sources` on RetainerDrawdown), so the match order of
 * REQ-RETN-015 is configuration and not code.
 *
 * @category Service
 * @package  OCA\Shillinq\Service\Retainer
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/prepaid-hour-bundles/specs/retainer-billing-management/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service\Retainer;

/**
 * Loads {@see PrepaidDrawdownRules} from the shipped fragment.
 *
 * @spec openspec/changes/prepaid-hour-bundles/specs/retainer-billing-management/spec.md
 */
class PrepaidDrawdownRuleSource {
	/**
	 * The fragment that declares the sources.
	 */
	public const FRAGMENT = __DIR__.'/../../Settings/register.d/prepaid-hour-bundles.json';

	/**
	 * The schema-level key that holds them.
	 */
	public const KEY = 'x-shillinq-drawdown-sources';

	/**
	 * The rules of one source schema, from the shipped fragment.
	 *
	 * @param string $schema The source schema.
	 * @param string $path   The fragment file (tests pass their own).
	 *
	 * @return PrepaidDrawdownRules|null Null when the fragment declares no source for the schema.
	 *
	 * @spec openspec/changes/prepaid-hour-bundles/specs/retainer-billing-management/spec.md
	 */
	public function forSchema(string $schema, string $path=self::FRAGMENT): ?PrepaidDrawdownRules {
		if (is_readable($path) === false) {
			return null;
		}

		$raw = (string) file_get_contents($path);

		$fragment = json_decode($raw, true);
		$sources  = ($fragment['components']['schemas']['RetainerDrawdown'][self::KEY] ?? null);
		if (is_array($sources) === false || is_array($sources[$schema] ?? null) === false) {
			return null;
		}

		return $this->fromArray(schema: $schema, source: $sources[$schema]);
	}//end forSchema()

	/**
	 * The rules from one declared source.
	 *
	 * @param string               $schema The source schema.
	 * @param array<string, mixed> $source The declared source.
	 *
	 * @return PrepaidDrawdownRules The rules.
	 *
	 * @spec openspec/changes/prepaid-hour-bundles/specs/retainer-billing-management/spec.md
	 */
	public function fromArray(string $schema, array $source): PrepaidDrawdownRules {
		$when = [];
		foreach ((array) ($source['when'] ?? []) as $field => $value) {
			$when[(string) $field] = (string) $value;
		}

		return new PrepaidDrawdownRules(
			schema: $schema,
			app: (string) ($source['app'] ?? ''),
			when: $when,
			hoursField: (string) ($source['hoursField'] ?? 'hours'),
			dateField: (string) ($source['dateField'] ?? 'date'),
			match: array_values(array_filter((array) ($source['match'] ?? []), 'is_array')),
		);
	}//end fromArray()
}//end class
