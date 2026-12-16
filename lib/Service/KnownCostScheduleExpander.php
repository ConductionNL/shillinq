<?php

/**
 * Known Cost Schedule Expander
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The pure arithmetic half of `budget-known-costs` (REQ-BKC-003, REQ-BKC-006,
 * REQ-BKC-010): expands one `CashflowRecurring`-shaped row into its 12
 * monthly cent contributions for a requested fiscal year. Mirrors
 * `BbvProgrammeBudgetCalculator`'s "reads NOTHING" contract exactly — no
 * constructor dependency on `ObjectServiceInterface` or any OpenRegister
 * type, so every scenario here is a plain PHPUnit fixture, no store, no
 * mock (`design.md` §6).
 *
 * ## Monthly granularity, not the 13-week engine's weekly one
 *
 * `BudgetLine` has 12 monthly slots; `CashflowRecurring.dagFromMonth`
 * (day-of-month precision) is irrelevant at this granularity — this class
 * only needs which calendar month(s) a recurrence lands in for the
 * requested fiscal year, never which day. This is a deliberate, narrower
 * re-derivation of the same schedule fields the (unbuilt) 13-week weekly
 * expansion would have needed — `CashflowWeek`/`CashflowForecastHorizon`
 * are not touched (`design.md` §6a).
 *
 * ## Frequency -> months-in-scope
 *
 *  - `MONTHLY`: `standardAmount` books once per in-scope calendar month,
 *    unchanged.
 *  - `QUARTERLY`: `standardAmount` is spread EVENLY across the 3 months of
 *    each quarter inside `[validFrom, validTo] ∩ fiscalYear`
 *    (`standardAmount ÷ 3` per in-scope month) — a stated convention for
 *    begroting planning purposes, not the actual GL posting shape
 *    (`design.md` §6b/§6d).
 *  - `ANNUALLY`: `standardAmount` books whole in `monthOfYear`, when that
 *    month is in scope.
 *  - `WEEKLY`/`FORTNIGHTLY` (REQ-BKC-010, RULING 2 2026-08-20): exact
 *    per-occurrence date enumeration, NEVER an averaged 52/12 or 26/12
 *    factor. The first occurrence is `validFrom` itself; every subsequent
 *    occurrence steps by 7 (`WEEKLY`) or 14 (`FORTNIGHTLY`) days, bounded
 *    by `validTo` when set. Each in-scope month books
 *    `standardAmount × <occurrences landing in that month>` — a
 *    4-Monday month and a 5-Monday month of the same indefinite recurrence
 *    genuinely receive different totals (`design.md` §6d).
 *
 * ## `validFrom`/`validTo` bounding (REQ-BKC-006)
 *
 * A calendar month strictly before `validFrom`'s month, or strictly after
 * `validTo`'s month when `validTo` is set, contributes `0` — not
 * "unprojectable", a genuine zero. `validTo: null` means every month from
 * `validFrom` onward, across every fiscal year, is in scope (`design.md`
 * §6c).
 *
 * ## Indexation (REQ-BKC-003)
 *
 * `FIXED`: `standardAmount` applies unchanged in every in-scope month,
 * regardless of fiscal year. `CPI_PAST_YEAR` with `cpiRatePercent` set:
 * the amount compounds once per calendar year relative to `validFrom`'s
 * own year — `amountForYear(Y) = standardAmount × (1 + cpiRatePercent /
 * 100) ^ (Y - validFromYear)` — applied uniformly to every in-scope month
 * of fiscal year `Y`, integer cents, rounded once per computed monthly
 * value, never mid-chain (`design.md` §6e). For `WEEKLY`/`FORTNIGHTLY`,
 * the same per-year factor is applied to the per-occurrence amount before
 * multiplying by the month's occurrence count (`design.md` §6d point 3).
 * `CPI_PAST_YEAR` with `cpiRatePercent` null is a declared-but-unusable
 * state (a genuine pre-existing gap this change closes minimally,
 * `design.md` §3a/§3b): {@see expand()} returns a typed
 * `needsOperatorInput` result for the WHOLE row rather than silently
 * substituting `FIXED` or a zero rate.
 *
 * @category Service
 * @package  OCA\Shillinq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-24-budget-known-costs/specs/budget-known-costs/spec.md#req-bkc-003
 * @spec openspec/changes/archive/2026-11-24-budget-known-costs/specs/budget-known-costs/spec.md#req-bkc-006
 * @spec openspec/changes/archive/2026-11-24-budget-known-costs/specs/budget-known-costs/spec.md#req-bkc-010
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service;

use OCA\Shillinq\Support\Cents;
use DateTimeImmutable;

/**
 * Pure `CashflowRecurring` -> 12-monthly-cents schedule arithmetic.
 * Reads nothing; every input is the caller's own already-loaded row.
 *
 * Declares `implements KnownCostScheduleExpanderInterface` to close the
 * integration seam budget-scenarios declared for it. Until this declaration
 * existed, `BudgetScenarioRegistration` refused to bind the interface and
 * threw by design, so `BudgetScenarioEvaluator` could not evaluate any
 * `RECURRING_*` modifier at all. Both PRs were green in isolation and red
 * only once both were on `development` — the class landed with #967 and the
 * binding with #981, and neither could observe the other.
 *
 * The signature already matched the interface exactly, as that interface's
 * own docblock states; only the declaration was missing.
 *
 * @spec openspec/changes/archive/2026-11-24-budget-known-costs/specs/budget-known-costs/spec.md#req-bkc-003
 */
class KnownCostScheduleExpander implements KnownCostScheduleExpanderInterface {
	/**
	 * Zero-padded month keys, `"01"` through `"12"`, in calendar order.
	 *
	 * @var list<string>
	 */
	private const MONTH_KEYS = ['01', '02', '03', '04', '05', '06', '07', '08', '09', '10', '11', '12'];

	/**
	 * Step in days between occurrences for the date-enumerated frequencies.
	 *
	 * @var array<string,int>
	 */
	private const OCCURRENCE_STEP_DAYS = ['WEEKLY' => 7, 'FORTNIGHTLY' => 14];

	/**
	 * Expand one `CashflowRecurring`-shaped row into its 12 monthly cent
	 * contributions for `$fiscalYear`.
	 *
	 * @param array<string,mixed> $recurring `CashflowRecurring`-shaped array (`frequency`,
	 *                                       `standardAmount`, `validFrom`, `validTo`,
	 *                                       `indexationRule`, `cpiRatePercent`, `monthOfYear`).
	 * @param integer $fiscalYear The calendar year to compute monthly amounts for.
	 * @param array<string,mixed>|null $contract The linked Contract, when `contractReference` is
	 *                                           set — unused by this class's own arithmetic (the
	 *                                           Contract window is enforced by
	 *                                           {@see \OCA\Shillinq\Guard\CashflowRecurringGuard}
	 *                                           at save time, REQ-BKC-002); accepted for the
	 *                                           design's declared public surface / call-site
	 *                                           parity (`design.md` §6).
	 *
	 * @return array{kind:string,monthlyCents?:array<int|string,int>} Either
	 *         `['kind' => 'amounts', 'monthlyCents' => ["01" => int, ..., "12" => int]]` or
	 *         `['kind' => 'needsOperatorInput']` when `indexationRule = CPI_PAST_YEAR` and
	 *         `cpiRatePercent` is null (REQ-BKC-003).
	 *
	 *         `int|string` keys, not `string`: built from MONTH_KEYS `['01' … '12']`,
	 *         and PHP coerces a canonical numeric string key to int, so `"01".."09"`
	 *         stay strings while `10`, `11`, `12` are ints.
	 *
	 * @spec openspec/changes/archive/2026-11-24-budget-known-costs/specs/budget-known-costs/spec.md#req-bkc-003
	 * @spec openspec/changes/archive/2026-11-24-budget-known-costs/specs/budget-known-costs/spec.md#req-bkc-006
	 * @spec openspec/changes/archive/2026-11-24-budget-known-costs/specs/budget-known-costs/spec.md#req-bkc-010
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) $contract is documented
	 *     above as accepted for the design's declared public surface / call-site
	 *     parity and is genuinely unused by this pure class's own arithmetic.
	 *     It is deliberately NOT named `$_contract`: the interface calls it
	 *     `$contract`, and this codebase calls with named arguments, so a
	 *     leading-underscore rename here would make `expand(contract: …)` a fatal
	 *     unknown-named-parameter error against the very type the caller holds.
	 *     Psalm reports the divergence as ParamNameMismatch.
	 */
	public function expand(array $recurring, int $fiscalYear, ?array $contract = null): array {
		if ($this->needsOperatorInput(recurring: $recurring) === true) {
			return ['kind' => 'needsOperatorInput'];
		}

		$schedule = $this->schedule(recurring: $recurring, fiscalYear: $fiscalYear);
		if ($schedule === null) {
			// Malformed input the guard should already have rejected on
			// save — fail closed to an all-zero schedule rather than throw,
			// consistent with this class's pure/no-exceptions contract.
			return ['kind' => 'amounts', 'monthlyCents' => $this->zeroMonths()];
		}

		return ['kind' => 'amounts', 'monthlyCents' => $this->monthlyCents(schedule: $schedule, recurring: $recurring)];

	}//end expand()

	/**
	 * Whether the row is CPI-indexed without an operator-supplied rate
	 * (REQ-BKC-003).
	 *
	 * @param array<string,mixed> $recurring `CashflowRecurring`-shaped array.
	 *
	 * @return boolean
	 */
	private function needsOperatorInput(array $recurring): bool {
		return (string)($recurring['indexationRule'] ?? 'FIXED') === 'CPI_PAST_YEAR'
			&& ($recurring['cpiRatePercent'] ?? null) === null;

	}//end needsOperatorInput()

	/**
	 * Resolve the row's window and per-occurrence amount for `$fiscalYear`, or
	 * null when `validFrom` is missing or unparseable.
	 *
	 * @param array<string,mixed> $recurring  `CashflowRecurring`-shaped array.
	 * @param integer             $fiscalYear The fiscal year being computed.
	 *
	 * @return KnownCostSchedule|null
	 */
	private function schedule(array $recurring, int $fiscalYear): ?KnownCostSchedule {
		$validFrom = $this->parseDate(value: (string)($recurring['validFrom'] ?? ''));
		if ($validFrom === null) {
			return null;
		}

		$schedule = new KnownCostSchedule();
		$schedule->validFrom = $validFrom;
		$schedule->validTo = $this->validTo(recurring: $recurring);
		$schedule->fiscalYear = $fiscalYear;
		$factor = $this->indexationFactor(recurring: $recurring, schedule: $schedule);
		$schedule->perOccurrence = ((float)($recurring['standardAmount'] ?? 0.0) * $factor);

		return $schedule;

	}//end schedule()

	/**
	 * The row's validTo, or null when absent, empty or unparseable.
	 *
	 * @param array<string,mixed> $recurring `CashflowRecurring`-shaped array.
	 *
	 * @return DateTimeImmutable|null
	 */
	private function validTo(array $recurring): ?DateTimeImmutable {
		$validToRaw = ($recurring['validTo'] ?? null);
		if ($validToRaw === null || $validToRaw === '') {
			return null;
		}

		return $this->parseDate(value: (string)$validToRaw);

	}//end validTo()

	/**
	 * Dispatch the row's `frequency` to its expansion.
	 *
	 * @param KnownCostSchedule   $schedule  The resolved schedule.
	 * @param array<string,mixed> $recurring `CashflowRecurring`-shaped array.
	 *
	 * @return array<int|string,int> `"01".."12" => cents`.
	 */
	private function monthlyCents(KnownCostSchedule $schedule, array $recurring): array {
		$frequency = (string)($recurring['frequency'] ?? '');
		if (isset(self::OCCURRENCE_STEP_DAYS[$frequency]) === true) {
			return $this->expandByOccurrence(schedule: $schedule, stepDays: self::OCCURRENCE_STEP_DAYS[$frequency]);
		}

		return match ($frequency) {
			'MONTHLY' => $this->expandMonthly(schedule: $schedule),
			'QUARTERLY' => $this->expandQuarterly(schedule: $schedule),
			'ANNUALLY' => $this->expandAnnually(schedule: $schedule, monthOfYear: (int)($recurring['monthOfYear'] ?? 0)),
			default => $this->zeroMonths(),
		};

	}//end monthlyCents()

	/**
	 * The indexation multiplier for the schedule's fiscal year.
	 *
	 * `FIXED`: always `1.0`. `CPI_PAST_YEAR` (rate present, the only case
	 * reaching this method — the null-rate case short-circuits in
	 * {@see expand()}): compounds once per calendar year relative to
	 * `validFrom`'s own year (`design.md` §6e).
	 *
	 * @param array<string,mixed> $recurring `CashflowRecurring`-shaped array.
	 * @param KnownCostSchedule   $schedule  The schedule (window and fiscal year).
	 *
	 * @return float The multiplier to apply to `standardAmount`.
	 */
	private function indexationFactor(array $recurring, KnownCostSchedule $schedule): float {
		$cpiRatePercent = ($recurring['cpiRatePercent'] ?? null);
		if ((string)($recurring['indexationRule'] ?? 'FIXED') !== 'CPI_PAST_YEAR' || $cpiRatePercent === null) {
			return 1.0;
		}

		$yearsElapsed = max(0, ($schedule->fiscalYear - (int)$schedule->validFrom->format('Y')));

		return $this->compounded(cpiRatePercent: $cpiRatePercent, yearsElapsed: $yearsElapsed);

	}//end indexationFactor()

	/**
	 * Compound an annual rate over whole years.
	 *
	 * @param float|integer $cpiRatePercent The operator-supplied annual rate.
	 * @param integer       $yearsElapsed   Whole calendar years since validFrom.
	 *
	 * @return float
	 */
	private function compounded(float|int $cpiRatePercent, int $yearsElapsed): float {
		return ((1.0 + ((float)$cpiRatePercent / 100.0)) ** $yearsElapsed);

	}//end compounded()

	/**
	 * `MONTHLY`: `standardAmount` books once per in-scope month, unchanged.
	 *
	 * @param KnownCostSchedule $schedule The resolved schedule.
	 *
	 * @return array<int|string,int> `"01".."12" => cents`.
	 */
	private function expandMonthly(KnownCostSchedule $schedule): array {
		$months = $this->zeroMonths();
		foreach ($this->inScopeMonths(schedule: $schedule) as $monthNumber) {
			$months[$this->monthKey(monthNumber: $monthNumber)] = $this->toCents(euros: $schedule->perOccurrence);
		}

		return $months;

	}//end expandMonthly()

	/**
	 * `QUARTERLY`: `standardAmount` is spread evenly across the 3 months of
	 * each quarter that are in scope — `standardAmount ÷ 3` per in-scope
	 * month (`design.md` §6b/§6d).
	 *
	 * @param KnownCostSchedule $schedule The resolved schedule.
	 *
	 * @return array<int|string,int> `"01".."12" => cents`.
	 */
	private function expandQuarterly(KnownCostSchedule $schedule): array {
		$months = $this->zeroMonths();
		$perMonth = ($schedule->perOccurrence / 3.0);
		foreach ($this->inScopeMonths(schedule: $schedule) as $monthNumber) {
			$months[$this->monthKey(monthNumber: $monthNumber)] = $this->toCents(euros: $perMonth);
		}

		return $months;

	}//end expandQuarterly()

	/**
	 * `ANNUALLY`: `standardAmount` books whole in `monthOfYear`, when that
	 * month is in scope.
	 *
	 * @param KnownCostSchedule $schedule    The resolved schedule.
	 * @param integer           $monthOfYear The anchor month, 1-12.
	 *
	 * @return array<int|string,int> `"01".."12" => cents`.
	 */
	private function expandAnnually(KnownCostSchedule $schedule, int $monthOfYear): array {
		$months = $this->zeroMonths();
		if (in_array($monthOfYear, $this->inScopeMonths(schedule: $schedule), true) === false) {
			return $months;
		}

		$months[$this->monthKey(monthNumber: $monthOfYear)] = $this->toCents(euros: $schedule->perOccurrence);

		return $months;

	}//end expandAnnually()

	/**
	 * `WEEKLY`/`FORTNIGHTLY` (REQ-BKC-010): enumerate the row's actual
	 * occurrence dates — first occurrence `validFrom`, stepping by
	 * `$stepDays`, bounded by `validTo` when set — and book
	 * `standardAmount × <occurrences in that month>` per in-scope month.
	 * NEVER an averaged 52/12 or 26/12 factor. The indexation factor is
	 * applied per occurrence, before the monthly sum (`design.md` §6d point 3).
	 *
	 * @param KnownCostSchedule $schedule The resolved schedule.
	 * @param integer           $stepDays 7 for WEEKLY, 14 for FORTNIGHTLY.
	 *
	 * @return array<int|string,int> `"01".."12" => cents`.
	 */
	private function expandByOccurrence(KnownCostSchedule $schedule, int $stepDays): array {
		$months = $this->zeroMonths();
		foreach ($this->occurrenceCountsByMonth(schedule: $schedule, stepDays: $stepDays) as $monthNumber => $count) {
			if ($count <= 0) {
				continue;
			}

			$months[$this->monthKey(monthNumber: $monthNumber)] = $this->toCents(euros: ($schedule->perOccurrence * $count));
		}

		return $months;

	}//end expandByOccurrence()

	/**
	 * Count how many exact occurrence dates (starting at `validFrom`,
	 * stepped by `$stepDays`, bounded by `validTo` when set) fall inside
	 * each calendar month of the fiscal year.
	 *
	 * @param KnownCostSchedule $schedule The resolved schedule.
	 * @param integer           $stepDays The step, in days, between occurrences.
	 *
	 * @return array<int,int> Calendar month (1-12) => occurrence count.
	 */
	private function occurrenceCountsByMonth(KnownCostSchedule $schedule, int $stepDays): array {
		$counts = array_fill_keys(range(1, 12), 0);
		$yearStart = new DateTimeImmutable($schedule->fiscalYear . '-01-01');
		$yearEnd = new DateTimeImmutable($schedule->fiscalYear . '-12-31');
		$current = $schedule->validFrom;
		while ($current <= $yearEnd && ($schedule->validTo === null || $current <= $schedule->validTo)) {
			if ($current >= $yearStart) {
				$counts[(int)$current->format('n')]++;
			}

			$current = $current->modify('+' . $stepDays . ' days');
		}

		return $counts;

	}//end occurrenceCountsByMonth()

	/**
	 * The calendar months (1-12) of the fiscal year that fall inside
	 * `[validFrom, validTo]` (REQ-BKC-006). Compared by `(year, month)`
	 * pairs, not by day, since this class only needs month granularity.
	 *
	 * @param KnownCostSchedule $schedule The resolved schedule.
	 *
	 * @return list<int> The in-scope calendar months, ascending.
	 */
	private function inScopeMonths(KnownCostSchedule $schedule): array {
		$validFromKey = $this->monthIndex(date: $schedule->validFrom);
		$validToKey = PHP_INT_MAX;
		if ($schedule->validTo !== null) {
			$validToKey = $this->monthIndex(date: $schedule->validTo);
		}

		$months = [];
		foreach (range(1, 12) as $month) {
			$monthKey = (($schedule->fiscalYear * 12) + $month);
			if ($monthKey >= $validFromKey && $monthKey <= $validToKey) {
				$months[] = $month;
			}
		}

		return $months;

	}//end inScopeMonths()

	/**
	 * A date's `(year × 12) + month` index, for month-granular comparison.
	 *
	 * @param DateTimeImmutable $date The date.
	 *
	 * @return integer
	 */
	private function monthIndex(DateTimeImmutable $date): int {
		return (((int)$date->format('Y') * 12) + (int)$date->format('n'));

	}//end monthIndex()

	/**
	 * Convert a EUR amount to integer cents, rounded once.
	 *
	 * @param float $euros The amount in EUR.
	 *
	 * @return integer The amount in integer cents.
	 */
	private function toCents(float $euros): int {
		return Cents::fromAmount(amount: $euros);

	}//end toCents()

	/**
	 * An all-zero 12-month cents array.
	 *
	 * Keyed by `int|string`, not `string`: PHP coerces a canonical numeric
	 * string array key to an integer, so `array_fill_keys(self::MONTH_KEYS, 0)`
	 * yields STRING keys for `"01".."09"` (the leading zero makes them
	 * non-canonical) and INT keys for `10`, `11`, `12`. One array, two key
	 * types. Lookups by `"10"` still work — the lookup coerces the same way —
	 * but a consumer that tests `is_string($key)` will be wrong for a quarter
	 * of the year.
	 *
	 * @return array<int|string,int> `"01".."12" => 0`.
	 */
	private function zeroMonths(): array {
		return array_fill_keys(self::MONTH_KEYS, 0);

	}//end zeroMonths()

	/**
	 * Resolve the `monthNN` key for a 1-12 calendar month.
	 *
	 * @param integer $monthNumber The calendar month, 1-12.
	 *
	 * @return string The zero-padded key (`"01"`.."12"`); `"01"` for any out-of-range input.
	 */
	private function monthKey(int $monthNumber): string {
		$index = ($monthNumber - 1);
		if ($index < 0 || $index > 11) {
			return self::MONTH_KEYS[0];
		}

		return self::MONTH_KEYS[$index];

	}//end monthKey()

	/**
	 * Parse an ISO date string into an immutable date, or null on failure.
	 *
	 * @param string $value The date string.
	 *
	 * @return DateTimeImmutable|null The parsed date, or null when unparseable/empty.
	 */
	private function parseDate(string $value): ?DateTimeImmutable {
		if ($value === '') {
			return null;
		}

		try {
			return new DateTimeImmutable($value);
		} catch (\Throwable) {
			return null;
		}

	}//end parseDate()
}//end class
