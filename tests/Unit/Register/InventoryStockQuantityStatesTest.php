<?php

/**
 * Unit tests for the declared quantity calculation and uniqueness rule of the InventoryStock schema.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Register
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/inventory-stock-tracking/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Register;

use OCA\Shillinq\Tests\Unit\Service\Support\RegisterSchema;
use PHPUnit\Framework\TestCase;

/**
 * The available quantity is read from the declared expression, evaluated here on stock records.
 */
final class InventoryStockQuantityStatesTest extends TestCase {

	/**
	 * The InventoryStock schema from the merged register.
	 *
	 * @return array<string,mixed> The schema.
	 */
	private function schema(): array {
		return RegisterSchema::schema('InventoryStock');
	}//end schema()

	/**
	 * Evaluate the declared `quantityAvailable` expression on a stock record.
	 *
	 * @param array<string,float|int> $record The stock record.
	 *
	 * @return float|int The available quantity.
	 */
	private function available(array $record): float|int {
		$expression = $this->schema()['x-openregister-calculations']['quantityAvailable']['expression'];
		self::assertSame(['-'], array_keys($expression));

		[$left, $right] = array_map(
			static fn (array $operand): float|int => $record[$operand['prop']],
			$expression['-']
		);

		return ($left - $right);
	}//end available()

	/**
	 * Available is on-hand minus reserved, and in-transit stock is not part of it.
	 *
	 * @return void
	 */
	public function testAvailableIsOnHandMinusReservedAndLeavesInTransitOut(): void {
		self::assertSame(75, $this->available(['quantityOnHand' => 100, 'quantityReserved' => 25, 'quantityInTransit' => 10]));
		self::assertSame(75, $this->available(['quantityOnHand' => 100, 'quantityReserved' => 25, 'quantityInTransit' => 0]));
	}//end testAvailableIsOnHandMinusReservedAndLeavesInTransitOut()

	/**
	 * A changed reservation gives a new figure: the value follows the record, not an earlier result.
	 *
	 * @return void
	 */
	public function testAvailableFollowsTheCurrentReservation(): void {
		self::assertSame(70, $this->available(['quantityOnHand' => 100, 'quantityReserved' => 30]));
		self::assertSame(75, $this->available(['quantityOnHand' => 100, 'quantityReserved' => 25]));
	}//end testAvailableFollowsTheCurrentReservation()

	/**
	 * The figure is read-only and recalculated by the register on every save.
	 *
	 * @return void
	 */
	public function testAvailableIsReadOnlyAndRecalculatedOnSave(): void {
		$calculation = $this->schema()['x-openregister-calculations']['quantityAvailable'];

		self::assertTrue($calculation['readOnly']);
		self::assertTrue($calculation['materialise']);
		self::assertSame('number', $calculation['type']);
	}//end testAvailableIsReadOnlyAndRecalculatedOnSave()

	/**
	 * One record exists per product, location and administration, so another administration or location may hold its own.
	 *
	 * @return void
	 */
	public function testOneStockRecordExistsPerProductLocationAndAdministration(): void {
		self::assertSame([['productId', 'locationCode', 'administrationId']], $this->schema()['x-openregister-unique']);
	}//end testOneStockRecordExistsPerProductLocationAndAdministration()
}//end class
