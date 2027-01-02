<?php

/**
 * Unit tests for LedgerPivotRun.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Pivot
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/financial-dashboard-graphs/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Pivot;

use Error;
use OCA\Shillinq\Service\Pivot\LedgerPivotRun;
use PHPUnit\Framework\TestCase;

/**
 * A pivot run keeps its two axes and starts with an empty result.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
final class LedgerPivotRunTest extends TestCase {

	/**
	 * The axes are kept and every result part starts empty.
	 *
	 * @return void
	 */
	public function testARunKeepsItsAxesAndStartsEmpty(): void {
		$run = new LedgerPivotRun(rowAxis: 'account', columnAxis: 'month');

		$this->assertSame(expected: ['account', 'month'], actual: [$run->rowAxis, $run->columnAxis]);
		$this->assertSame(expected: ['', ''], actual: [$run->from, $run->to]);
		$empty = [$run->transactions, $run->labels, $run->customers, $run->cells, $run->rowTotals, $run->columnTotals, $run->rowKeys, $run->columnKeys];
		$this->assertSame(expected: array_fill(0, 8, []), actual: $empty);

	}//end testARunKeepsItsAxesAndStartsEmpty()

	/**
	 * The axes cannot be changed once the run is built.
	 *
	 * @return void
	 */
	public function testTheAxesAreReadOnly(): void {
		$run = new LedgerPivotRun(rowAxis: 'account', columnAxis: 'month');

		$this->expectException(exception: Error::class);
		$run->rowAxis = 'customer';

	}//end testTheAxesAreReadOnly()
}//end class
