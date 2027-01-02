<?php

/**
 * Unit tests for UnratedHoursException.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Kernel\Exception
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Kernel\Exception;

use OCA\Shillinq\Kernel\Exception\UnratedHoursException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The unrated-hours sentence names each person and date once, in words.
 *
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
#[CoversClass(\OCA\Shillinq\Kernel\Exception\UnratedHoursException::class)]
final class UnratedHoursExceptionTest extends TestCase {

	/**
	 * A Y-m-d date is written out; duplicates collapse; the hours are kept.
	 *
	 * @return void
	 */
	public function testSentenceWritesDatesOutAndDeduplicates(): void {
		$hours = [
			['person' => 'Dana', 'date' => '2026-10-14', 'reason' => 'no rate'],
			['person' => 'Dana', 'date' => '2026-10-14T09:00:00', 'reason' => 'no rate'],
			['person' => 'Eli', 'date' => '2026-03-01', 'reason' => 'no rate'],
		];
		$e = new UnratedHoursException($hours);

		self::assertSame('No rate for Dana on 14 October 2026, Eli on 1 March 2026.', $e->getMessage());
		self::assertSame($hours, $e->getHours());

	}//end testSentenceWritesDatesOutAndDeduplicates()

	/**
	 * A date that is not Y-m-d is shown as it is.
	 *
	 * @return void
	 */
	public function testAnUnparseableDateIsShownAsItIs(): void {
		self::assertSame(
			'No rate for Dana on last week.',
			UnratedHoursException::sentence([['person' => 'Dana', 'date' => 'last week', 'reason' => 'x']])
		);

	}//end testAnUnparseableDateIsShownAsItIs()
}//end class
