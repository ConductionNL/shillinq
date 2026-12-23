<?php

/**
 * DBACustomerRevenueTest — DBA customer revenue sums per customer and finds dependence.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\BackgroundJob
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\BackgroundJob;

use OCA\Shillinq\BackgroundJob\DBACustomerRevenue;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\BackgroundJob\DBACustomerRevenue.
 */
#[CoversClass(DBACustomerRevenue::class)]
final class DBACustomerRevenueTest extends TestCase {

	/**
	 * Revenue is summed per customer; rows without customer or with no positive amount are skipped.
	 *
	 * @return void
	 */
	public function testAssignmentsAreSummedPerCustomerSkippingInvalidOnes(): void {
		$revenue = new DBACustomerRevenue(
			assignments: [
				['customerId' => 'c-1', 'realisedRevenue' => 100],
				['customerId' => 'c-2', 'realisedRevenue' => 50],
				['customerId' => 'c-1', 'realisedRevenue' => '25'],
				['customerId' => '', 'realisedRevenue' => 999],
				['realisedRevenue' => 999],
				['customerId' => 'c-3', 'realisedRevenue' => 0],
				['customerId' => 'c-4', 'realisedRevenue' => -10],
				['customerId' => 'c-5'],
			]
		);

		self::assertSame(expected: ['c-1' => 125, 'c-2' => 50], actual: $revenue->perCustomer);
		self::assertSame(expected: 175, actual: $revenue->total);
		self::assertFalse(condition: $revenue->isEmpty());
	}//end testAssignmentsAreSummedPerCustomerSkippingInvalidOnes()

	/**
	 * No valid assignments make it empty with no largest customer.
	 *
	 * @return void
	 */
	public function testEmptyWithoutRevenue(): void {
		$revenue = new DBACustomerRevenue(assignments: [['customerId' => 'c-1', 'realisedRevenue' => 0]]);

		self::assertTrue(condition: $revenue->isEmpty());
		self::assertSame(expected: 0, actual: $revenue->total);
		self::assertSame(expected: [null, 0], actual: $revenue->largest());
		self::assertSame(expected: 0, actual: $revenue->exclusiveCount());
	}//end testEmptyWithoutRevenue()

	/**
	 * The largest customer is the one with most revenue; a tie keeps the first.
	 *
	 * @return void
	 */
	public function testLargestIsTheFirstCustomerWithTheHighestRevenue(): void {
		$revenue = new DBACustomerRevenue(
			assignments: [
				['customerId' => 'c-1', 'realisedRevenue' => 40],
				['customerId' => 'c-2', 'realisedRevenue' => 60],
				['customerId' => 'c-3', 'realisedRevenue' => 60],
			]
		);

		self::assertSame(expected: ['c-2', 60], actual: $revenue->largest());
	}//end testLargestIsTheFirstCustomerWithTheHighestRevenue()

	/**
	 * A customer with at least 99 percent of revenue counts as exclusive; less does not.
	 *
	 * @return void
	 */
	public function testExclusiveCountCountsCustomersWithAtLeast99Percent(): void {
		$exclusive = new DBACustomerRevenue(
			assignments: [
				['customerId' => 'c-1', 'realisedRevenue' => 99],
				['customerId' => 'c-2', 'realisedRevenue' => 1],
			]
		);
		$shared = new DBACustomerRevenue(
			assignments: [
				['customerId' => 'c-1', 'realisedRevenue' => 98],
				['customerId' => 'c-2', 'realisedRevenue' => 2],
			]
		);

		self::assertSame(expected: 1, actual: $exclusive->exclusiveCount());
		self::assertSame(expected: 0, actual: $shared->exclusiveCount());
	}//end testExclusiveCountCountsCustomersWithAtLeast99Percent()
}//end class
