<?php

/**
 * BillableHours unit tests
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\Shillinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/financial-dashboard-graphs/spec.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\Shillinq\Service\BillableHours;
use PHPUnit\Framework\TestCase;

/**
 * Billable against non-billable hours per month.
 */
class BillableHoursTest extends TestCase {
	/**
	 * Without a billable flag, a recognised rate above zero makes an entry billable.
	 *
	 * @return void
	 */
	public function testARecognisedRateAboveZeroIsBillable(): void {
		$entries = [
			['date' => '2026-03-02', 'hours' => 6, 'recognisedRate' => 95],
			['date' => '2026-03-03', 'hours' => 2, 'recognisedRate' => 0],
			['date' => '2026-03-04', 'hours' => 2],
			['date' => '2026-04-01', 'hours' => 8, 'recognisedRate' => 110],
		];

		$series = (new BillableHours())->series(entries: $entries, months: ['2026-03', '2026-04', '2026-05']);

		$this->assertSame(expected: [6.0, 8.0, 0.0], actual: $series['billable']);
		$this->assertSame(expected: [4.0, 0.0, 0.0], actual: $series['nonBillable']);
		$this->assertSame(expected: [60.0, 100.0, null], actual: $series['pct']);

	}//end testARecognisedRateAboveZeroIsBillable()

	/**
	 * An entry's own billable flag wins over its recognised rate.
	 *
	 * @return void
	 */
	public function testTheBillableFlagWinsOverTheRate(): void {
		$entries = [
			['date' => '2026-05-04T09:00:00Z', 'hours' => 3, 'billable' => true, 'recognisedRate' => 0],
			['date' => '2026-05-05', 'hours' => '1.5', 'billable' => false, 'recognisedRate' => 120],
			['date' => '2026-05-06', 'hours' => 1, 'billable' => 'yes'],
		];

		$series = (new BillableHours())->series(entries: $entries, months: ['2026-05']);

		$this->assertSame(expected: [3.0], actual: $series['billable']);
		$this->assertSame(expected: [2.5], actual: $series['nonBillable']);
		$this->assertSame(expected: [54.55], actual: $series['pct']);

	}//end testTheBillableFlagWinsOverTheRate()

	/**
	 * An entry without a readable date or with non-numeric hours adds nothing.
	 *
	 * @return void
	 */
	public function testUnreadableEntriesAddNothing(): void {
		$entries = [
			['hours' => 4, 'recognisedRate' => 90],
			['date' => 'yesterday', 'hours' => 4, 'recognisedRate' => 90],
			['date' => 20260601, 'hours' => 4, 'recognisedRate' => 90],
			['date' => '2026-06-01', 'hours' => 'a lot', 'recognisedRate' => 90],
		];

		$series = (new BillableHours())->series(entries: $entries, months: ['2026-06']);

		$this->assertSame(expected: [0.0], actual: $series['billable']);
		$this->assertSame(expected: [0.0], actual: $series['nonBillable']);
		$this->assertSame(expected: [null], actual: $series['pct']);

	}//end testUnreadableEntriesAddNothing()
}//end class
