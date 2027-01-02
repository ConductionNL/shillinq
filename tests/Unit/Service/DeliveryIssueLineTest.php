<?php

/**
 * Unit tests for DeliveryIssueLine.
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
 * @spec openspec/specs/inventory-sales-issue-cogs-trigger/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\Shillinq\Service\DeliveryIssueLine;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A delivery line reads its sku and quantity and says whether it ships anything.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
final class DeliveryIssueLineTest extends TestCase {

	/**
	 * The sku is trimmed, the quantity is a float and the working fields start empty.
	 *
	 * @return void
	 */
	public function testALineReadsItsSkuAndQuantity(): void {
		$line = new DeliveryIssueLine(index: 2, line: ['productReference' => '  SKU-7 ', 'quantityShipped' => '3']);

		$this->assertSame(expected: 2, actual: $line->index);
		$this->assertSame(expected: 'SKU-7', actual: $line->sku);
		$this->assertSame(expected: 3.0, actual: $line->quantity);
		$working = [$line->referenceUri, $line->stockRows, $line->verdict, $line->locationId, $line->draftedAt];
		$this->assertSame(expected: ['', [], [], '', ''], actual: $working);

	}//end testALineReadsItsSkuAndQuantity()

	/**
	 * An entry that is not an array has no row, no sku and no quantity.
	 *
	 * @return void
	 */
	public function testAnEntryThatIsNotAnArrayHasNothingToShip(): void {
		$line = new DeliveryIssueLine(index: 0, line: 'not a line');

		$this->assertNull(actual: $line->row);
		$this->assertSame(expected: '', actual: $line->sku);
		$this->assertSame(expected: 0.0, actual: $line->quantity);
		$this->assertFalse(condition: $line->isShippable());

	}//end testAnEntryThatIsNotAnArrayHasNothingToShip()

	/**
	 * A line ships only with a sku and a positive quantity.
	 *
	 * @param mixed $entry    The line entry.
	 * @param bool  $expected Whether the line ships anything.
	 *
	 * @return void
	 */
	#[DataProvider('shippability')]
	public function testALineShipsOnlyWithASkuAndAPositiveQuantity(mixed $entry, bool $expected): void {
		$this->assertSame(expected: $expected, actual: (new DeliveryIssueLine(index: 0, line: $entry))->isShippable());

	}//end testALineShipsOnlyWithASkuAndAPositiveQuantity()

	/**
	 * Entries with whether each ships.
	 *
	 * @return array<string, array{mixed, bool}>
	 */
	public static function shippability(): array {
		return [
			'sku and quantity'  => [['productReference' => 'A', 'quantityShipped' => 1], true],
			'blank sku'         => [['productReference' => '   ', 'quantityShipped' => 1], false],
			'missing sku'       => [['quantityShipped' => 1], false],
			'zero quantity'     => [['productReference' => 'A', 'quantityShipped' => 0], false],
			'negative quantity' => [['productReference' => 'A', 'quantityShipped' => -2], false],
			'missing quantity'  => [['productReference' => 'A'], false],
		];

	}//end shippability()
}//end class
