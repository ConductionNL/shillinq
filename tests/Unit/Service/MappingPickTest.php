<?php

/**
 * MappingPickTest — no best mapping is picked by default; assigned values are kept.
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

use DateTimeImmutable;
use OCA\Shillinq\Service\MappingPick;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Service\MappingPick.
 */
#[CoversClass(MappingPick::class)]
final class MappingPickTest extends TestCase {

	/**
	 * A new pick has no best mapping and no best stamp.
	 *
	 * @return void
	 */
	public function testStartsWithoutABestMapping(): void {
		$pick = new MappingPick();

		self::assertNull(actual: $pick->best);
		self::assertNull(actual: $pick->bestStamp);
	}//end testStartsWithoutABestMapping()

	/**
	 * Assigned reference date, best mapping and stamp are kept.
	 *
	 * @return void
	 */
	public function testKeepsAssignedValues(): void {
		$asOf            = new DateTimeImmutable('2026-06-30');
		$stamp           = new DateTimeImmutable('2026-01-01');
		$pick            = new MappingPick();
		$pick->asOf      = $asOf;
		$pick->best      = ['code' => 'WAkt'];
		$pick->bestStamp = $stamp;

		self::assertSame(expected: $asOf, actual: $pick->asOf);
		self::assertSame(expected: ['code' => 'WAkt'], actual: $pick->best);
		self::assertSame(expected: $stamp, actual: $pick->bestStamp);
	}//end testKeepsAssignedValues()
}//end class
