<?php

/**
 * Unit tests for the stock aggregations declared on the Location schema.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Register
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/inventory-multi-warehouse/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Register;

use OCA\Shillinq\Tests\Unit\Service\Support\RegisterSchema;
use PHPUnit\Framework\TestCase;

/**
 * The warehouse-level stock figures are declared as aggregations on the merged Location schema.
 */
final class LocationStockAggregationsTest extends TestCase {

	/**
	 * One declared aggregation of the Location schema.
	 *
	 * @param string $name The aggregation name.
	 *
	 * @return array<string,mixed> The aggregation.
	 */
	private function aggregation(string $name): array {
		$aggregations = RegisterSchema::schema('Location')['x-openregister-aggregations'];
		self::assertArrayHasKey($name, $aggregations);

		return $aggregations[$name];
	}//end aggregation()

	/**
	 * The warehouse total sums the quantities of the bins below it, per SKU, and leaves in-transit stock out.
	 *
	 * @return void
	 */
	public function testTheWarehouseRollupSumsTheBinsBelowItPerSku(): void {
		$rollup = $this->aggregation('stockRollup');

		self::assertSame('InventoryStock', $rollup['source']);
		self::assertSame(['operator' => 'inDescendantsOf', 'value' => '@self.id'], $rollup['filter']['locationId']);
		self::assertSame('bin', $rollup['filter']['location.locationType']);
		self::assertSame('sku', $rollup['groupBy']);
		self::assertSame(['field' => 'quantity', 'operation' => 'sum'], $rollup['operations']['totalQuantity']);
		self::assertSame(['field' => 'locationId', 'operation' => 'countDistinct'], $rollup['operations']['locationCount']);
		self::assertSame(50, $rollup['performance']['targetMs']);
	}//end testTheWarehouseRollupSumsTheBinsBelowItPerSku()

	/**
	 * In-transit stock is its own figure: it sums only the in-transit location's stock and is kept out of the rollup.
	 *
	 * @return void
	 */
	public function testInTransitStockIsASeparateFigureFromTheRollup(): void {
		$inTransit = $this->aggregation('inTransitStock');
		$rollup    = $this->aggregation('stockRollup');

		self::assertSame('in-transit', $inTransit['filter']['location.locationType']);
		self::assertSame('@self.id', $inTransit['filter']['locationId']);
		self::assertSame(['field' => 'quantity', 'operation' => 'sum'], $inTransit['operations']['inTransitQuantity']);
		self::assertNotSame($inTransit['filter']['location.locationType'], $rollup['filter']['location.locationType']);
	}//end testInTransitStockIsASeparateFigureFromTheRollup()
}//end class
