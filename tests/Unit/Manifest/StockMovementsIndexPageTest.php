<?php

/**
 * The Stock Movements index page declares the columns, sorting, filters and detail link the scenario names.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/inventory-stock-movement-ledger/spec.md#scenario-stock-movements-index-lists-moves-with-pagination
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Manifest;

use PHPUnit\Framework\TestCase;

/**
 * @coversNothing Structural assertions over a shipped manifest fragment, not behaviour.
 */
final class StockMovementsIndexPageTest extends TestCase {

	/**
	 * The manifest pages of the stock movement ledger fragment by id.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function pages(): array {
		$path     = dirname(__DIR__, 3) . '/src/manifest.d/inventory-stock-movement-ledger.json';
		$manifest = json_decode((string)file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
		$byId     = [];
		foreach ($manifest['pages'] as $page) {
			$byId[$page['id']] = $page;
		}

		return $byId;
	}//end pages()

	/**
	 * The index shows the scenario's columns, sortable by date and type, and the date, type and status filters.
	 *
	 * @return void
	 */
	public function testTheIndexListsMovesWithTheNamedColumnsSortingAndFilters(): void {
		$pages = $this->pages();
		self::assertArrayHasKey('StockMovements', $pages);
		self::assertSame('index', $pages['StockMovements']['type']);

		$config  = $pages['StockMovements']['config'];
		$columns = [];
		foreach ($config['columns'] as $column) {
			$columns[$column['key']] = $column['sortable'] ?? false;
		}

		foreach (['movementNumber', 'draftedAt', 'movementType', 'sourceLocationId', 'destinationLocationId', 'quantity', 'lifecycleState'] as $key) {
			self::assertArrayHasKey($key, $columns, 'The index lacks the column ' . $key);
		}

		self::assertTrue($columns['draftedAt'], 'The date column is not sortable.');
		self::assertTrue($columns['movementType'], 'The type column is not sortable.');

		$filters = array_column($config['filters'], 'type', 'key');
		self::assertSame('dateRange', $filters['draftedAt'] ?? null);
		self::assertArrayHasKey('movementType', $filters);
		self::assertArrayHasKey('lifecycleState', $filters);
	}//end testTheIndexListsMovesWithTheNamedColumnsSortingAndFilters()

	/**
	 * Each row links to a detail page that exists.
	 *
	 * @return void
	 */
	public function testEachRowLinksToAnExistingDetailPage(): void {
		$pages  = $this->pages();
		$detail = $pages['StockMovements']['config']['detailRoute'] ?? null;

		self::assertSame('StockMovementDetail', $detail);
		self::assertArrayHasKey($detail, $pages, 'The detail route names no page.');
	}//end testEachRowLinksToAnExistingDetailPage()
}//end class
