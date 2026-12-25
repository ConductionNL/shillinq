<?php

/**
 * ChartSeriesRunTest — one chart-series run and its account envelopes.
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

use OCA\Shillinq\Service\ChartSeriesRun;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Service\ChartSeriesRun.
 */
#[CoversClass(ChartSeriesRun::class)]
final class ChartSeriesRunTest extends TestCase {

	/**
	 * The constructed values are kept and envelopes default to empty.
	 *
	 * @return void
	 */
	public function testKeepsValuesAndDefaultsEnvelopes(): void {
		$run = new ChartSeriesRun(
			months: ['2026-01'],
			vsActualsContext: ['a' => 1],
			projectionContext: ['p' => 2],
			annualBudgetIdsByYear: [2026 => 'ab-1']
		);

		self::assertSame(expected: ['2026-01'], actual: $run->months);
		self::assertSame(expected: ['a' => 1], actual: $run->vsActualsContext);
		self::assertSame(expected: ['p' => 2], actual: $run->projectionContext);
		self::assertSame(expected: [2026 => 'ab-1'], actual: $run->annualBudgetIdsByYear);
		self::assertSame(expected: [], actual: $run->envelopesByAccount);
	}//end testKeepsValuesAndDefaultsEnvelopes()

	/**
	 * Adding envelopes returns a new run with everything else kept.
	 *
	 * @return void
	 */
	public function testWithAccountEnvelopesReturnsACopy(): void {
		$run = new ChartSeriesRun(months: ['2026-01'], vsActualsContext: ['a' => 1], projectionContext: ['p' => 2], annualBudgetIdsByYear: [2026 => null]);
		$built = $run->withAccountEnvelopes(envelopesByAccount: ['4000' => ['total' => 5]]);

		self::assertNotSame(expected: $run, actual: $built);
		self::assertSame(expected: [], actual: $run->envelopesByAccount);
		self::assertSame(expected: ['4000' => ['total' => 5]], actual: $built->envelopesByAccount);
		self::assertSame(expected: ['2026-01'], actual: $built->months);
		self::assertSame(expected: ['a' => 1], actual: $built->vsActualsContext);
		self::assertSame(expected: ['p' => 2], actual: $built->projectionContext);
		self::assertSame(expected: [2026 => null], actual: $built->annualBudgetIdsByYear);
	}//end testWithAccountEnvelopesReturnsACopy()
}//end class
