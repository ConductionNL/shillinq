<?php

/**
 * CogsPostingRunTest — a COGS posting run keeps its move and amount and starts without accounts.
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

use OCA\Shillinq\Service\CogsPostingRun;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Service\CogsPostingRun.
 */
#[CoversClass(CogsPostingRun::class)]
final class CogsPostingRunTest extends TestCase {

	/**
	 * Move and amount are kept; valuation and both accounts start empty.
	 *
	 * @return void
	 */
	public function testConstructedValuesAndDefaults(): void {
		$run = new CogsPostingRun(move: ['id' => 'mv-1'], cogsCents: 1250);

		self::assertSame(expected: ['id' => 'mv-1'], actual: $run->move);
		self::assertSame(expected: 1250, actual: $run->cogsCents);
		self::assertSame(expected: [], actual: $run->valuation);
		self::assertSame(expected: '', actual: $run->cogsAccount);
		self::assertSame(expected: '', actual: $run->inventoryAccount);
	}//end testConstructedValuesAndDefaults()
}//end class
