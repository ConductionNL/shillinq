<?php

/**
 * Unit tests for VatSplit.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service\Ledger\Booking
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bookkeeping-journal-entries/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service\Ledger\Booking;

use OCA\Shillinq\Service\Ledger\Booking\VatSplit;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A line amount splits into net and VAT in whole cents, rounded half away from zero.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
#[CoversClass(VatSplit::class)]
final class VatSplitTest extends TestCase {

	/**
	 * Amounts that exclude VAT keep their net and add the VAT on top.
	 *
	 * @param int       $cents The net amount
	 * @param float     $rate  The VAT rate in percent
	 * @param array{int,int} $expected Net and VAT
	 *
	 * @return void
	 */
	#[DataProvider('excludingCases')]
	public function testExcludingAddsTheVatOnTop(int $cents, float $rate, array $expected): void {
		self::assertSame($expected, VatSplit::excluding(cents: $cents, rate: $rate));
	}//end testExcludingAddsTheVatOnTop()

	/**
	 * The cases for testExcludingAddsTheVatOnTop.
	 *
	 * @return array<string, array{int, float, array{int,int}}>
	 */
	public static function excludingCases(): array {
		return [
			'twenty one percent'       => [10000, 21.0, [10000, 2100]],
			'zero rate'                => [10000, 0.0, [10000, 0]],
			'zero amount'              => [0, 21.0, [0, 0]],
			'half a cent rounds up'    => [50, 21.0, [50, 11]],
			'below half rounds down'   => [49, 21.0, [49, 10]],
			'nine percent'             => [1999, 9.0, [1999, 180]],
		];
	}//end excludingCases()

	/**
	 * Amounts that include VAT keep their gross: net and VAT add up to it.
	 *
	 * @param int       $cents The gross amount
	 * @param float     $rate  The VAT rate in percent
	 * @param array{int,int} $expected Net and VAT
	 *
	 * @return void
	 */
	#[DataProvider('includingCases')]
	public function testIncludingTakesTheVatOut(int $cents, float $rate, array $expected): void {
		$split = VatSplit::including(cents: $cents, rate: $rate);

		self::assertSame($expected, $split);
		self::assertSame($cents, ($split[0] + $split[1]));
	}//end testIncludingTakesTheVatOut()

	/**
	 * The cases for testIncludingTakesTheVatOut.
	 *
	 * @return array<string, array{int, float, array{int,int}}>
	 */
	public static function includingCases(): array {
		return [
			'twenty one percent'     => [12100, 21.0, [10000, 2100]],
			'zero rate'              => [10000, 0.0, [10000, 0]],
			'zero amount'            => [0, 21.0, [0, 0]],
			'net rounds half up'     => [105, 5.0, [100, 5]],
			'odd gross'              => [1000, 21.0, [826, 174]],
		];
	}//end includingCases()
}//end class
