<?php

/**
 * MeterReadingImportRunTest — one meter reading import in progress.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service\Usage
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service\Usage;

use OCA\Shillinq\Service\Usage\MeterReadingImportRun;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Service\Usage\MeterReadingImportRun.
 */
#[CoversClass(MeterReadingImportRun::class)]
final class MeterReadingImportRunTest extends TestCase {

	/**
	 * A new run keeps its administration and starts with nothing done.
	 *
	 * @return void
	 */
	public function testStartsEmpty(): void {
		$run = new MeterReadingImportRun(administrationId: 'adm-1');

		self::assertSame(expected: 'adm-1', actual: $run->administrationId);
		self::assertSame(expected: 0, actual: $run->row);
		self::assertSame(expected: [], actual: $run->plans);
		self::assertSame(expected: ['created' => [], 'refused' => []], actual: $run->result());
	}//end testStartsEmpty()

	/**
	 * Refusing records the current row with its reason.
	 *
	 * @return void
	 */
	public function testRefuseRecordsTheCurrentRow(): void {
		$run = new MeterReadingImportRun(administrationId: 'adm-1');
		$run->row = 2;
		$run->refuse(reason: 'no meter');
		$run->row = 5;
		$run->refuse(reason: 'bad date');
		$run->created[] = 'r-1';

		self::assertSame(
			expected: ['created' => ['r-1'], 'refused' => [['row' => 2, 'reason' => 'no meter'], ['row' => 5, 'reason' => 'bad date']]],
			actual: $run->result()
		);
	}//end testRefuseRecordsTheCurrentRow()
}//end class
