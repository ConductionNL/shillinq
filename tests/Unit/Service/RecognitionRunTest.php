<?php

/**
 * RecognitionRunTest — a recognition run defaults to zero totals in EUR.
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

use OCA\Shillinq\Service\RecognitionRun;
use OCA\Shillinq\Service\RecognitionTerm;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Service\RecognitionRun.
 */
#[CoversClass(RecognitionRun::class)]
final class RecognitionRunTest extends TestCase {

	/**
	 * A fresh run has no orders, zero totals and EUR.
	 *
	 * @return void
	 */
	public function testDefaults(): void {
		$run = new RecognitionRun();

		self::assertSame(expected: [], actual: $run->orders);
		self::assertSame(expected: 0, actual: $run->recognizedCents);
		self::assertSame(expected: 0, actual: $run->oneOffCents);
		self::assertSame(expected: 0, actual: $run->arrCents);
		self::assertSame(expected: 0, actual: $run->lineCount);
		self::assertSame(expected: 'EUR', actual: $run->currency);
	}//end testDefaults()

	/**
	 * Assigned period, orders and totals are kept.
	 *
	 * @return void
	 */
	public function testKeepsAssignedValues(): void {
		$period = new RecognitionTerm();
		$period->end = '2026-12-31';
		$run = new RecognitionRun();
		$run->period = $period;
		$run->orders = ['o-1' => ['id' => 'o-1']];
		$run->recognizedCents = 100;
		$run->currency = 'USD';

		self::assertSame(expected: '2026-12-31', actual: $run->period->end);
		self::assertSame(expected: ['o-1' => ['id' => 'o-1']], actual: $run->orders);
		self::assertSame(expected: 100, actual: $run->recognizedCents);
		self::assertSame(expected: 'USD', actual: $run->currency);
	}//end testKeepsAssignedValues()
}//end class
