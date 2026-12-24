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
	 * @param EntryChange                      $change The counting entry and its rules.
	 * @param array<int, array<string, mixed>> $pools  Candidate pools (any kind, any state).
	 *
	 * @return array{pool: array<string, mixed>|null, reason: string} The pool, or null with the reason.
	 *
	 * @spec openspec/changes/prepaid-hour-bundles/specs/retainer-billing-management/spec.md
	 */
	public function match(EntryChange $change, array $pools): array {
		$open = array_values(array_filter($pools, fn (array $pool): bool => $this->isOpenPrepaid(pool: $pool)));
		foreach ($this->keys(change: $change) as [$poolField, $key]) {
			$candidates = array_values(
				array_filter($open, static fn (array $pool): bool => (string) ($pool[$poolField] ?? '') === $key)
			);
			if ($candidates !== []) {
				return $this->outcome(candidates: $candidates, match: $poolField.' '.$key);
			}
		}

		return ['pool' => null, 'reason' => 'no active prepaid pool matches'];
	}//end match()

	/**
	 * The pool field and the entry's value of every rule that applies, in order.
	 *
	 * @param EntryChange $change The entry and its rules.
	 *
	 * @return array<int, array{0: string, 1: string}> Pool field and key per rule.
	 *
	 * @spec openspec/changes/prepaid-hour-bundles/specs/retainer-billing-management/spec.md
	 */
	public function keys(EntryChange $change): array {
		$keys = [];
		foreach ($change->rules->match as $rule) {
			$key = $change->field(field: (string) ($rule['entryField'] ?? ''));
			if ($key !== '' && $this->typeFits(rule: $rule, change: $change) === true) {
				$keys[] = [(string) ($rule['poolField'] ?? ''), $key];
			}
		}

		return $keys;
	}//end keys()

	/**
	 * Whether the entry's record type is one the rule names; a rule without a type field fits every entry.
	 *
	 * @param array<string, mixed> $rule   The match rule.
	 * @param EntryChange          $change The entry.
	 *
	 * @return bool True when the rule applies.
	 */
	private function typeFits(array $rule, EntryChange $change): bool {
		$typeField = (string) ($rule['typeField'] ?? '');
		if ($typeField === '') {
			return true;
		}

		return in_array($change->field(field: $typeField), (array) ($rule['types'] ?? []), true);
	}//end typeFits()

	/**
	 * The outcome of the first rule that found pools: one wins, more is no guess.
	 *
	 * @param array<int, array<string, mixed>> $candidates The pools the rule found.
	 * @param string                           $match      The pool field and key.
	 *
	 * @return array{pool: array<string, mixed>|null, reason: string} The outcome.
	 */
	private function outcome(array $candidates, string $match): array {
		if (count($candidates) === 1) {
			return ['pool' => $candidates[0], 'reason' => 'matched on '.$match];
		}

		return ['pool' => null, 'reason' => count($candidates).' active prepaid pools share '.$match];
	}//end outcome()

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
