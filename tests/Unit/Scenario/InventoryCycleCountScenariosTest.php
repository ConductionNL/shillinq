<?php

/**
 * Scenario tests for the inventory-cycle-count spec.
 *
 * Each test checks the register the app ships against the GIVEN of one spec
 * scenario and asserts its THEN. The scenario has no screen of its own, so this
 * suite is its proof instead of a Playwright test.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Scenario
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/inventory-cycle-count/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Scenario;

use OCA\Shillinq\Tests\Unit\Service\Support\RegisterSchema;
use PHPUnit\Framework\TestCase;

/**
 * One test per inventory-cycle-count scenario the register decides.
 */
final class InventoryCycleCountScenariosTest extends TestCase {

	/**
	 * Scenario: Count line variance is calculated, not stored.
	 *
	 * A line counted at 95 against an expected 100 derives a variance of -5 from
	 * its two quantities, and the variances are declared as calculations rather
	 * than fields an operator fills in.
	 *
	 * @return void
	 */
	public function testCountLineVarianceIsCalculatedNotStored(): void {
		$schema       = RegisterSchema::schema(slug: 'InventoryCycleCountLine');
		$calculations = $schema['x-openregister-calculations'];

		self::assertSame(
			['-' => [['prop' => 'countedQuantity'], ['prop' => 'expectedQuantity']]],
			$calculations['quantityVariance']['expression']
		);
		self::assertSame(
			['-' => [['prop' => 'countedValue'], ['prop' => 'expectedValue']]],
			$calculations['valueVariance']['expression']
		);

		foreach (['quantityVariance', 'valueVariance'] as $field) {
			self::assertNotContains($field, $schema['required']);
		}
	}//end testCountLineVarianceIsCalculatedNotStored()
}//end class
