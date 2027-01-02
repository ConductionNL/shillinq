<?php

/**
 * Quarterly VAT projection
 *
 * Puts the projected VAT liability of a quarter in the forecast week that holds
 * its due date: 30 April, 31 July, 31 October and 31 January.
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
 * @spec openspec/specs/bookkeeping-cashflow-13wk/spec.md#requirement-req-cf-007
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service;

use InvalidArgumentException;

/**
 * Where a quarter's VAT payment lands in the forecast.
 *
 * @spec openspec/specs/bookkeeping-cashflow-13wk/spec.md#requirement-req-cf-007
 */
final class QuarterlyVatProjection {

	/**
	 * The due date of a quarter's VAT return, as Y-m-d (no shift for weekends or holidays).
	 *
	 * @param int $year    The year of the quarter.
	 * @param int $quarter The quarter, 1 to 4.
	 *
	 * @return string
	 *
	 * @throws InvalidArgumentException When the quarter is not 1 to 4.
	 *
	 * @spec openspec/specs/bookkeeping-cashflow-13wk/spec.md#requirement-req-cf-007
	 */
	public function dueDate(int $year, int $quarter): string {
		return match ($quarter) {
			1 => sprintf('%d-04-30', $year),
			2 => sprintf('%d-07-31', $year),
			3 => sprintf('%d-10-31', $year),
			4 => sprintf('%d-01-31', ($year + 1)),
			default => throw new InvalidArgumentException('The quarter must be 1 to 4'),
		};

	}//end dueDate()

	/**
	 * Add each liability to the week that holds its due date.
	 *
	 * @param list<array<string,mixed>> $weeks       The forecast weeks, each with `weekStart` and `weekEnd` (Y-m-d).
	 * @param list<array{dueDate: string, amount: float}> $liabilities The VAT to pay, by due date.
	 *
	 * @return list<array<string,mixed>> The weeks with `outflows_vat_remittance` filled.
	 *
	 * @spec openspec/specs/bookkeeping-cashflow-13wk/spec.md#requirement-req-cf-007
	 */
	public function project(array $weeks, array $liabilities): array {
		$result = [];
		foreach ($weeks as $week) {
			$held = (float)($week['outflows_vat_remittance'] ?? 0.0);
			$week['outflows_vat_remittance'] = round(($held + $this->dueIn(week: $week, liabilities: $liabilities)), 2);
			$result[] = $week;
		}

		return $result;

	}//end project()

	/**
	 * The sum of the liabilities whose due date falls in the week.
	 *
	 * @param array<string,mixed> $week        The week.
	 * @param list<array{dueDate: string, amount: float}> $liabilities The VAT to pay.
	 *
	 * @return float
	 */
	private function dueIn(array $week, array $liabilities): float {
		$sum = 0.0;
		foreach ($liabilities as $liability) {
			if ($liability['dueDate'] >= (string)$week['weekStart'] && $liability['dueDate'] <= (string)$week['weekEnd']) {
				$sum += $liability['amount'];
			}
		}

		return $sum;

	}//end dueIn()
}//end class
