<?php

/**
 * Lease RoU Movements
 *
 * Pure-logic figures for the IFRS 16.53(h) movement lines of the lease
 * disclosure (REQ-LD-001): the right-of-use assets added in a fiscal period
 * (leases that commenced in it) and disposed of in it (leases terminated in
 * it, at their carrying amount on the termination date).
 *
 * @category Service
 * @package  OCA\Shillinq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bookkeeping-lease-disclosures/spec.md
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service;

use DateTimeImmutable;

/**
 * The RoU additions and disposals of one fiscal period.
 *
 * @spec openspec/specs/bookkeeping-lease-disclosures/spec.md
 */
class LeaseRouMovements {

	/**
	 * Constructor.
	 *
	 * @param LeaseAmortizationCalculator $calculator The IFRS 16 arithmetic.
	 */
	public function __construct(
		private readonly LeaseAmortizationCalculator $calculator,
	) {
	}//end __construct()

	/**
	 * The first and last day of a fiscal period label.
	 *
	 * Reads a calendar year ("2024") or a date range ("2024-01-01 to 2024-12-31").
	 *
	 * @param string $fiscalPeriod The period label.
	 *
	 * @return array{from: string, to: string}|null The bounds as Y-m-d, or null for any other label.
	 *
	 * @spec openspec/specs/bookkeeping-lease-disclosures/spec.md
	 */
	public function periodBounds(string $fiscalPeriod): ?array {
		$label = trim($fiscalPeriod);
		if (preg_match('/^(\d{4})$/', $label, $year) === 1) {
			return ['from' => $year[1] . '-01-01', 'to' => $year[1] . '-12-31'];
		}

		$range = '/^(\d{4}-\d{2}-\d{2})\s+to\s+(\d{4}-\d{2}-\d{2})$/';
		if (preg_match($range, $label, $dates) === 1) {
			return ['from' => $dates[1], 'to' => $dates[2]];
		}

		return null;
	}//end periodBounds()

	/**
	 * The RoU added and disposed of in a period.
	 *
	 * An addition is the opening RoU asset of a capitalised lease that commenced
	 * in the period, whatever its status now. A disposal is the carrying amount
	 * on the termination date of a capitalised lease with status `terminated`
	 * whose `terminationDate` (the scheduled `endDate` when none is recorded)
	 * falls in the period.
	 *
	 * @param array<int,array<string,mixed>> $leases       The LeaseContract arrays.
	 * @param string                         $fiscalPeriod The period label.
	 *
	 * @return array{additions: float, disposals: float} Both in the lease currency; 0.0 for an unreadable period.
	 *
	 * @spec openspec/specs/bookkeeping-lease-disclosures/spec.md
	 */
	public function forPeriod(array $leases, string $fiscalPeriod): array {
		$bounds = $this->periodBounds(fiscalPeriod: $fiscalPeriod);
		$additions = 0;
		$disposals = 0;
		if ($bounds === null) {
			return ['additions' => 0.0, 'disposals' => 0.0];
		}

		foreach ($leases as $lease) {
			if ((string)($lease['classification'] ?? '') !== 'IFRS16-capitalised') {
				continue;
			}

			$rows = $this->calculator->buildSchedule(lease: $lease);
			if ($rows === []) {
				continue;
			}

			$commenced = $this->day(value: ($lease['commencementDate'] ?? null));
			if ($commenced !== null && $this->within(day: $commenced, bounds: $bounds) === true) {
				$additions += $this->calculator->toCents(amount: $rows[0]['openingRouAsset']);
			}

			$terminated = $this->day(value: ($lease['terminationDate'] ?? ($lease['endDate'] ?? null)));
			if ((string)($lease['status'] ?? '') === 'terminated' && $terminated !== null && $this->within(day: $terminated, bounds: $bounds) === true) {
				$disposals += $this->carryingCents(lease: $lease, rows: $rows, terminated: $terminated);
			}
		}

		return [
			'additions' => $this->calculator->fromCents(cents: $additions),
			'disposals' => $this->calculator->fromCents(cents: $disposals),
		];
	}//end forPeriod()

	/**
	 * The RoU carrying amount of a lease on a date, in cents: the closing RoU of
	 * the last payment period that ended on or before it.
	 *
	 * @param array<string,mixed>            $lease      The LeaseContract array.
	 * @param array<int,array<string,mixed>> $rows       Its amortization schedule.
	 * @param DateTimeImmutable              $terminated The termination date.
	 *
	 * @return int Cents.
	 */
	private function carryingCents(array $lease, array $rows, DateTimeImmutable $terminated): int {
		$commenced = $this->day(value: ($lease['commencementDate'] ?? null));
		if ($commenced === null || $terminated <= $commenced) {
			return $this->calculator->toCents(amount: $rows[0]['openingRouAsset']);
		}

		$perYear = max(1, $this->calculator->periodsPerYear(paymentFrequency: (string)($lease['paymentFrequency'] ?? 'monthly')));
		$diff = $commenced->diff($terminated);
		$months = (($diff->y * 12) + $diff->m);
		$elapsed = min(count($rows), intdiv($months * $perYear, 12));
		if ($elapsed <= 0) {
			return $this->calculator->toCents(amount: $rows[0]['openingRouAsset']);
		}

		return $this->calculator->toCents(amount: $rows[($elapsed - 1)]['closingRouAsset']);
	}//end carryingCents()

	/**
	 * A Y-m-d value as a date.
	 *
	 * @param mixed $value The raw value.
	 *
	 * @return DateTimeImmutable|null The day, or null when it is not a date.
	 */
	private function day(mixed $value): ?DateTimeImmutable {
		$parsed = DateTimeImmutable::createFromFormat('!Y-m-d', substr((string)$value, 0, 10));

		if ($parsed === false) {
			return null;
		}

		return $parsed;
	}//end day()

	/**
	 * Whether a day lies in the bounds, both ends included.
	 *
	 * @param DateTimeImmutable                $day    The day.
	 * @param array{from: string, to: string} $bounds The period bounds.
	 *
	 * @return bool
	 */
	private function within(DateTimeImmutable $day, array $bounds): bool {
		$stamp = $day->format('Y-m-d');

		return $stamp >= $bounds['from'] && $stamp <= $bounds['to'];
	}//end within()
}//end class
