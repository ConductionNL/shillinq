<?php

/**
 * ProgrammeBudgetRunTest — the programme budget run keeps its administrations, window and optional filters.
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

use OCA\Shillinq\Service\ProgrammeBudgetRun;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Service\ProgrammeBudgetRun.
 */
#[CoversClass(ProgrammeBudgetRun::class)]
final class ProgrammeBudgetRunTest extends TestCase {

	/**
	 * Administrations, window and both filters passed in are kept as given.
	 *
	 * @return void
	 */
	public function testConstructedValuesAreKept(): void {
		$run = new ProgrammeBudgetRun(
			administrationIds: ['adm-1', 'adm-2'],
			window: ['from' => '2026-01-01', 'to' => '2026-12-31'],
			programmes: ['p-1'],
			statuses: ['active']
		);

		self::assertSame(expected: ['adm-1', 'adm-2'], actual: $run->administrationIds);
		self::assertSame(expected: ['from' => '2026-01-01', 'to' => '2026-12-31'], actual: $run->window);
		self::assertSame(expected: ['p-1'], actual: $run->programmes);
		self::assertSame(expected: ['active'], actual: $run->statuses);
	}//end testConstructedValuesAreKept()

	/**
	 * Both filters may be null, meaning no filter.
	 *
	 * @return void
	 */
	public function testFiltersMayBeNull(): void {
		$run = new ProgrammeBudgetRun(administrationIds: [], window: [], programmes: null, statuses: null);

		self::assertNull(actual: $run->programmes);
		self::assertNull(actual: $run->statuses);
	}//end testFiltersMayBeNull()
}//end class
