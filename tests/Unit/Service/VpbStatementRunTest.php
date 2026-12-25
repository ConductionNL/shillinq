<?php

/**
 * VpbStatementRunTest — the VPB statement run nets its buckets into a taxable result.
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

use OCA\Shillinq\Service\VpbStatementRun;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Service\VpbStatementRun.
 */
#[CoversClass(VpbStatementRun::class)]
final class VpbStatementRunTest extends TestCase {

	/**
	 * A new run has zero buckets, no untagged lines and a zero net.
	 *
	 * @return void
	 */
	public function testDefaultsAreZero(): void {
		$run = new VpbStatementRun();

		self::assertSame(
			expected: ['revenue' => 0, 'operating' => 0, 'nonOperating' => 0, 'special' => 0],
			actual: $run->bucketCents
		);
		self::assertSame(expected: 0, actual: $run->untagged);
		self::assertSame(expected: [], actual: $run->byAccount);
		self::assertSame(expected: 0, actual: $run->netCents());
	}//end testDefaultsAreZero()

	/**
	 * Net is revenue minus operating plus non-operating minus special.
	 *
	 * @return void
	 */
	public function testNetCentsAddsRevenueAndNonOperatingAndSubtractsTheRest(): void {
		$run = new VpbStatementRun();
		$run->bucketCents = ['revenue' => 10000, 'operating' => 3000, 'nonOperating' => 500, 'special' => 200];

		self::assertSame(expected: 7300, actual: $run->netCents());
	}//end testNetCentsAddsRevenueAndNonOperatingAndSubtractsTheRest()

	/**
	 * A loss gives a negative net.
	 *
	 * @return void
	 */
	public function testNetCentsCanBeNegative(): void {
		$run = new VpbStatementRun();
		$run->bucketCents = ['revenue' => 100, 'operating' => 300, 'nonOperating' => 0, 'special' => 0];

		self::assertSame(expected: -200, actual: $run->netCents());
	}//end testNetCentsCanBeNegative()
}//end class
