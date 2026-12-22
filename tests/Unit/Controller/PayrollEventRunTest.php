<?php

/**
 * PayrollEventRunTest — the state of applying one payroll event.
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
use OCA\Shillinq\Controller\PayrollEventRun;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Controller\PayrollEventRun.
 */
#[CoversClass(PayrollEventRun::class)]
#[UsesClass(PayrollEvent::class)]
final class PayrollEventRunTest extends TestCase {

	/**
	 * The register and event are kept and the payroll starts empty.
	 *
	 * @return void
	 */
	public function testKeepsRegisterAndEvent(): void {
		$event = new PayrollEvent(event: ['id' => 'ev-1']);
		$run = new PayrollEventRun(register: 'books', event: $event);

		self::assertSame(expected: 'books', actual: $run->register);
		self::assertSame(expected: $event, actual: $run->event);
		self::assertSame(expected: [], actual: $run->payroll);
	}//end testKeepsRegisterAndEvent()

	/**
	 * A payroll carrying the event id as external reference is a replay.
	 *
	 * @return void
	 */
	public function testIsReplayWhenExternalReferenceIsTheEventId(): void {
		$run = new PayrollEventRun(register: 'books', event: new PayrollEvent(event: ['id' => 'ev-1']));
		self::assertFalse(condition: $run->isReplay());

		$run->payroll = ['externalReference' => 'ev-2'];
		self::assertFalse(condition: $run->isReplay());

		$run->payroll = ['externalReference' => 'ev-1'];
		self::assertTrue(condition: $run->isReplay());
	}//end testIsReplayWhenExternalReferenceIsTheEventId()

	/**
	 * The administration and tax year are read from the payroll.
	 *
	 * @return void
	 */
	public function testAdministrationAndTaxYear(): void {
		$run = new PayrollEventRun(register: 'books', event: new PayrollEvent(event: []));
		self::assertSame(expected: '', actual: $run->administrationId());
		self::assertSame(expected: 0, actual: $run->taxYear());

		$run->payroll = ['administrationId' => 'adm-1', 'period' => '2026-04'];
		self::assertSame(expected: 'adm-1', actual: $run->administrationId());
		self::assertSame(expected: 2026, actual: $run->taxYear());
	}//end testAdministrationAndTaxYear()
}//end class
