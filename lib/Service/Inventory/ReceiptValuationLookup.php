<?php

/**
 * The InventoryValuation a goods receipt line created.
 *
 * @category Service
 * @package  OCA\Shillinq\Service\Inventory
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/inventory-cogs-posting/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service\Inventory;

use OCA\Shillinq\Service\SchemaRecordStore;

/**
 * Finds the valuation of a receipt line through its StockMove.
 *
 * Nothing writes `inventoryValuationId` on a GoodsReceiptLine: the valuation
 * is created when the receipt's StockMove is posted, after the line was
 * saved. The move's number is derived from the GRN number and the line id,
 * and the valuation names the move it was last stamped by, so the
 * reference is read back without a second write to the line.
 *
 * @spec openspec/specs/inventory-cogs-posting/spec.md
 */
final class ReceiptValuationLookup {

	/**
	 * Create the lookup.
	 *
	 * @param SchemaRecordStore $records          The record store of the register.
	 * @param string            $administrationId Administration scope.
	 */
	public function __construct(
		private readonly SchemaRecordStore $records,
		private readonly string $administrationId,
	) {
	}//end __construct()

	/**
	 * The valuation id of a receipt line.
	 *
	 * @param string $grnNumber The goods receipt note number.
	 * @param string $grnLineId The goods receipt line id.
	 *
	 * @return string The valuation id, '' when the line has no posted move or valuation yet.
	 *
	 * @spec openspec/specs/inventory-cogs-posting/spec.md
	 */
	public function valuationIdFor(string $grnNumber, string $grnLineId): string {
		$movementNumber = $this->movementNumber(grnNumber: $grnNumber, grnLineId: $grnLineId);
		if ($movementNumber === '') {
			return '';
		}

		$move = $this->find(schema: 'StockMove', match: ['movementNumber' => $movementNumber]);
		$moveUuid = $this->idOf(row: $move);
		if ($moveUuid === '') {
			return '';
		}

		return $this->idOf(row: $this->find(schema: 'InventoryValuation', match: ['lastStockMoveUuid' => $moveUuid]));
	}//end valuationIdFor()

	/**
	 * The movement number of the receipt line's StockMove; '' when the note or line is unknown.
	 *
	 * @param string $grnNumber The goods receipt note number.
	 * @param string $grnLineId The goods receipt line id.
	 *
	 * @return string The movement number.
	 */
	private function movementNumber(string $grnNumber, string $grnLineId): string {
		if ($grnNumber === '' || $grnLineId === '') {
			return '';
		}

		return (new StockMoveNumber())->forReceiptLine(grnNumber: $grnNumber, grnLineId: $grnLineId);
	}//end movementNumber()

	/**
	 * One record of the administration matching the given property values.
	 *
	 * @param string               $schema Schema slug.
	 * @param array<string,string> $match  Property values to match.
	 *
	 * @return array<string,mixed>|null The record, or null.
	 */
	private function find(string $schema, array $match): ?array {
		return $this->records->findOne(schema: $schema, filters: ['administrationId' => $this->administrationId] + $match);
	}//end find()

	/**
	 * The uuid of a record, falling back to its id; '' when there is no record.
	 *
	 * @param array<string,mixed>|null $row The record.
	 *
	 * @return string The uuid or id.
	 */
	private function idOf(?array $row): string {
		return (string)($row['uuid'] ?? ($row['@self']['uuid'] ?? ($row['id'] ?? '')));
	}//end idOf()
}//end class
