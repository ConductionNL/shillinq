<?php

/**
 * FxPositionMarkTest — the revaluation of one currency position at a closing rate.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service\Treasury
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bookkeeping-multi-currency/spec.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service\Treasury;

use OCA\Shillinq\Service\Treasury\FxPositionMark;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Service\Treasury\FxPositionMark.
 */
final class FxPositionMarkTest extends TestCase {

	public function testTheNewFairValueIsTheNetPositionAtTheClosingRate(): void {
		$mark = new FxPositionMark(['position' => 1000.0, 'fairValue' => 900.0, 'spotRate' => 0.9], 0.95, 'ecb');

		$this->assertSame(1000.0, $mark->netPosition());
		$this->assertEqualsWithDelta(950.0, $mark->newFairValue(), 0.0001);
	}

	public function testTheDeltaIsTheChangeFromThePriorFairValue(): void {
		$mark = new FxPositionMark(['position' => 1000.0, 'fairValue' => 900.0, 'spotRate' => 0.9], 0.95, 'ecb');

		$this->assertEqualsWithDelta(50.0, $mark->delta(), 0.0001);
		$this->assertSame(5000, $mark->deltaCents());
	}

	public function testAFallInValueIsANegativeDeltaRoundedToCents(): void {
		$mark = new FxPositionMark(['position' => 333.33, 'fairValue' => 400.0, 'spotRate' => 1.2], 1.0, 'ecb');

		$this->assertSame(-6667, $mark->deltaCents());
	}

	public function testAPositionWithoutAPriorSpotRateHasNone(): void {
		$this->assertNull((new FxPositionMark(['position' => 10.0], 1.1, 'ecb'))->priorSpotRate());
		$this->assertSame(0.9, (new FxPositionMark(['spotRate' => '0.9'], 1.1, 'ecb'))->priorSpotRate());
	}

	public function testTheUnrealisedResultGrowsByTheDeltaWhenThereIsAPriorSpotRate(): void {
		$mark = new FxPositionMark(['position' => 1000.0, 'fairValue' => 900.0, 'spotRate' => 0.9, 'unrealisedPL' => 20.0], 0.95, 'ecb');

		$this->assertEqualsWithDelta(70.0, $mark->newUnrealisedPL(), 0.0001);
	}

	public function testTheUnrealisedResultIsKeptWhenThePositionWasNeverMarked(): void {
		$mark = new FxPositionMark(['position' => 1000.0, 'fairValue' => 0.0, 'unrealisedPL' => 20.0], 0.95, 'ecb');

		$this->assertSame(20.0, $mark->newUnrealisedPL());
	}

	public function testAnEmptyPositionIsWorthNothing(): void {
		$mark = new FxPositionMark([], 1.5, 'manual');

		$this->assertSame(0.0, $mark->netPosition());
		$this->assertSame(0.0, $mark->newFairValue());
		$this->assertSame(0, $mark->deltaCents());
		$this->assertSame('manual', $mark->rateSource);
	}
}
