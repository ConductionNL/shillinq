<?php

/**
 * BookingTriggerUpdateTest — a booking trigger update keeps its service and booking and starts unapplied.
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

use OCA\Shillinq\Controller\BookingTriggerUpdate;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Controller\BookingTriggerUpdate.
 */
#[CoversClass(BookingTriggerUpdate::class)]
final class BookingTriggerUpdateTest extends TestCase {

	/**
	 * The service and booking are kept, and slug and applied start empty.
	 *
	 * @return void
	 */
	public function testConstructedValuesAndDefaults(): void {
		$service = new \stdClass();
		$update = new BookingTriggerUpdate(service: $service, bookingId: 'bk-1');

		self::assertSame(expected: $service, actual: $update->service);
		self::assertSame(expected: 'bk-1', actual: $update->bookingId);
		self::assertSame(expected: '', actual: $update->slug);
		self::assertSame(expected: [], actual: $update->applied);
	}//end testConstructedValuesAndDefaults()
}//end class
