<?php

/**
 * Unit tests for FifoIssueAllocation: an outbound issue consumes the oldest lots first.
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
 * @spec openspec/specs/inventory-valuation-fifo-avg/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\Shillinq\Service\FifoIssueAllocation;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The cost of goods sold is taken from the oldest lots, and what is left stays a lot.
 */
#[CoversClass(FifoIssueAllocation::class)]
#[UsesClass(\OCA\Shillinq\Support\Cents::class)]
class FifoIssueAllocationTest extends TestCase {

	/**
	 * Two lots in posting order: 10 at 2.00 and 10 at 3.00.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function lots(): array {
		return [
			['quantity' => 10, 'unitCost' => 2.0, 'postedAt' => '2026-01-01'],
			['quantity' => 10, 'unitCost' => 3.0, 'postedAt' => '2026-02-01'],
		];
	}//end lots()

	/**
	 * An issue inside the oldest lot costs that lot's price and leaves the rest of it.
	 *
	 * @return void
	 */
	public function testIssueInsideFirstLot(): void {
		$allocation = new FifoIssueAllocation(outboundQty: 4.0);
		$allocation->allocate($this->lots());

		$this->assertSame(800, $allocation->cogsCents);
		$this->assertSame([['lotCost' => 2.0, 'quantity' => 4.0]], $allocation->cogsBasis);
		$this->assertCount(2, $allocation->residualLots);
		$this->assertEquals(6.0, $allocation->residualLots[0]['quantity']);
		$this->assertSame(2.0, $allocation->residualLots[0]['unitCost']);
		$this->assertSame('2026-01-01', $allocation->residualLots[0]['postedAt']);
		$this->assertSame('2026-02-01', $allocation->residualLots[1]['postedAt']);
		$this->assertFalse($allocation->isShort());
	}//end testIssueInsideFirstLot()

	/**
	 * An issue spanning two lots takes the first one whole, then part of the second.
	 *
	 * @return void
	 */
	public function testIssueSpansTwoLots(): void {
		$allocation = new FifoIssueAllocation(outboundQty: 15.0);
		$allocation->allocate($this->lots());

		$this->assertSame(2000 + 1500, $allocation->cogsCents);
		$this->assertCount(2, $allocation->cogsBasis);
		$this->assertEquals(10.0, $allocation->cogsBasis[0]['quantity']);
		$this->assertEquals(5.0, $allocation->cogsBasis[1]['quantity']);
		$this->assertSame(3.0, $allocation->cogsBasis[1]['lotCost']);
		$this->assertCount(1, $allocation->residualLots);
		$this->assertEquals(5.0, $allocation->residualLots[0]['quantity']);
		$this->assertSame(3.0, $allocation->residualLots[0]['unitCost']);
	}//end testIssueSpansTwoLots()

	/**
	 * An issue that exactly empties a lot leaves no residue for it.
	 *
	 * @return void
	 */
	public function testExactLotLeavesNoResidue(): void {
		$allocation = new FifoIssueAllocation(outboundQty: 10.0);
		$allocation->allocate($this->lots());

		$this->assertSame(2000, $allocation->cogsCents);
		$this->assertCount(1, $allocation->residualLots);
		$this->assertSame('2026-02-01', $allocation->residualLots[0]['postedAt']);
	}//end testExactLotLeavesNoResidue()

	/**
	 * Asking for more than the lots hold consumes everything and reports the shortfall.
	 *
	 * @return void
	 */
	public function testShortIssueConsumesAllAndIsShort(): void {
		$allocation = new FifoIssueAllocation(outboundQty: 25.0);
		$allocation->allocate($this->lots());

		$this->assertSame(2000 + 3000, $allocation->cogsCents);
		$this->assertSame([], $allocation->residualLots);
		$this->assertEquals(20.0, $allocation->totalAvailable);
		$this->assertTrue($allocation->isShort());
	}//end testShortIssueConsumesAllAndIsShort()

	/**
	 * Quantities written as strings (as stored) are read as numbers.
	 *
	 * @return void
	 */
	public function testStringQuantitiesAreNumeric(): void {
		$allocation = new FifoIssueAllocation(outboundQty: 1.5);
		$allocation->allocate([['quantity' => '2', 'unitCost' => '4.00', 'postedAt' => '2026-03-01']]);

		$this->assertSame(600, $allocation->cogsCents);
		$this->assertEquals(0.5, $allocation->residualLots[0]['quantity']);
	}//end testStringQuantitiesAreNumeric()
}//end class
