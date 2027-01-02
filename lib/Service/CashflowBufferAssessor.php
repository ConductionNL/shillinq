<?php

/**
 * Cashflow buffer assessor
 *
 * Gives a forecast week its buffer status from its closing balance and the
 * buffer policy's two thresholds, and the alert that goes with a status.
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
 * @spec openspec/specs/bookkeeping-cashflow-13wk/spec.md#requirement-req-cf-009
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service;

/**
 * Buffer status and alert of a forecast week.
 *
 * @spec openspec/specs/bookkeeping-cashflow-13wk/spec.md#requirement-req-cf-009
 */
final class CashflowBufferAssessor {

	public const CRISIS = 'CRISIS';

	public const PRE_ALERT = 'PRE_ALERT';

	public const ABOVE_BUFFER = 'ABOVE_BUFFER';

	/**
	 * The alert record of each status that has one.
	 *
	 * @var array<string, array{type: string, severity: string, suggestedActions: list<string>}>
	 */
	private const ALERTS = [
		'CRISIS'    => [
			'type'             => 'BUFFER_SHORTFALL',
			'severity'         => 'RED',
			'suggestedActions' => ['Chase open receivables', 'Postpone non-essential payments', 'Arrange a credit facility'],
		],
		'PRE_ALERT' => [
			'type'             => 'PRE_ALERT',
			'severity'         => 'YELLOW',
			'suggestedActions' => ['Review the planned outflows of the coming weeks'],
		],
	];

	/**
	 * The lower and upper threshold of a buffer: 50% and 150% of it.
	 *
	 * @param float $buffer The calculated buffer in EUR.
	 *
	 * @return array{alertOndergrens: float, alertVooralarm: float}
	 *
	 * @spec openspec/specs/bookkeeping-cashflow-13wk/spec.md#requirement-req-cf-009
	 */
	public function thresholds(float $buffer): array {
		return [
			'alertOndergrens' => round(($buffer * 0.5), 2),
			'alertVooralarm'  => round(($buffer * 1.5), 2),
		];

	}//end thresholds()

	/**
	 * The status of a week: below the lower threshold is a crisis, below the upper one a pre-alert.
	 *
	 * @param float                                           $balance The week's closing balance.
	 * @param array{alertOndergrens: float, alertVooralarm: float} $limits  The two thresholds.
	 *
	 * @return string One of the status constants.
	 *
	 * @spec openspec/specs/bookkeeping-cashflow-13wk/spec.md#requirement-req-cf-009
	 */
	public function status(float $balance, array $limits): string {
		if ($balance < $limits['alertOndergrens']) {
			return self::CRISIS;
		}

		if ($balance < $limits['alertVooralarm']) {
			return self::PRE_ALERT;
		}

		return self::ABOVE_BUFFER;

	}//end status()

	/**
	 * The alert record of a status, or null when the week is above the buffer.
	 *
	 * @param string $status The status of the week.
	 *
	 * @return array{type: string, severity: string, suggestedActions: list<string>}|null
	 *
	 * @spec openspec/specs/bookkeeping-cashflow-13wk/spec.md#requirement-req-cf-009
	 */
	public function alert(string $status): ?array {
		return self::ALERTS[$status] ?? null;

	}//end alert()

	/**
	 * Set the status of every week and collect its alert under `alerts`.
	 *
	 * @param list<array<string,mixed>> $weeks  The forecast weeks, each with `closingBalance`.
	 * @param float                     $buffer The calculated buffer in EUR.
	 *
	 * @return list<array<string,mixed>> The weeks with `bufferStatus` and `alerts`.
	 *
	 * @spec openspec/specs/bookkeeping-cashflow-13wk/spec.md#requirement-req-cf-009
	 */
	public function assess(array $weeks, float $buffer): array {
		$limits = $this->thresholds(buffer: $buffer);

		return array_map(
			fn (array $week): array => $this->assessWeek(week: $week, limits: $limits),
			$weeks
		);

	}//end assess()

	/**
	 * One week with its status and alerts.
	 *
	 * @param array<string,mixed>                                  $week   The week.
	 * @param array{alertOndergrens: float, alertVooralarm: float} $limits The two thresholds.
	 *
	 * @return array<string,mixed>
	 */
	private function assessWeek(array $week, array $limits): array {
		$status = $this->status(balance: (float)($week['closingBalance'] ?? 0.0), limits: $limits);
		$alert  = $this->alert(status: $status);

		$week['bufferStatus'] = $status;
		$week['alerts']       = array_values(array_filter([$alert]));

		return $week;

	}//end assessWeek()
}//end class
