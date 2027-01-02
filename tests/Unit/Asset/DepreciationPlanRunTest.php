<?php

/**
 * Unit tests for DepreciationPlanRun.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Asset
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bookkeeping-fixed-assets-depreciation/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Asset;

use OCA\Shillinq\Service\Asset\DepreciationPlanRun;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The plan inputs keep what they were built with and know what is left to depreciate.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
final class DepreciationPlanRunTest extends TestCase {

	/**
	 * The amount to depreciate is the book value above the residual value, never negative.
	 *
	 * @param int $book     The book value in cents.
	 * @param int $residual The residual value in cents.
	 * @param int $expected The depreciable amount in cents.
	 *
	 * @return void
	 */
	#[DataProvider('depreciableAmounts')]
	public function testTheDepreciableAmountIsBookAboveResidual(int $book, int $residual, int $expected): void {
		$run = new DepreciationPlanRun(fromMonth: '2026-01', bookCents: $book, residualCents: $residual, months: 12, method: 'linear');

		$this->assertSame(expected: $expected, actual: $run->depreciableCents());

	}//end testTheDepreciableAmountIsBookAboveResidual()

	/**
	 * Book values and residual values with the amount they leave to depreciate.
	 *
	 * @return array<string, array{int, int, int}>
	 */
	public static function depreciableAmounts(): array {
		return [
			'book above residual'  => [120000, 20000, 100000],
			'book equals residual' => [20000, 20000, 0],
			'book below residual'  => [10000, 20000, 0],
		];

	}//end depreciableAmounts()

	/**
	 * The inputs are kept as given and the rate defaults to zero.
	 *
	 * @return void
	 */
	public function testTheInputsAreKeptAndTheRateDefaultsToZero(): void {
		$run = new DepreciationPlanRun(
			fromMonth: '2026-03',
			bookCents: 90000,
			residualCents: 0,
			months: 36,
			method: 'degressive',
			rate: 0.25,
		);
		$plain = new DepreciationPlanRun(fromMonth: '2026-03', bookCents: 90000, residualCents: 0, months: 36, method: 'linear');

		$kept = [$run->fromMonth, $run->bookCents, $run->residualCents, $run->months, $run->method, $run->rate];
		$this->assertSame(expected: ['2026-03', 90000, 0, 36, 'degressive', 0.25], actual: $kept);
		$this->assertSame(expected: 0.0, actual: $plain->rate);

	}//end testTheInputsAreKeptAndTheRateDefaultsToZero()
}//end class
