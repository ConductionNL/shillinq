<?php

/**
 * Unit tests for ComposedCostCents.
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
 * @spec openspec/specs/bookkeeping-market-government-separation/spec.md#req-wmo-002
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\Shillinq\Service\ComposedCostCents;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The cost components of a composed integral cost price: the base before the
 * profit markup sums the direct costs, every overhead bucket and the capital
 * cost, and the total adds the markup on top.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
#[CoversClass(ComposedCostCents::class)]
final class ComposedCostCentsTest extends TestCase {

	/**
	 * A fresh record has no cost at all.
	 *
	 * @return void
	 */
	public function testAFreshRecordCostsNothing(): void {
		$cost = new ComposedCostCents();

		self::assertSame(0, $cost->baseBeforeMarkup());
		self::assertSame(0, $cost->total());
	}//end testAFreshRecordCostsNothing()

	/**
	 * The base adds the direct costs, all overhead buckets and the capital cost, but not the markup.
	 *
	 * @return void
	 */
	public function testTheBaseSumsEveryComponentExceptTheMarkup(): void {
		$cost                  = new ComposedCostCents();
		$cost->payrollCost     = 100000;
		$cost->materials       = 25000;
		$cost->depreciations   = 5000;
		$cost->overheadBuckets = ['housing' => 12000, 'management' => 8000, 'it' => 3000];
		$cost->capitalCost     = 1500;
		$cost->profitMarkup    = 9999;

		self::assertSame(154500, $cost->baseBeforeMarkup());
	}//end testTheBaseSumsEveryComponentExceptTheMarkup()

	/**
	 * The total is the base plus the profit markup.
	 *
	 * @return void
	 */
	public function testTheTotalIsTheBasePlusTheMarkup(): void {
		$cost                  = new ComposedCostCents();
		$cost->payrollCost     = 100000;
		$cost->overheadBuckets = ['housing' => 12000];
		$cost->profitMarkup    = 4500;

		self::assertSame(112000, $cost->baseBeforeMarkup());
		self::assertSame(116500, $cost->total());
	}//end testTheTotalIsTheBasePlusTheMarkup()

	/**
	 * Overhead buckets count whatever their names are, and an empty set adds nothing.
	 *
	 * @return void
	 */
	public function testOverheadBucketsCountWhateverTheirNamesAre(): void {
		$cost                  = new ComposedCostCents();
		$cost->materials       = 700;
		$cost->overheadBuckets = [];
		self::assertSame(700, $cost->baseBeforeMarkup());

		$cost->overheadBuckets = ['a' => 1, 'b' => 2, 0 => 4];
		self::assertSame(707, $cost->baseBeforeMarkup());
	}//end testOverheadBucketsCountWhateverTheirNamesAre()
}//end class
