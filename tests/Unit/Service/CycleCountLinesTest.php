<?php

/**
 * Unit tests for CycleCountLines' cent arithmetic.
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
 * @spec openspec/changes/archive/2026-06-14-inventory-cycle-count/tasks.md#task-10
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\Shillinq\Service\CycleCountLines;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Integers, floats and numeric strings convert to cents and back.
 *
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
#[CoversClass(\OCA\Shillinq\Service\CycleCountLines::class)]
#[UsesClass(\OCA\Shillinq\Support\Cents::class)]
final class CycleCountLinesTest extends TestCase {

	/**
	 * An int is whole units, a float is rounded to the cent.
	 *
	 * @return void
	 */
	public function testCentsOfIntsFloatsAndStrings(): void {
		$lines = new CycleCountLines();

		self::assertSame(700, $lines->cents(7));
		self::assertSame(-300, $lines->cents(-3));
		self::assertSame(1999, $lines->cents(19.99));
		self::assertSame(1235, $lines->cents('12.345'));
		self::assertSame(0, $lines->cents(null));
		self::assertSame(12.34, $lines->fromCents(1234));

	}//end testCentsOfIntsFloatsAndStrings()
}//end class
