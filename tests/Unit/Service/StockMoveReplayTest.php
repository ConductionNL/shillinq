<?php

/**
 * StockMoveReplay Unit Tests
 *
 * @category Tests
 * @package  OCA\Shillinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://shillinq.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\Shillinq\Service\StockMoveReplay;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Replays stock moves into lots and ages them.
 */
#[CoversClass(\OCA\Shillinq\Service\StockMoveReplay::class)]
#[UsesClass(\OCA\Shillinq\Support\Cents::class)]
final class StockMoveReplayTest extends TestCase {

	/**
	 * An issue takes from the oldest lot first and stops once covered,
	 * leaving the later lots whole.
	 *
	 * @return void
	 */
	public function testAFifoIssueStopsOnceCovered(): void {
		$moves = [
			['movementType' => 'receipt', 'quantity' => 5, 'unitCost' => 10, 'postedAt' => '2026-01-01'],
			['movementType' => 'receipt', 'quantity' => 5, 'unitCost' => 12, 'postedAt' => '2026-01-02'],
			['movementType' => 'receipt', 'quantity' => 5, 'unitCost' => 14, 'postedAt' => '2026-01-03'],
			['movementType' => 'issue', 'quantity' => 5, 'draftedAt' => '2026-01-04'],
		];

		$state = (new StockMoveReplay())->replay(moves: $moves, method: 'fifo');

		self::assertSame(10.0, $state['quantity']);
		self::assertSame(13000, $state['totalValueCents']);
		self::assertSame([12.0, 14.0], array_column($state['lots'], 'unitCost'));
	}//end testAFifoIssueStopsOnceCovered()

	/**
	 * A move without a positive quantity leaves the moving average alone.
	 *
	 * @return void
	 */
	public function testAnEmptyMoveLeavesTheAverageAlone(): void {
		$moves = [
			['movementType' => 'receipt', 'quantity' => 4, 'unitCost' => 10, 'postedAt' => '2026-01-01'],
			['movementType' => 'receipt', 'quantity' => 0, 'unitCost' => 99, 'postedAt' => '2026-01-02'],
		];

		$state = (new StockMoveReplay())->replay(moves: $moves, method: 'average');

		self::assertSame(['quantity' => 4.0, 'totalValueCents' => 4000, 'lots' => []], $state);
	}//end testAnEmptyMoveLeavesTheAverageAlone()

	/**
	 * Lots are aged into 0-30, 31-60, 61-90 and 90+ days before the cut-off.
	 *
	 * @return void
	 */
	public function testLotsAreAgedIntoBuckets(): void {
		$lots = [
			['quantity' => 1, 'unitCost' => 1, 'postedAt' => '2026-03-20'],
			['quantity' => 1, 'unitCost' => 2, 'postedAt' => '2026-02-15'],
			['quantity' => 1, 'unitCost' => 3, 'postedAt' => '2026-01-15'],
			['quantity' => 1, 'unitCost' => 4, 'postedAt' => '2025-11-01'],
		];

		$buckets = (new StockMoveReplay())->ageBuckets(lots: $lots, cutoff: '2026-03-31');

		self::assertSame(['0-30' => 1.0, '31-60' => 2.0, '61-90' => 3.0, '90+' => 4.0], $buckets);
	}//end testLotsAreAgedIntoBuckets()
}//end class
