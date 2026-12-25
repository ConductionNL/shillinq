<?php

/**
 * ChartTrendBasisTest — the chart trend basis keeps its actuals, growth and base value.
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

use OCA\Shillinq\Service\ChartTrendBasis;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Service\ChartTrendBasis.
 */
#[CoversClass(ChartTrendBasis::class)]
final class ChartTrendBasisTest extends TestCase {

	/**
	 * Actuals, last month, growth and base value passed in are kept as given.
	 *
	 * @return void
	 */
	public function testConstructedValuesAreKept(): void {
		$basis = new ChartTrendBasis(
			actualMetricByMonth: ['2026-01' => 100],
			actualDisplayByMonth: ['2026-01' => '100'],
			lastActualMonth: '2026-01',
			growth: ['rate' => 0.05],
			baseValue: 100.5
		);

		self::assertSame(expected: ['2026-01' => 100], actual: $basis->actualMetricByMonth);
		self::assertSame(expected: ['2026-01' => '100'], actual: $basis->actualDisplayByMonth);
		self::assertSame(expected: '2026-01', actual: $basis->lastActualMonth);
		self::assertSame(expected: ['rate' => 0.05], actual: $basis->growth);
		self::assertSame(expected: 100.5, actual: $basis->baseValue);
	}//end testConstructedValuesAreKept()

	/**
	 * Without actuals the last month, growth and base value are null.
	 *
	 * @return void
	 */
	public function testOptionalPartsMayBeNull(): void {
		$basis = new ChartTrendBasis(
			actualMetricByMonth: [],
			actualDisplayByMonth: [],
			lastActualMonth: null,
			growth: null,
			baseValue: null
		);

		self::assertNull(actual: $basis->lastActualMonth);
		self::assertNull(actual: $basis->growth);
		self::assertNull(actual: $basis->baseValue);
	}//end testOptionalPartsMayBeNull()
}//end class
