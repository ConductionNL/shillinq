<?php

/**
 * CashflowReportTest — the horizon and weeks are kept; optional parts start empty.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\Shillinq\Service\CashflowReport;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Service\CashflowReport.
 */
#[CoversClass(CashflowReport::class)]
final class CashflowReportTest extends TestCase {

	/**
	 * A new report keeps its horizon and weeks, with no scenario and empty breakdowns.
	 *
	 * @return void
	 */
	public function testKeepsHorizonAndWeeksWithEmptyExtras(): void {
		$report = new CashflowReport(horizon: ['weeks' => 13], weeks: [['week' => 1]]);

		self::assertSame(expected: ['weeks' => 13], actual: $report->horizon);
		self::assertSame(expected: [['week' => 1]], actual: $report->weeks);
		self::assertNull(actual: $report->scenario);
		self::assertSame(expected: [], actual: $report->topCustomers);
		self::assertSame(expected: [], actual: $report->recurringBreakdown);
	}//end testKeepsHorizonAndWeeksWithEmptyExtras()
}//end class
