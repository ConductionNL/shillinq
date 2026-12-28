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
	 * @param SchemaRecordStore $records The record store of the register.
	 */
	public function __construct(
		private readonly SchemaRecordStore $records,
	) {
	}//end __construct()

	/**
	 * The valuation id of a receipt line.
	 *
	 * @param string $administrationId Administration scope.
	 * @param string $grnNumber        The goods receipt note number.
	 * @param string $grnLineId        The goods receipt line id.
	 *
	 * @return string The valuation id, '' when the line has no posted move or valuation yet.
	 *
	 * @spec openspec/specs/inventory-cogs-posting/spec.md
	 */
	public function valuationIdFor(string $administrationId, string $grnNumber, string $grnLineId): string {
		if ($grnNumber === '' || $grnLineId === '') {
			return '';
		}

		$move = $this->records->findOne(
			schema: 'StockMove',
			filters: [
				'administrationId' => $administrationId,
				'movementNumber' => (new StockMoveNumber())->forReceiptLine(grnNumber: $grnNumber, grnLineId: $grnLineId),
			]
		);
		if ($move === null) {
			return '';
		}

		$moveUuid = (string)($move['uuid'] ?? ($move['@self']['uuid'] ?? ($move['id'] ?? '')));
		if ($moveUuid === '') {
			return '';
		}

		$valuation = $this->records->findOne(
			schema: 'InventoryValuation',
			filters: ['administrationId' => $administrationId, 'lastStockMoveUuid' => $moveUuid]
		);
		if ($valuation === null) {
			return '';
		}

		return (string)($valuation['uuid'] ?? ($valuation['@self']['uuid'] ?? ($valuation['id'] ?? '')));
	}//end valuationIdFor()
}//end class
