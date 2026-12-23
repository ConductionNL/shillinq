<?php

/**
 * AveragePositionTest — a moving-average position written onto a valuation.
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

use OCA\Shillinq\Service\AveragePosition;
use OCA\Shillinq\Support\Cents;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Service\AveragePosition.
 */
#[CoversClass(AveragePosition::class)]
#[UsesClass(Cents::class)]
final class AveragePositionTest extends TestCase {

	/**
	 * The valuation gets the rounded quantity, the unit cost and the cent-rounded total.
	 *
	 * @return void
	 */
	public function testAppliesQuantityUnitCostAndTotal(): void {
		$valuation = (new AveragePosition(quantity: 3.333, unitCost: 1.5))->applyTo(valuation: ['sku' => 'A']);

		self::assertSame(expected: 'A', actual: $valuation['sku']);
		self::assertSame(expected: 3.33, actual: $valuation['quantity']);
		self::assertSame(expected: 1.5, actual: $valuation['unitCost']);
		self::assertSame(expected: 5.0, actual: $valuation['totalValue']);
	}//end testAppliesQuantityUnitCostAndTotal()

	/**
	 * Existing valuation fields are replaced.
	 *
	 * @return void
	 */
	public function testOverwritesExistingFields(): void {
		$valuation = (new AveragePosition(quantity: 2.0, unitCost: 0.125))->applyTo(
			valuation: ['quantity' => 99, 'unitCost' => 9, 'totalValue' => 999]
		);

		self::assertSame(expected: 2.0, actual: $valuation['quantity']);
		self::assertSame(expected: 0.125, actual: $valuation['unitCost']);
		self::assertSame(expected: 0.25, actual: $valuation['totalValue']);
	}//end testOverwritesExistingFields()
}//end class
