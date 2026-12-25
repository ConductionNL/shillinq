<?php

/**
 * ThreeWayAuditScopeTest — the three-way audit scope builds one filter per id.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Controller;

use OCA\Shillinq\Controller\ThreeWayAuditScope;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Controller\ThreeWayAuditScope.
 */
#[CoversClass(ThreeWayAuditScope::class)]
final class ThreeWayAuditScopeTest extends TestCase {

	/**
	 * The administration and invoice passed in are kept as given.
	 *
	 * @return void
	 */
	public function testConstructedValuesAreKept(): void {
		$scope = new ThreeWayAuditScope(administrationId: 'adm-1', invoiceId: 'inv-1');

		self::assertSame(expected: 'adm-1', actual: $scope->administrationId);
		self::assertSame(expected: 'inv-1', actual: $scope->invoiceId);
	}//end testConstructedValuesAreKept()

	/**
	 * Every id gets its own filter, scoped to the administration, in order.
	 *
	 * @return void
	 */
	public function testFiltersForBuildsOneFilterPerIdScopedToTheAdministration(): void {
		$scope = new ThreeWayAuditScope(administrationId: 'adm-1', invoiceId: 'inv-1');

		self::assertSame(
			expected: [
				['id' => 'po-1', 'administrationId' => 'adm-1'],
				['id' => 'grn-2', 'administrationId' => 'adm-1'],
			],
			actual: $scope->filtersFor(ids: ['po-1', 'grn-2'])
		);
	}//end testFiltersForBuildsOneFilterPerIdScopedToTheAdministration()

	/**
	 * No ids give no filters.
	 *
	 * @return void
	 */
	public function testFiltersForNoIdsIsEmpty(): void {
		$scope = new ThreeWayAuditScope(administrationId: 'adm-1', invoiceId: 'inv-1');

		self::assertSame(expected: [], actual: $scope->filtersFor(ids: []));
	}//end testFiltersForNoIdsIsEmpty()
}//end class
