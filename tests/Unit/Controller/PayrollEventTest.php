<?php

/**
 * PayrollEventTest — the event id, payroll id and deductions are read defensively.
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

use OCA\Shillinq\Controller\PayrollEvent;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Controller\PayrollEvent.
 */
#[CoversClass(PayrollEvent::class)]
final class PayrollEventTest extends TestCase {

	/**
	 * A full event yields its id, data, payroll id and deductions, and is complete.
	 *
	 * @return void
	 */
	public function testReadsACompleteEvent(): void {
		$event = new PayrollEvent(
			event: ['id' => 'evt-1', 'data' => ['payrollId' => 'pr-9', 'deductions' => [['code' => 'tax']]]]
		);

		self::assertSame(expected: 'evt-1', actual: $event->eventId);
		self::assertSame(expected: 'pr-9', actual: $event->payrollId);
		self::assertSame(expected: ['payrollId' => 'pr-9', 'deductions' => [['code' => 'tax']]], actual: $event->data);
		self::assertTrue(condition: $event->isComplete());
		self::assertSame(expected: [['code' => 'tax']], actual: $event->deductions());
	}//end testReadsACompleteEvent()

	/**
	 * Non-array data is treated as empty, so the event is incomplete with no deductions.
	 *
	 * @return void
	 */
	public function testNonArrayDataIsEmpty(): void {
		$event = new PayrollEvent(event: ['id' => 'evt-1', 'data' => 'garbage']);

		self::assertSame(expected: [], actual: $event->data);
		self::assertSame(expected: '', actual: $event->payrollId);
		self::assertFalse(condition: $event->isComplete());
		self::assertSame(expected: [], actual: $event->deductions());
	}//end testNonArrayDataIsEmpty()

	/**
	 * A missing event id makes the event incomplete; non-array deductions read as none.
	 *
	 * @return void
	 */
	public function testMissingIdIsIncomplete(): void {
		$event = new PayrollEvent(event: ['data' => ['payrollId' => 'pr-9', 'deductions' => 'none']]);

		self::assertSame(expected: '', actual: $event->eventId);
		self::assertFalse(condition: $event->isComplete());
		self::assertSame(expected: [], actual: $event->deductions());
	}//end testMissingIdIsIncomplete()
}//end class
