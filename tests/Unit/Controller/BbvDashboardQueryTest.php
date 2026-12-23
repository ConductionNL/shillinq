<?php

/**
 * BbvDashboardQueryTest — the fiscal year and filters are kept, null meaning unfiltered.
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

use OCA\Shillinq\Controller\BbvDashboardQuery;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Controller\BbvDashboardQuery.
 */
#[CoversClass(BbvDashboardQuery::class)]
final class BbvDashboardQueryTest extends TestCase {

	/**
	 * The given fiscal year, programmes and statuses are kept.
	 *
	 * @return void
	 */
	public function testKeepsTheFilters(): void {
		$query = new BbvDashboardQuery(fiscalYear: 2026, programmes: ['P1'], statuses: ['open']);

		self::assertSame(expected: 2026, actual: $query->fiscalYear);
		self::assertSame(expected: ['P1'], actual: $query->programmes);
		self::assertSame(expected: ['open'], actual: $query->statuses);
	}//end testKeepsTheFilters()

	/**
	 * Null filters stay null.
	 *
	 * @return void
	 */
	public function testKeepsNullFilters(): void {
		$query = new BbvDashboardQuery(fiscalYear: null, programmes: null, statuses: null);

		self::assertNull(actual: $query->fiscalYear);
		self::assertNull(actual: $query->programmes);
		self::assertNull(actual: $query->statuses);
	}//end testKeepsNullFilters()
}//end class
