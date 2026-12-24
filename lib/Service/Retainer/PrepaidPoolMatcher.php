<?php

/**
 * Prepaid Pool Matcher
 *
 * Picks the prepaid pool an approved entry draws down, by the match rules of
 * {@see PrepaidDrawdownRules} in order: the first rule that finds exactly one
 * active prepaid pool wins. A rule that finds two or more stops the search:
 * the entry draws down nothing, and the outcome says why, never a guess.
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
 * Pure match of an entry against candidate pools.
 *
 * @spec openspec/changes/prepaid-hour-bundles/specs/retainer-billing-management/spec.md
 */
class PrepaidPoolMatcher {
	/**
	 * The pool an entry draws down.
	 *
	 * @param PrepaidDrawdownRules             $rules The source's rules.
	 * @param array<string, mixed>             $entry The approved entry.
	 * @param array<int, array<string, mixed>> $pools The administration's pools (any kind, any state).
	 *
	 * @return array{pool: array<string, mixed>|null, reason: string} The pool, or null with the reason.
	 *
	 * @spec openspec/changes/prepaid-hour-bundles/specs/retainer-billing-management/spec.md
	 */
	public function match(PrepaidDrawdownRules $rules, array $entry, array $pools): array {
		$open = array_values(array_filter($pools, fn (array $pool): bool => $this->isOpenPrepaid(pool: $pool)));
		foreach ($rules->match as $rule) {
			$key = $this->entryKey(rule: $rule, entry: $entry);
			if ($key === '') {
				continue;
			}

			$poolField  = (string) ($rule['poolField'] ?? '');
			$candidates = array_values(
				array_filter($open, static fn (array $pool): bool => (string) ($pool[$poolField] ?? '') === $key)
			);
			if (count($candidates) === 1) {
				return ['pool' => $candidates[0], 'reason' => 'matched on '.$poolField];
			}

			if (count($candidates) > 1) {
				return ['pool' => null, 'reason' => count($candidates).' active prepaid pools share '.$poolField.' '.$key];
			}
		}

		return ['pool' => null, 'reason' => 'no active prepaid pool matches'];
	}//end match()

	/**
	 * The value a rule matches on, or '' when the rule does not apply to the entry.
	 *
	 * @param array<string, mixed> $rule  The match rule.
	 * @param array<string, mixed> $entry The entry.
	 *
	 * @return string The key.
	 */
	private function entryKey(array $rule, array $entry): string {
		$typeField = (string) ($rule['typeField'] ?? '');
		if ($typeField !== '' && in_array((string) ($entry[$typeField] ?? ''), (array) ($rule['types'] ?? []), true) === false) {
			return '';
		}

		return trim((string) ($entry[(string) ($rule['entryField'] ?? '')] ?? ''));
	}//end entryKey()

	/**
	 * Whether a pool is an active prepaid pool.
	 *
	 * @param array<string, mixed> $pool The pool.
	 *
	 * @return bool True for an active prepaid pool.
	 */
	private function isOpenPrepaid(array $pool): bool {
		return ($pool['poolKind'] ?? '') === 'prepaid' && ($pool['status'] ?? '') === 'active';
	}//end isOpenPrepaid()
}//end class
