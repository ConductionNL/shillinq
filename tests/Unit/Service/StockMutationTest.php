<?php

/**
 * StockMutationTest — a stock mutation keeps its location and signed delta.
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

use OCA\Shillinq\Service\StockMutation;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Service\StockMutation.
 */
#[CoversClass(StockMutation::class)]
final class StockMutationTest extends TestCase {

	/**
	 * The location and a negative delta are kept as given.
	 *
	 * @return void
	 */
	public function testConstructedValuesAreKept(): void {
		$mutation = new StockMutation(location: 'WH-A', delta: -2.5);

		self::assertSame(expected: 'WH-A', actual: $mutation->location);
		self::assertSame(expected: -2.5, actual: $mutation->delta);
	}//end testConstructedValuesAreKept()
}//end class
