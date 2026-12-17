<?php

/**
 * Shillinq CbcrLineArithmetic trait.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The pure line and figure arithmetic of the country-by-country report:
 * which ledger lines count, their signed amounts, the category of an account,
 * and the sums and notes built from them. No state, no storage.
 *
 * @category Service
 * @package  OCA\Shillinq\Service\Cbcr
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/tax-cbcr-and-pillar2-returns/tasks.md#task-3.3
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service\Cbcr;

/**
 * Pure line and figure arithmetic of the country-by-country report.
 */
trait CbcrLineArithmetic {
	/**
	 * Whether a line counts: its result stamp says so, or, unstamped, its transaction is posted.
	 *
	 * @param array<string,mixed>      $line        The line.
	 * @param array<string,mixed>|null $transaction Its transaction.
	 *
	 * @return bool
	 */
	private static function counts(array $line, ?array $transaction): bool {
		if (array_key_exists('countsInResult', $line) === true && $line['countsInResult'] !== null) {
			return ($line['countsInResult'] === true);
		}

		return (($transaction['state'] ?? '') === 'posted');
	}//end counts()

	/**
	 * The credit-positive amount of a line.
	 *
	 * @param array<string,mixed> $line The line.
	 *
	 * @return float
	 */
	private static function signed(array $line): float {
		if (is_numeric($line['signedAmount'] ?? null) === true) {
			return (float)$line['signedAmount'];
		}

		$amount = (float)($line['amount'] ?? 0);
		if (($line['side'] ?? '') === 'debit') {
			return -$amount;
		}

		return $amount;
	}//end signed()

	/**
	 * Whether a line is on a profit and loss account.
	 *
	 * @param array<string,mixed> $line    The line.
	 * @param array<string,mixed> $account Its account.
	 *
	 * @return bool
	 */
	private static function isResultLine(array $line, array $account): bool {
		if (($line['accountClass'] ?? '') !== '') {
			return ($line['accountClass'] === 'pnl');
		}

		return in_array((string)($account['accountType'] ?? ''), ['revenue', 'expense'], true);
	}//end isResultLine()

	/**
	 * The account's CbC category, null when it has none.
	 *
	 * @param array<string,mixed> $account The account.
	 *
	 * @return string|null
	 */
	private static function categoryOf(array $account): ?string {
		$category = trim((string)($account['cbcrCategory'] ?? ''));
		if ($category === '') {
			return null;
		}

		return $category;
	}//end categoryOf()

	/**
	 * The amount when it applies, else zero.
	 *
	 * @param bool  $applies Whether it applies.
	 * @param float $amount  The amount.
	 *
	 * @return float
	 */
	private static function when(bool $applies, float $amount): float {
		if ($applies === true) {
			return $amount;
		}

		return 0.0;
	}//end when()

	/**
	 * The ten counterparties with the most revenue.
	 *
	 * @param array<string,array<string,mixed>> $counterparties Revenue per counterparty.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private static function top(array $counterparties): array {
		$rows = array_values($counterparties);
		usort(
			$rows,
			static function (array $left, array $right): int {
				return [$right['amount'], $left['ref']] <=> [$left['amount'], $right['ref']];
			}
		);

		return array_map(
			static fn (array $row): array => ['ref' => $row['ref'], 'amount' => round($row['amount'], 2), 'related' => $row['related']],
			array_slice($rows, 0, 10)
		);
	}//end top()

	/**
	 * The sum of the members' figures, with the union of their activities.
	 *
	 * @param array<int,array{entity:array<string,mixed>,figures:array<string,mixed>}> $members The entities and their figures.
	 *
	 * @return array<string,mixed>
	 */
	private static function sum(array $members): array {
		$keys       = array_merge(self::FIGURES, self::PILLAR2_INPUTS);
		$sum        = array_fill_keys($keys, 0.0);
		$activities = [];
		$methods    = [];
		foreach ($members as $member) {
			foreach ($keys as $key) {
				$sum[$key] += (float)($member['figures'][$key] ?? 0);
			}

			foreach ((array)($member['entity']['bizActivities'] ?? []) as $code) {
				$activities[(string)$code] = true;
			}

			if (($member['figures']['employeeMethod'] ?? '') !== '') {
				$methods[(string)$member['figures']['employeeMethod']][] = (string)($member['entity']['entityName'] ?? '');
			}
		}

		$sum = array_map(static fn (float $amount): float => round($amount, 2), $sum);
		$sum['numberOfEmployees'] = (int)round($sum['numberOfEmployees']);
		ksort($activities);

		return $sum + ['mainBusinessActivities' => array_keys($activities), 'employeeMethodologyNote' => self::methodologyNote(methods: $methods)];
	}//end sum()

	/**
	 * The note naming how each entity's employees were counted.
	 *
	 * @param array<string,array<int,string>> $methods Entity names per employee method.
	 *
	 * @return string
	 */
	private static function methodologyNote(array $methods): string {
		ksort($methods);
		$labels = ['humaniq' => 'Headcount at year end from humaniq: ', 'entered' => 'Entered: '];
		$notes  = [];
		foreach ($methods as $method => $names) {
			$notes[] = ($labels[$method] ?? 'Entered: ') . implode(', ', $names);
		}

		return implode('; ', $notes);
	}//end methodologyNote()

	/**
	 * The CbC jurisdiction of an entity: its tax residency, else its jurisdiction, else stateless.
	 *
	 * @param array<string,mixed> $entity The entity.
	 *
	 * @return string
	 */
	private static function jurisdictionOf(array $entity): string {
		foreach (['taxResidency', 'jurisdiction'] as $field) {
			$code = strtoupper(trim((string)($entity[$field] ?? '')));
			if (preg_match('/^[A-Z]{2}$/', $code) === 1) {
				return $code;
			}
		}

		return self::STATELESS;
	}//end jurisdictionOf()

	/**
	 * The fiscal year's first and last day: the assessment's, else the calendar year.
	 *
	 * @param array<string,mixed>|null $assessment The scope assessment.
	 * @param int                      $fiscalYear The fiscal year.
	 *
	 * @return array{0:string,1:string}
	 */
	private static function yearBounds(?array $assessment, int $fiscalYear): array {
		$start = substr((string)($assessment['fiscalYearStart'] ?? ''), 0, 10);
		$end   = substr((string)($assessment['fiscalYearEnd'] ?? ''), 0, 10);
		if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $start) === 1 && preg_match('/^\d{4}-\d{2}-\d{2}$/', $end) === 1) {
			return [$start, $end];
		}

		return [sprintf('%04d-01-01', $fiscalYear), sprintf('%04d-12-31', $fiscalYear)];
	}//end yearBounds()
}//end trait
