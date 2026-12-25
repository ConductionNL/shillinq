<?php

/**
 * BillablePeriodRunTest — the billable period run derives its administration and period bounds.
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

use OCA\Shillinq\Service\BillablePeriodRun;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Service\BillablePeriodRun.
 */
#[CoversClass(BillablePeriodRun::class)]
final class BillablePeriodRunTest extends TestCase {

	/**
	 * A run for the given period with fixed other values.
	 *
	 * @param string $period The Y-m period.
	 *
	 * @return BillablePeriodRun
	 */
	private function billableRun(string $period): BillablePeriodRun {
		return new BillablePeriodRun(
			customer: ['administrationId' => 42],
			sourceApp: 'planninq',
			reference: 'ref-1',
			period: $period,
			lines: [['hours' => 2]],
			batchId: 'batch-1',
			payloadHash: 'hash'
		);
	}//end billableRun()

	/**
	 * Values are kept and the administration is read from the customer.
	 *
	 * @return void
	 */
	public function testConstructedValuesAndAdministration(): void {
		$run = $this->billableRun(period: '2026-03');

		self::assertSame(expected: 'planninq', actual: $run->sourceApp);
		self::assertSame(expected: 'ref-1', actual: $run->reference);
		self::assertSame(expected: [['hours' => 2]], actual: $run->lines);
		self::assertSame(expected: 'batch-1', actual: $run->batchId);
		self::assertSame(expected: 'hash', actual: $run->payloadHash);
		self::assertSame(expected: '42', actual: $run->administrationId());
	}//end testConstructedValuesAndAdministration()

	/**
	 * The period starts on the first of the month.
	 *
	 * @return void
	 */
	public function testPeriodStartIsTheFirstOfTheMonth(): void {
		self::assertSame(expected: '2026-03-01', actual: $this->billableRun(period: '2026-03')->periodStart());
	}//end testPeriodStartIsTheFirstOfTheMonth()

	/**
	 * The period ends on the last day of its month, leap years included.
	 *
	 * @return void
	 */
	public function testPeriodEndIsTheLastDayOfTheMonth(): void {
		self::assertSame(expected: '2026-03-31', actual: $this->billableRun(period: '2026-03')->periodEnd());
		self::assertSame(expected: '2026-02-28', actual: $this->billableRun(period: '2026-02')->periodEnd());
		self::assertSame(expected: '2024-02-29', actual: $this->billableRun(period: '2024-02')->periodEnd());
	}//end testPeriodEndIsTheLastDayOfTheMonth()
}//end class
