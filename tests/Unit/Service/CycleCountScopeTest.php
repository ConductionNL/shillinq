<?php

/**
 * CycleCountScopeTest — completeness, stock filters and the category-only case.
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

use OCA\Shillinq\Service\CycleCountScope;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Service\CycleCountScope.
 */
#[CoversClass(CycleCountScope::class)]
final class CycleCountScopeTest extends TestCase {

	/**
	 * Build a scope from a count with the given overrides.
	 *
	 * @param array $overrides Fields to set on the count.
	 *
	 * @return CycleCountScope
	 */
	private static function scope(array $overrides=[]): CycleCountScope {
		return new CycleCountScope(
			count: $overrides + ['countId' => 'cc-1', 'administrationId' => 'adm-1', 'countType' => 'full']
		);
	}//end scope()

	/**
	 * Fields are read as strings and missing ones default to empty.
	 *
	 * @return void
	 */
	public function testReadsFieldsAsStrings(): void {
		$scope = new CycleCountScope(count: ['countId' => 7, 'locationFilter' => 'WH-1']);

		self::assertSame(expected: '7', actual: $scope->countId);
		self::assertSame(expected: '', actual: $scope->administrationId);
		self::assertSame(expected: '', actual: $scope->countType);
		self::assertSame(expected: 'WH-1', actual: $scope->locationFilter);
		self::assertSame(expected: '', actual: $scope->categoryFilter);
	}//end testReadsFieldsAsStrings()

	/**
	 * A count is complete only with an id, an administration and a type.
	 *
	 * @return void
	 */
	public function testIsComplete(): void {
		self::assertTrue(condition: self::scope()->isComplete());
		self::assertFalse(condition: self::scope(overrides: ['countId' => ''])->isComplete());
		self::assertFalse(condition: self::scope(overrides: ['administrationId' => ''])->isComplete());
		self::assertFalse(condition: self::scope(overrides: ['countType' => ''])->isComplete());
	}//end testIsComplete()

	/**
	 * Only a partial count with a location filters stock on that location.
	 *
	 * @return void
	 */
	public function testStockFilters(): void {
		self::assertSame(
			expected: ['administrationId' => 'adm-1', 'locationId' => 'WH-1'],
			actual: self::scope(overrides: ['countType' => 'partial', 'locationFilter' => 'WH-1'])->stockFilters()
		);
		self::assertSame(
			expected: ['administrationId' => 'adm-1'],
			actual: self::scope(overrides: ['locationFilter' => 'WH-1'])->stockFilters()
		);
		self::assertSame(
			expected: ['administrationId' => 'adm-1'],
			actual: self::scope(overrides: ['countType' => 'partial'])->stockFilters()
		);
	}//end testStockFilters()

	/**
	 * Category-only filtering needs a partial count with a category and no location.
	 *
	 * @return void
	 */
	public function testFiltersByCategoryOnly(): void {
		self::assertTrue(condition: self::scope(overrides: ['countType' => 'partial', 'categoryFilter' => 'bolts'])->filtersByCategoryOnly());
		self::assertFalse(
			condition: self::scope(overrides: ['countType' => 'partial', 'categoryFilter' => 'bolts', 'locationFilter' => 'WH-1'])->filtersByCategoryOnly()
		);
		self::assertFalse(condition: self::scope(overrides: ['countType' => 'full', 'categoryFilter' => 'bolts'])->filtersByCategoryOnly());
		self::assertFalse(condition: self::scope(overrides: ['countType' => 'partial'])->filtersByCategoryOnly());
	}//end testFiltersByCategoryOnly()
}//end class
