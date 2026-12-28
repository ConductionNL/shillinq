<?php

/**
 * StockMoveValuationKeyTest — which valuation a stock move belongs to, and when the move is refused.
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
 *
 * @spec openspec/specs/inventory-valuation-fifo-avg/spec.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\Shillinq\Service\StockMoveValuationKey;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Service\StockMoveValuationKey.
 */
final class StockMoveValuationKeyTest extends TestCase {

	/**
	 * A complete issue move that can be overridden per case.
	 *
	 * @param array<string, mixed> $override Fields to replace.
	 *
	 * @return array<string, mixed>
	 */
	private static function move(array $override=[]): array {
		return array_merge(
			[
				'movementType' => 'issue',
				'itemId' => 'item-1',
				'sourceLocationId' => 'wh-src',
				'destinationLocationId' => 'wh-dst',
				'administrationId' => 'adm-1',
				'uuid' => 'mv-1',
				'postedAt' => '2026-03-01',
			],
			$override
		);
	}

	public function testAnIssueIsValuedInItsSourceWarehouseAndAReceiptInItsDestination(): void {
		$this->assertSame('wh-src', (new StockMoveValuationKey(self::move()))->warehouse);
		$this->assertSame('wh-dst', (new StockMoveValuationKey(self::move(['movementType' => 'receipt'])))->warehouse);
	}

	public function testOnlyReceiptsAndIssuesTriggerAValuation(): void {
		$this->assertTrue((new StockMoveValuationKey(self::move(['movementType' => 'receipt'])))->isTrigger());
		$this->assertTrue((new StockMoveValuationKey(self::move()))->isTrigger());
		$this->assertFalse((new StockMoveValuationKey(self::move(['movementType' => 'transfer'])))->isTrigger());
		$this->assertFalse((new StockMoveValuationKey([]))->isTrigger());
	}

	public function testTheMoveUuidFallsBackToTheSelfBlockThenTheId(): void {
		$this->assertSame('self-1', (new StockMoveValuationKey(self::move(['uuid' => null, '@self' => ['uuid' => 'self-1']])))->moveUuid);
		$this->assertSame('id-1', (new StockMoveValuationKey(self::move(['uuid' => null, 'id' => 'id-1'])))->moveUuid);
	}

	public function testAMoveIsCompleteOnlyWithItsProductWarehouseAdministrationAndUuid(): void {
		$this->assertTrue((new StockMoveValuationKey(self::move()))->isComplete());
		foreach (['itemId', 'sourceLocationId', 'administrationId', 'uuid'] as $field) {
			$this->assertFalse((new StockMoveValuationKey(self::move([$field => ''])))->isComplete(), $field . ' is required');
		}
	}

	public function testAMoveOfAnotherTypeIsRefusedByName(): void {
		$refusal = (new StockMoveValuationKey(self::move(['movementType' => 'transfer'])))->refusal('a receipt or issue');

		$this->assertFalse($refusal['processed']);
		$this->assertSame('movementType transfer is not a receipt or issue', $refusal['message']);
	}

	public function testAnIncompleteMoveIsRefusedWithTheMissingFieldsNamed(): void {
		$refusal = (new StockMoveValuationKey(self::move(['itemId' => ''])))->refusal('a receipt or issue');

		$this->assertSame(['processed' => false, 'message' => 'StockMove missing itemId / location / administrationId / uuid'], $refusal);
		$this->assertSame($refusal, (new StockMoveValuationKey([]))->incompleteResult());
	}

	public function testACompleteTriggerMoveIsNotRefused(): void {
		$this->assertNull((new StockMoveValuationKey(self::move()))->refusal('a receipt or issue'));
	}

	public function testAValuationIsARetryOfTheMoveThatLastTouchedIt(): void {
		$key = new StockMoveValuationKey(self::move());

		$this->assertTrue($key->isRetryOf(['lastStockMoveUuid' => 'mv-1']));
		$this->assertFalse($key->isRetryOf(['lastStockMoveUuid' => 'mv-0']));
		$this->assertFalse($key->isRetryOf([]));
	}

	public function testANewValuationStartsEmptyAndActiveForTheProductAndWarehouse(): void {
		$valuation = (new StockMoveValuationKey(self::move()))->newValuation('fifo');

		$this->assertSame(
			[
				'productId' => 'item-1',
				'warehouse' => 'wh-src',
				'quantity' => 0.0,
				'unitCost' => 0.0,
				'totalValue' => 0.0,
				'valuationMethod' => 'fifo',
				'date' => '',
				'status' => 'active',
				'administrationId' => 'adm-1',
				'pendingCogs' => false,
			],
			$valuation
		);
	}

	public function testStampingRecordsTheMoveDateAndUuid(): void {
		$key = new StockMoveValuationKey(self::move());

		$this->assertSame(['date' => '2026-03-01', 'lastStockMoveUuid' => 'mv-1'], $key->stamp([]));
		$drafted = new StockMoveValuationKey(self::move(['postedAt' => null, 'draftedAt' => '2026-02-27']));
		$this->assertSame('2026-02-27', $drafted->stamp([])['date']);
	}

	public function testTheLogContextNamesTheProductWarehouseAndMove(): void {
		$this->assertSame(
			['productId' => 'item-1', 'warehouse' => 'wh-src', 'moveUuid' => 'mv-1'],
			(new StockMoveValuationKey(self::move()))->logContext()
		);
	}
}
