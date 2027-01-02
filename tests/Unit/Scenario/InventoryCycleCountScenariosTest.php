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

	/**
	 * Scenario: Variance fields null until count is entered.
	 *
	 * A line created from the stock snapshot carries only what is known at that
	 * point. The counted and variance fields are optional, nullable and have no
	 * default, so they stay empty, and the reason flag defaults to false.
	 *
	 * @return void
	 */
	public function testVarianceFieldsStayEmptyUntilTheCountIsEntered(): void {
		$line = [
			'lineId'           => 'CC-2026-05-00001-001',
			'countId'          => 'CC-2026-05-00001',
			'sku'              => 'SKU-1',
			'locationId'       => 'loc-1',
			'expectedQuantity' => 50,
			'unitCost'         => 4.5,
			'expectedValue'    => 225,
			'administrationId' => 'adm-1',
		];

		self::assertSame([], RegisterSchema::errors(slug: 'InventoryCycleCountLine', object: $line));

		$schema = RegisterSchema::schema(slug: 'InventoryCycleCountLine');
		foreach (['countedQuantity', 'countedValue', 'quantityVariance', 'valueVariance'] as $field) {
			self::assertNotContains($field, $schema['required'], $field . ' is not required');
			self::assertTrue($schema['properties'][$field]['nullable'], $field . ' is nullable');
			self::assertArrayNotHasKey('default', $schema['properties'][$field], $field . ' has no default');
		}

		self::assertNotContains('requiresReason', $schema['required']);
		self::assertFalse($schema['properties']['requiresReason']['default']);
	}//end testVarianceFieldsStayEmptyUntilTheCountIsEntered()
}//end class
