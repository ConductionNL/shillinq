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
	 * @param float $balance        The week's closing balance.
	 * @param float $alertOndergrens The critical threshold.
	 * @param float $alertVooralarm  The pre-alert threshold.
	 *
	 * @return string One of the status constants.
	 *
	 * @spec openspec/specs/bookkeeping-cashflow-13wk/spec.md#requirement-req-cf-009
	 */
	public function status(float $balance, float $alertOndergrens, float $alertVooralarm): string {
		if ($balance < $alertOndergrens) {
			return self::CRISIS;
		}

		if ($balance < $alertVooralarm) {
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
		if ($status === self::CRISIS) {
			return [
				'type'             => 'BUFFER_SHORTFALL',
				'severity'         => 'RED',
				'suggestedActions' => ['Chase open receivables', 'Postpone non-essential payments', 'Arrange a credit facility'],
			];
		}

		if ($status === self::PRE_ALERT) {
			return [
				'type'             => 'PRE_ALERT',
				'severity'         => 'YELLOW',
				'suggestedActions' => ['Review the planned outflows of the coming weeks'],
			];
		}

		return null;

	}//end alert()

	/**
	 * Set the status of every week and collect its alert under `alerts`.
	 *
	 * @param list<array<string,mixed>> $weeks The forecast weeks, each with `closingBalance`.
	 * @param float                     $buffer The calculated buffer in EUR.
	 *
	 * @return list<array<string,mixed>> The weeks with `bufferStatus` and `alerts`.
	 *
	 * @spec openspec/specs/bookkeeping-cashflow-13wk/spec.md#requirement-req-cf-009
	 */
	public function assess(array $weeks, float $buffer): array {
		$limits = $this->thresholds(buffer: $buffer);
		$result = [];
		foreach ($weeks as $week) {
			$status = $this->status(
				balance: (float)($week['closingBalance'] ?? 0.0),
				alertOndergrens: $limits['alertOndergrens'],
				alertVooralarm: $limits['alertVooralarm']
			);
			$alert  = $this->alert(status: $status);

			$week['bufferStatus'] = $status;
			$week['alerts']       = [];
			if ($alert !== null) {
				$week['alerts'] = [$alert];
			}

			$result[]             = $week;
		}

		return $result;

	}//end assess()
}//end class
