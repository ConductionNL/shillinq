<?php

/**
 * Billing Model Engine
 *
 * Pure billing-model calculator (Task 12, issue #111). Given resolved inputs
 * (rate snapshots, expense cents, retainer config) returns the array of
 * BillableInvoiceLine drafts for each of the five supported models —
 * t_and_m, fixed_fee, milestone, retainer, mixed.
 *
 * All arithmetic is integer-cent. No persistence; the caller owns saveObject.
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
 * @spec openspec/specs/invoice-from-time-and-expense/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service;

/**
 * Pure billing-model logic: takes prepared inputs, returns line-item drafts.
 *
 * @SuppressWarnings(PHPMD.ElseExpression) Pre-existing style debt (issue
 *     #506): early-return refactor deferred pending full behavioral
 *     verification of each branch.
 */
class BillingModelEngine {
	public const DEFAULT_VAT_RATE = 21.0;

	/**
	 * VAT treatment of a recharged cost billed as part of the main supply.
	 *
	 * @var string
	 */
	public const VAT_MAIN_SUPPLY = 'main-supply';

	/**
	 * VAT treatment of a cost paid in the client's name, outside the VAT base.
	 *
	 * @var string
	 */
	public const VAT_DISBURSEMENT = 'disbursement';

	/**
	 * The mention a disbursement line carries on the invoice.
	 *
	 * @var string
	 */
	public const DISBURSEMENT_MENTION = 'Verschotten, buiten de btw-grondslag';

	/**
	 * T&M calculation: hours × rate + expenses, grouped by (rate, resourceType).
	 *
	 * @param array<int,array<string,mixed>> $timeEntries Resolved time entries (timeEntryId, resourceType, hours, rateCents, rateApplied, vatRate).
	 * @param array<int,array<string,mixed>> $expenses Expense lines (expenseId, description, costAmountCents, vatRate).
	 * @param float $markupPercent Markup percentage.
	 *
	 * @return array<int,array<string,mixed>>
	 *
	 * @spec openspec/specs/invoice-from-time-and-expense/spec.md#requirement-billing-model-logic-tm-fixed-fee-milestone-retainer-mixed
	 */
	public function calculateTAndM(array $timeEntries, array $expenses, float $markupPercent = 0.0): array {
		$lines = [];
		foreach ($this->groupTimeEntries(timeEntries: $timeEntries) as $group) {
			$lines[] = ['lineNumber' => (count($lines) + 1)] + $this->timeGroupLine(group: $group, markupPercent: $markupPercent);
		}

		return $this->withExpenses(lines: $lines, expenses: $expenses);
	}//end calculateTAndM()

	/**
	 * Group time entries by (resourceType, rate), summing hours and keeping ids.
	 *
	 * @param array<int,array<string,mixed>> $timeEntries Resolved time entries.
	 *
	 * @return array<string,array<string,mixed>> Groups in first-seen order.
	 */
	private function groupTimeEntries(array $timeEntries): array {
		$grouped = [];
		foreach ($timeEntries as $entry) {
			$key = $entry['resourceType'] . '|' . $entry['rateCents'];
			if (isset($grouped[$key]) === false) {
				$grouped[$key] = [
					'resourceType' => $entry['resourceType'],
					'rateCents' => (int)$entry['rateCents'],
					'rateApplied' => $entry['rateApplied'] ?? null,
					'hours' => 0.0,
					'vatRate' => (float)($entry['vatRate'] ?? self::DEFAULT_VAT_RATE),
					'sourceIds' => [],
				];
			}

			$grouped[$key]['hours'] += (float)$entry['hours'];
			$grouped[$key]['sourceIds'][] = (string)$entry['timeEntryId'];
		}//end foreach

		return $grouped;

	}//end groupTimeEntries()

	/**
	 * The line draft for one time-entry group, before its line number.
	 *
	 * @param array<string,mixed> $group The grouped time entries.
	 * @param float $markupPercent Markup percentage.
	 *
	 * @return array<string,mixed> The line draft without `lineNumber`.
	 */
	private function timeGroupLine(array $group, float $markupPercent): array {
		return [
			'sourceType' => 'time_entry',
			// `sourceIds` is a non-empty list of strings here, so offset 0
			// always exists — the `?? null` this replaces was unreachable.
			'sourceId' => $group['sourceIds'][0],
			'description' => sprintf(
				'%s — %s hours @ €%.2f/hr',
				ucwords(str_replace('_', ' ', $group['resourceType'])),
				$this->formatHours(hours: $group['hours']),
				($group['rateCents'] / 100)
			),
			'billableUnits' => $group['hours'],
			'rateApplied' => $group['rateApplied'],
			'markup' => $markupPercent,
			'costAmountCents' => $this->applyMarkup(
				amountCents: (int)round(($group['hours'] * $group['rateCents'])),
				markupPercent: $markupPercent
			),
			'vatRate' => $group['vatRate'],
			'modelSpecificFields' => ['sourceIds' => $group['sourceIds']],
		];

	}//end timeGroupLine()

	/**
	 * Fixed-fee: flat amount + expenses, time entries shown in audit only.
	 *
	 * @param int $flatFeeCents Flat fee in cents.
	 * @param string $description Customer-facing line description.
	 * @param array<int,array<string,mixed>> $expenses Expense lines.
	 * @param int $timeHourCount Informational hour count (for lineItemsByModel).
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public function calculateFixedFee(int $flatFeeCents, string $description, array $expenses = [], int $timeHourCount = 0): array {
		$lines = [
			[
				'lineNumber' => 1,
				'sourceType' => 'fixed_fee',
				'sourceId' => null,
				'description' => $description,
				'billableUnits' => 1.0,
				'rateApplied' => null,
				'markup' => 0.0,
				'costAmountCents' => $flatFeeCents,
				'vatRate' => self::DEFAULT_VAT_RATE,
				'modelSpecificFields' => ['informationalHourCount' => $timeHourCount],
			],
		];

		$line = 2;
		foreach ($expenses as $exp) {
			$lines[] = $this->expenseLine(expense: $exp, lineNumber: ($line++));
		}

		return $lines;
	}//end calculateFixedFee()

	/**
	 * Milestone: milestoneAmount + expenses; time entries informational.
	 *
	 * @param array<string,mixed> $milestone Milestone (milestoneId, milestoneName, milestoneCompletedAt, milestoneBudgetCents).
	 * @param array<int,array<string,mixed>> $expenses Expense lines.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public function calculateMilestone(array $milestone, array $expenses = []): array {
		$lines = [
			[
				'lineNumber' => 1,
				'sourceType' => 'fixed_fee',
				'sourceId' => (string)$milestone['milestoneId'],
				'description' => (string)$milestone['milestoneName'],
				'billableUnits' => 1.0,
				'rateApplied' => null,
				'markup' => 0.0,
				'costAmountCents' => (int)$milestone['milestoneBudgetCents'],
				'vatRate' => self::DEFAULT_VAT_RATE,
				'modelSpecificFields' => [
					'milestoneId' => (string)$milestone['milestoneId'],
					'milestoneCompletedAt' => (string)$milestone['milestoneCompletedAt'],
					'milestoneName' => (string)$milestone['milestoneName'],
					'milestoneBudget' => (int)$milestone['milestoneBudgetCents'],
				],
			],
		];

		$line = 2;
		foreach ($expenses as $exp) {
			$lines[] = $this->expenseLine(expense: $exp, lineNumber: ($line++));
		}

		return $lines;
	}//end calculateMilestone()

	/**
	 * Retainer: mandatory retainer charge + overage (if applicable) + expenses.
	 *
	 * @param array<string,mixed> $retainer Retainer config (monthlyAmountCents, overageHoursThreshold, etc.).
	 * @param string $retainerMonth ISO YYYY-MM.
	 * @param float $hoursLogged Total hours within retainer period.
	 * @param array<int,array<string,mixed>> $expenses Expense lines.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public function calculateRetainer(array $retainer, string $retainerMonth, float $hoursLogged, array $expenses = []): array {
		$period = new RetainerPeriod(month: $retainerMonth, hoursLogged: $hoursLogged);
		$lines = [$this->retainerChargeLine(retainer: $retainer, period: $period)];

		// Overage T&M if threshold breached.
		$overage = $this->overageLine(retainer: $retainer, period: $period);
		if ($overage !== null) {
			$lines[] = $overage;
		}

		return $this->withExpenses(lines: $lines, expenses: $expenses);
	}//end calculateRetainer()

	/**
	 * The mandatory monthly retainer charge, always line 1.
	 *
	 * @param array<string,mixed> $retainer Retainer config.
	 * @param RetainerPeriod $period The billed month.
	 *
	 * @return array<string,mixed> The charge line.
	 */
	private function retainerChargeLine(array $retainer, RetainerPeriod $period): array {
		return [
			'lineNumber' => 1,
			'sourceType' => 'retainer_charge',
			'sourceId' => null,
			'description' => sprintf('%s — %s', $retainer['label'], $period->month),
			'billableUnits' => 1.0,
			'rateApplied' => null,
			'markup' => 0.0,
			'costAmountCents' => (int)$retainer['monthlyAmountCents'],
			'vatRate' => self::DEFAULT_VAT_RATE,
			'modelSpecificFields' => ['retainerMonth' => $period->month],
		];

	}//end retainerChargeLine()

	/**
	 * The overage line (line 2) when hours exceed a configured threshold and rate.
	 *
	 * @param array<string,mixed> $retainer Retainer config.
	 * @param RetainerPeriod $period The billed month and hours.
	 *
	 * @return array<string,mixed>|null The overage line, or null when not breached.
	 */
	private function overageLine(array $retainer, RetainerPeriod $period): array|null {
		$threshold = $retainer['overageHoursThreshold'];
		$overageRate = $retainer['overageHourlyRateCents'];
		if ($threshold === null || $overageRate === null || $period->hoursLogged <= $threshold) {
			return null;
		}

		$overageHours = ($period->hoursLogged - $threshold);
		return [
			'lineNumber' => 2,
			'sourceType' => 'time_entry',
			'sourceId' => null,
			'description' => sprintf(
				'Overage — %s hours @ €%.2f/hr',
				$this->formatHours(hours: $overageHours),
				($overageRate / 100)
			),
			'billableUnits' => $overageHours,
			'rateApplied' => [
				'rateCents' => (int)$overageRate,
				'currency' => 'EUR',
				'rateCardVersion' => 'retainer-overage',
				'effectiveDate' => $retainer['effectiveDate'],
			],
			'markup' => 0.0,
			'costAmountCents' => (int)round($overageHours * $overageRate),
			'vatRate' => self::DEFAULT_VAT_RATE,
			'modelSpecificFields' => ['retainerMonth' => $period->month, 'overage' => true],
		];

	}//end overageLine()

	/**
	 * Mixed: retainer base + overage + optional setup fee + expenses.
	 *
	 * @param array<string,mixed> $retainer Retainer config (monthlyAmountCents, overageHoursThreshold, etc.).
	 * @param array{month: string, hours: float} $usage The retainer month (ISO YYYY-MM) and the total hours
	 *                                            logged within it.
	 * @param array{cents: int|null, description: string} $setupFee The one-time fixed fee (null or 0 for none)
	 *                                                              and its description.
	 * @param array<int,array<string,mixed>> $expenses Expense lines.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public function calculateMixed(
		array $retainer,
		array $usage,
		array $setupFee,
		array $expenses = [],
	): array {
		$setupFeeCents       = $setupFee['cents'];
		$setupFeeDescription = $setupFee['description'];

		$lines = $this->calculateRetainer(retainer: $retainer, retainerMonth: $usage['month'], hoursLogged: $usage['hours'], expenses: []);

		if ($setupFeeCents !== null && $setupFeeCents > 0) {
			$lines[] = [
				'lineNumber' => (count($lines) + 1),
				'sourceType' => 'fixed_fee',
				'sourceId' => null,
				'description' => $setupFeeDescription,
				'billableUnits' => 1.0,
				'rateApplied' => null,
				'markup' => 0.0,
				'costAmountCents' => $setupFeeCents,
				'vatRate' => self::DEFAULT_VAT_RATE,
				'modelSpecificFields' => ['oneTime' => true],
			];
		}

		$lines = $this->withExpenses(lines: $lines, expenses: $expenses);

		// Renumber sequentially.
		$n = 1;
		foreach ($lines as &$line) {
			$line['lineNumber'] = ($n++);
		}

		unset($line);

		return $lines;
	}//end calculateMixed()

	/**
	 * Usage: one line per rated MeterReading + expenses (REQ-UMB-003). The
	 * readings are pre-rated by UsageRatingCalculator so this method only
	 * formats them into the shared line-draft shape every other billing model
	 * emits — the same shape InvoiceGenerationService totals and persists, so
	 * usage billing reuses the entire existing invoice pipeline (no fork).
	 *
	 * @param array<int,array<string,mixed>> $ratedReadings Rated readings (readingId, resourceType,
	 *                                                      description, billableUnits, unitPriceCents,
	 *                                                      costAmountCents, vatRate, ratePlanId,
	 *                                                      periodStart, periodEnd, meterId).
	 * @param array<int,array<string,mixed>> $expenses Optional expense lines.
	 *
	 * @return array<int,array<string,mixed>>
	 *
	 * @spec openspec/specs/usage-metered-billing/spec.md
	 */
	public function calculateUsage(array $ratedReadings, array $expenses = []): array {
		$lines = [];
		foreach ($ratedReadings as $reading) {
			$lines[] = ['lineNumber' => (count($lines) + 1)] + $this->usageLine(reading: $reading);
		}

		return $this->withExpenses(lines: $lines, expenses: $expenses);
	}//end calculateUsage()

	/**
	 * The line draft for one rated reading, before its line number.
	 *
	 * @param array<string,mixed> $reading The rated MeterReading.
	 *
	 * @return array<string,mixed> The line draft without `lineNumber`.
	 */
	private function usageLine(array $reading): array {
		$unitPriceCents = null;
		if (isset($reading['unitPriceCents']) === true) {
			$unitPriceCents = (int)$reading['unitPriceCents'];
		}

		return [
			'sourceType' => 'usage',
			'sourceId' => ($reading['readingId'] ?? null),
			'description' => (string)($reading['description'] ?? 'Metered usage'),
			'billableUnits' => (float)($reading['billableUnits'] ?? 0.0),
			'rateApplied' => [
				'ratePlanId' => (string)($reading['ratePlanId'] ?? ''),
				'ratingMethod' => (string)($reading['ratingMethod'] ?? ''),
				'unitPriceCents' => $unitPriceCents,
			],
			'markup' => 0.0,
			'costAmountCents' => (int)($reading['costAmountCents'] ?? 0),
			'vatRate' => (float)($reading['vatRate'] ?? self::DEFAULT_VAT_RATE),
			'modelSpecificFields' => [
				'meterId' => (string)($reading['meterId'] ?? ''),
				'resourceType' => (string)($reading['resourceType'] ?? ''),
				'unit' => (string)($reading['unit'] ?? ''),
				'periodStart' => (string)($reading['periodStart'] ?? ''),
				'periodEnd' => (string)($reading['periodEnd'] ?? ''),
			],
		];

	}//end usageLine()

	/**
	 * Append one expense line per expense, numbered on from the existing lines.
	 *
	 * @param array<int,array<string,mixed>> $lines Sequentially numbered lines.
	 * @param array<int,array<string,mixed>> $expenses Expense lines.
	 *
	 * @return array<int,array<string,mixed>> The lines with the expenses appended.
	 */
	private function withExpenses(array $lines, array $expenses): array {
		$mainSupplyRate = self::mainSupplyRate(lines: $lines);
		foreach ($expenses as $exp) {
			$lines[] = $this->expenseLine(expense: $exp, lineNumber: (count($lines) + 1), mainSupplyRate: $mainSupplyRate);
		}

		return $lines;

	}//end withExpenses()

	/**
	 * The VAT rate of the invoice's main supply: the rate of its first
	 * non-expense line, else the default rate.
	 *
	 * @param array<int,array<string,mixed>> $lines The lines before the expenses.
	 *
	 * @return float
	 *
	 * @spec openspec/changes/archive/2026-11-25-sales-time-and-expense-billing/tasks.md#task-3.2
	 */
	private static function mainSupplyRate(array $lines): float {
		foreach ($lines as $line) {
			if (($line['sourceType'] ?? '') !== 'expense' && isset($line['vatRate']) === true) {
				return (float)$line['vatRate'];
			}
		}

		return self::DEFAULT_VAT_RATE;
	}//end mainSupplyRate()

	/**
	 * Build an expense line.
	 *
	 * A whole claim keeps its own VAT rate. A ticked pass-through item
	 * (`recharge` present) is billed at its cost plus the markup locked at
	 * submit, at the main supply's VAT rate, or outside the VAT base when it
	 * is marked a disbursement (REQ-STEB-003).
	 *
	 * @param array<string,mixed> $expense        Expense (expenseId, description, costAmountCents, vatRate, recharge?).
	 * @param int                 $lineNumber     Sequential line number.
	 * @param float               $mainSupplyRate The VAT rate of the invoice's main supply.
	 *
	 * @return array<string,mixed>
	 *
	 * @spec openspec/changes/archive/2026-11-25-sales-time-and-expense-billing/tasks.md#task-3.1
	 */
	private function expenseLine(array $expense, int $lineNumber, float $mainSupplyRate = self::DEFAULT_VAT_RATE): array {
		$line = [
			'lineNumber' => $lineNumber,
			'sourceType' => 'expense',
			'sourceId' => (string)$expense['expenseId'],
			'description' => (string)$expense['description'],
			'billableUnits' => 1.0,
			'rateApplied' => null,
			'markup' => 0.0,
			'costAmountCents' => (int)$expense['costAmountCents'],
			'vatRate' => (float)($expense['vatRate'] ?? self::DEFAULT_VAT_RATE),
			'modelSpecificFields' => null,
		];
		if (isset($expense['recharge']) === false || is_array($expense['recharge']) === false) {
			return $line;
		}

		return $this->rechargeLine(line: $line, recharge: $expense['recharge'], mainSupplyRate: $mainSupplyRate);

	}//end expenseLine()

	/**
	 * A recharged item's line: cost plus markup, the markup rate as a
	 * percentage, the VAT treatment and the `recharge` record.
	 *
	 * @param array<string,mixed> $line           The plain expense line.
	 * @param array<string,mixed> $recharge       Cost, markup and disbursement facts of the item.
	 * @param float               $mainSupplyRate The VAT rate of the invoice's main supply.
	 *
	 * @return array<string,mixed>
	 *
	 * @spec openspec/changes/archive/2026-11-25-sales-time-and-expense-billing/tasks.md#task-3.2
	 */
	private function rechargeLine(array $line, array $recharge, float $mainSupplyRate): array {
		$costCents   = (int)($recharge['costAmountCents'] ?? $line['costAmountCents']);
		$markupCents = (int)($recharge['markupAmountCents'] ?? 0);
		$markupRate  = null;
		if (isset($recharge['markupRate']) === true) {
			$markupRate = (float)$recharge['markupRate'];
		}

		$vatRate   = $mainSupplyRate;
		$treatment = self::VAT_MAIN_SUPPLY;
		$mention   = null;
		if (($recharge['disbursement'] ?? false) === true) {
			$vatRate   = 0.0;
			$treatment = self::VAT_DISBURSEMENT;
			$mention   = self::DISBURSEMENT_MENTION;
		}

		$line['costAmountCents'] = ($costCents + $markupCents);
		$line['markup']          = round((($markupRate ?? 0.0) * 100), 2);
		$line['vatRate']         = $vatRate;
		$line['recharge']        = [
			'schema' => (string)($recharge['schema'] ?? ''),
			'claimId' => (string)($recharge['claimId'] ?? ''),
			'costAmount' => round($costCents / 100, 2),
			'markupRuleId' => $recharge['markupRuleId'] ?? null,
			'markupRate' => $markupRate,
			'markupAmount' => round($markupCents / 100, 2),
			'vatTreatment' => $treatment,
			'vatMention' => $mention,
		];

		return $line;
	}//end rechargeLine()

	/**
	 * Apply a markup percentage to a cents amount with bankers' rounding.
	 *
	 * @param int $amountCents Pre-markup cents.
	 * @param float $markupPercent Percentage (e.g. 10 for +10%).
	 *
	 * @return int Cents after markup.
	 */
	private function applyMarkup(int $amountCents, float $markupPercent): int {
		if ($markupPercent <= 0.0) {
			return $amountCents;
		}

		$value = ($amountCents * (1.0 + ($markupPercent / 100.0)));
		return (int)round($value, 0, PHP_ROUND_HALF_EVEN);
	}//end applyMarkup()

	/**
	 * Format a float hours value with trailing-zero cleanup.
	 *
	 * @param float $hours Hours.
	 *
	 * @return string e.g. '40' or '7.5'.
	 */
	private function formatHours(float $hours): string {
		$formatted = rtrim(rtrim(number_format($hours, 2, '.', ''), '0'), '.');
		if ($formatted === '') {
			return '0';
		}

		return $formatted;
	}//end formatHours()
}//end class
