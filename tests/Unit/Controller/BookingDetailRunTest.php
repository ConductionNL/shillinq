<?php

/**
 * BookingDetailRunTest — the booking and contact are kept; paging starts empty.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Controller;

use OCA\Shillinq\Controller\BookingDetailRun;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Controller\BookingDetailRun.
 */
#[CoversClass(BookingDetailRun::class)]
final class BookingDetailRunTest extends TestCase {

	/**
	 * A new run keeps its booking and contact, with zero paging and an empty payload.
	 *
	 * @return void
	 */
	public function testKeepsIdsAndStartsWithEmptyPaging(): void {
		$run = new BookingDetailRun(bookingId: 'bk-1', contactId: 'ct-1');

		self::assertSame(expected: 'bk-1', actual: $run->bookingId);
		self::assertSame(expected: 'ct-1', actual: $run->contactId);
		self::assertSame(expected: 0, actual: $run->limit);
		self::assertSame(expected: 0, actual: $run->offset);
		self::assertSame(expected: [], actual: $run->payload);
	}//end testKeepsIdsAndStartsWithEmptyPaging()
}//end class
