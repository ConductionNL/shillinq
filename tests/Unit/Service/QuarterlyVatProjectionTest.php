<?php

/**
 * Tests for QuarterlyVatProjection.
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
 * @spec openspec/specs/bookkeeping-cashflow-13wk/spec.md#requirement-req-cf-007
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use InvalidArgumentException;
use OCA\Shillinq\Service\QuarterlyVatProjection;
use PHPUnit\Framework\TestCase;

/**
 * Where a quarter's VAT lands in the forecast weeks.
 */
final class QuarterlyVatProjectionTest extends TestCase {

	/**
	 * The four due dates.
	 *
	 * @return void
	 */
	public function testTheDueDatesOfTheFourQuarters(): void {
		$projection = new QuarterlyVatProjection();

		self::assertSame('2026-04-30', $projection->dueDate(year: 2026, quarter: 1));
		self::assertSame('2026-07-31', $projection->dueDate(year: 2026, quarter: 2));
		self::assertSame('2026-10-31', $projection->dueDate(year: 2026, quarter: 3));
		self::assertSame('2027-01-31', $projection->dueDate(year: 2026, quarter: 4));

	}//end testTheDueDatesOfTheFourQuarters()

	/**
	 * A quarter that does not exist is refused.
	 *
	 * @return void
	 */
	public function testAFifthQuarterIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);

		(new QuarterlyVatProjection())->dueDate(year: 2026, quarter: 5);

	}//end testAFifthQuarterIsRefused()

	/**
	 * The Q2 liability lands in the week that holds 31 July, and in no other week.
	 *
	 * @return void
	 */
	public function testTheLiabilityLandsInTheWeekOfItsDueDate(): void {
		$projection = new QuarterlyVatProjection();
		$weeks      = [
			['weekNumber' => 30, 'weekStart' => '2026-07-20', 'weekEnd' => '2026-07-26'],
			['weekNumber' => 31, 'weekStart' => '2026-07-27', 'weekEnd' => '2026-08-02'],
			['weekNumber' => 32, 'weekStart' => '2026-08-03', 'weekEnd' => '2026-08-09'],
		];

		$result = $projection->project(
			weeks: $weeks,
			liabilities: [['dueDate' => $projection->dueDate(year: 2026, quarter: 2), 'amount' => 4820.0]]
		);

		self::assertSame([0.0, 4820.0, 0.0], array_column($result, 'outflows_vat_remittance'));

	}//end testTheLiabilityLandsInTheWeekOfItsDueDate()

	/**
	 * A payment already in the week is kept and the VAT is added to it.
	 *
	 * @return void
	 */
	public function testTheVatIsAddedToWhatTheWeekAlreadyHolds(): void {
		$result = (new QuarterlyVatProjection())->project(
			weeks: [['weekStart' => '2026-07-27', 'weekEnd' => '2026-08-02', 'outflows_vat_remittance' => 100.0]],
			liabilities: [['dueDate' => '2026-07-31', 'amount' => 4820.0]]
		);

		self::assertSame(4920.0, $result[0]['outflows_vat_remittance']);

	}//end testTheVatIsAddedToWhatTheWeekAlreadyHolds()
}//end class
