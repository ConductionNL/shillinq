<?php

/**
 * TypedFxRateTest — a posting line's typed rate and its rate snapshot columns.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Lifecycle\Action
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Lifecycle\Action;

use OCA\Shillinq\Lifecycle\Action\TypedFxRate;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Covers OCA\Shillinq\Lifecycle\Action\TypedFxRate.
 */
#[CoversClass(TypedFxRate::class)]
final class TypedFxRateTest extends TestCase {

	/**
	 * A positive typed rate with a reason passes.
	 *
	 * @return void
	 */
	public function testAPositiveRateWithAReasonPasses(): void {
		TypedFxRate::assertValid(line: ['typedFxRate' => '1.10', 'fxRateReason' => 'bank slip'], number: 1);
		self::assertTrue(condition: true);
	}//end testAPositiveRateWithAReasonPasses()

	/**
	 * A rate of zero is refused, naming the line.
	 *
	 * @return void
	 */
	public function testAZeroRateIsRefused(): void {
		$this->expectException(exception: RuntimeException::class);
		$this->expectExceptionMessage(message: 'line 2 must be a positive number');
		TypedFxRate::assertValid(line: ['typedFxRate' => 0, 'fxRateReason' => 'x'], number: 2);
	}//end testAZeroRateIsRefused()

	/**
	 * A typed rate without a reason is refused.
	 *
	 * @return void
	 */
	public function testARateWithoutAReasonIsRefused(): void {
		$this->expectException(exception: RuntimeException::class);
		$this->expectExceptionMessage(message: 'line 3 needs a reason');
		TypedFxRate::assertValid(line: ['typedFxRate' => 1.2, 'fxRateReason' => '  '], number: 3);
	}//end testARateWithoutAReasonIsRefused()

	/**
	 * A line with a rate carries it and its reason; a line without one carries nothing.
	 *
	 * @return void
	 */
	public function testFieldsOfCarriesTheTypedRateOnlyWhenOneIsGiven(): void {
		self::assertSame(
			expected: ['typedFxRate' => 1.5, 'fxRateReason' => 'agreed'],
			actual: TypedFxRate::fieldsOf(line: ['fxRate' => 1.5, 'fxRateReason' => 'agreed'])
		);
		self::assertSame(expected: [], actual: TypedFxRate::fieldsOf(line: ['fxRate' => '']));
		self::assertSame(expected: [], actual: TypedFxRate::fieldsOf(line: []));
	}//end testFieldsOfCarriesTheTypedRateOnlyWhenOneIsGiven()

	/**
	 * The columns are the snapshot fields only, without the empty ones.
	 *
	 * @return void
	 */
	public function testColumnsOfKeepsOnlyFilledSnapshotFields(): void {
		$columns = TypedFxRate::columnsOf(
			line: ['fx' => ['fxRate' => 1.1, 'baseCurrency' => 'EUR', 'fxRateDate' => null, 'other' => 'x']]
		);

		self::assertSame(expected: ['fxRate' => 1.1, 'baseCurrency' => 'EUR'], actual: $columns);
		self::assertSame(expected: [], actual: TypedFxRate::columnsOf(line: []));
	}//end testColumnsOfKeepsOnlyFilledSnapshotFields()
}//end class
