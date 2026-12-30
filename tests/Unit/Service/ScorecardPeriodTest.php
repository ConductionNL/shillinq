<?php

/**
 * Unit tests for ScorecardPeriod.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service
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

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\Shillinq\Service\ScorecardPeriod;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Window, prior period and first day of month and quarter codes.
 */
#[CoversClass(ScorecardPeriod::class)]
final class ScorecardPeriodTest extends TestCase {

	/**
	 * Period codes with their window and prior period.
	 *
	 * @return array<string,array{string,string,string,string}>
	 */
	public static function periods(): array {
		return [
			'january'   => ['2026-01', '2026-01-01', '2026-01-31', '2025-12'],
			'february'  => ['2028-02', '2028-02-01', '2028-02-29', '2028-01'],
			'december'  => ['2026-12', '2026-12-01', '2026-12-31', '2026-11'],
			'quarter 1' => ['2026-Q1', '2026-01-01', '2026-03-31', '2025-Q4'],
			'quarter 2' => ['2026-Q2', '2026-04-01', '2026-06-30', '2026-Q1'],
			'quarter 4' => ['2026-Q4', '2026-10-01', '2026-12-31', '2026-Q3'],
		];
	}//end periods()

	/**
	 * A month or quarter gives its window, its prior period and its first day.
	 *
	 * @param string $period The period code.
	 * @param string $from   Expected first day.
	 * @param string $to     Expected last day.
	 * @param string $prior  Expected prior period code.
	 *
	 * @return void
	 */
	#[DataProvider('periods')]
	public function testAPeriodGivesItsWindowAndPrior(string $period, string $from, string $to, string $prior): void {
		$code = new ScorecardPeriod(period: $period);

		$this->assertSame(['from' => $from, 'to' => $to], $code->window());
		$this->assertSame($prior, $code->prior());
		$this->assertSame($from, $code->firstDay()->format('Y-m-d'));
	}//end testAPeriodGivesItsWindowAndPrior()

	/**
	 * A malformed code has no prior period and no window.
	 *
	 * @return void
	 */
	public function testAMalformedCodeHasNoPriorAndNoWindow(): void {
		$code = new ScorecardPeriod(period: '2026-13');

		$this->assertSame('', $code->prior());
		$this->expectException(RuntimeException::class);
		$code->window();
	}//end testAMalformedCodeHasNoPriorAndNoWindow()
}//end class
