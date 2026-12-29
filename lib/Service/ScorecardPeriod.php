<?php

/**
 * Scorecard Period
 *
 * A vendor scorecard period code (`YYYY-MM` or `YYYY-QN`): its date window,
 * the period before it and its first day.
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
 * @spec openspec/changes/archive/2026-06-14-bookkeeping-purchase-order-3way-10-vendor-performance/tasks.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service;

use DateTimeImmutable;
use RuntimeException;

/**
 * Period arithmetic for vendor scorecards.
 *
 * @spec openspec/changes/archive/2026-06-14-bookkeeping-purchase-order-3way-10-vendor-performance/tasks.md
 */
final class ScorecardPeriod {

	/**
	 * A month code: `YYYY-MM`.
	 */
	private const MONTH = '/^(\d{4})-(0[1-9]|1[0-2])$/';

	/**
	 * A quarter code: `YYYY-QN`.
	 */
	private const QUARTER = '/^(\d{4})-Q([1-4])$/';

	/**
	 * Hold one period code.
	 *
	 * @param string $period Period code.
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookkeeping-purchase-order-3way-10-vendor-performance/tasks.md
	 */
	public function __construct(private readonly string $period) {
	}//end __construct()

	/**
	 * The period's date window.
	 *
	 * @return array{from:string,to:string} Both as `YYYY-MM-DD`.
	 *
	 * @throws RuntimeException When the period is malformed.
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookkeeping-purchase-order-3way-10-vendor-performance/tasks.md
	 */
	public function window(): array {
		if (preg_match(self::MONTH, $this->period, $matches) === 1) {
			$from = sprintf('%04d-%02d-01', (int)$matches[1], (int)$matches[2]);
			$to   = (new DateTimeImmutable($from))->modify('last day of this month')->format('Y-m-d');
			return ['from' => $from, 'to' => $to];
		}

		if (preg_match(self::QUARTER, $this->period, $matches) === 1) {
			$year     = (int)$matches[1];
			$startMo  = (((int)$matches[2] - 1) * 3) + 1;
			$from     = sprintf('%04d-%02d-01', $year, $startMo);
			$endStart = sprintf('%04d-%02d-01', $year, $startMo + 2);
			$to       = (new DateTimeImmutable($endStart))->modify('last day of this month')->format('Y-m-d');
			return ['from' => $from, 'to' => $to];
		}

		throw new RuntimeException('Invalid period: ' . $this->period);
	}//end window()

	/**
	 * The period code before this one.
	 *
	 * @return string Prior period code, or '' when the code is not a month or quarter.
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookkeeping-purchase-order-3way-10-vendor-performance/tasks.md
	 */
	public function prior(): string {
		if (preg_match(self::MONTH, $this->period, $matches) === 1) {
			$index = (((int)$matches[1] * 12) + (int)$matches[2]) - 2;
			return sprintf('%04d-%02d', intdiv($index, 12), ($index % 12) + 1);
		}

		if (preg_match(self::QUARTER, $this->period, $matches) === 1) {
			$index = (((int)$matches[1] * 4) + (int)$matches[2]) - 2;
			return sprintf('%04d-Q%d', intdiv($index, 4), ($index % 4) + 1);
		}

		return '';
	}//end prior()

	/**
	 * The first day of the period.
	 *
	 * @return DateTimeImmutable
	 *
	 * @throws RuntimeException When the period is malformed.
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookkeeping-purchase-order-3way-10-vendor-performance/tasks.md
	 */
	public function firstDay(): DateTimeImmutable {
		return new DateTimeImmutable($this->window()['from']);
	}//end firstDay()
}//end class
