<?php

/**
 * Unit tests for Cents.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Support;

use OCA\Shillinq\Support\Cents;
use PHPUnit\Framework\TestCase;

/**
 * A money amount in whole cents, the same on PHP 8.3 and 8.4.
 */
final class CentsTest extends TestCase {

	/**
	 * Half a cent rounds away from zero, also where the binary product falls just below it.
	 *
	 * @return void
	 */
	public function testHalfACentRoundsAwayFromZeroOnEveryPhpVersion(): void {
		self::assertSame(101, Cents::fromAmount(amount: 1.005));
		self::assertSame(-101, Cents::fromAmount(amount: -1.005));
		self::assertSame(1234568, Cents::fromAmount(amount: '12345.675'));
		self::assertSame(29, Cents::fromAmount(amount: 0.285));
		self::assertSame(100, Cents::fromAmount(amount: 1));

	}//end testHalfACentRoundsAwayFromZeroOnEveryPhpVersion()

	/**
	 * Null and non-numeric input count as zero.
	 *
	 * @return void
	 */
	public function testNullAndNonNumericAreZero(): void {
		self::assertSame(0, Cents::fromAmount(amount: null));
		self::assertSame(0, Cents::fromAmount(amount: 'n/a'));

	}//end testNullAndNonNumericAreZero()
}//end class
