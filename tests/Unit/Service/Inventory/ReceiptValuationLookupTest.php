<?php

/**
 * Unit tests for ReceiptValuationLookup.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service\Inventory
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/inventory-stock-movement-ledger/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service\Inventory;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Shillinq\Service\Inventory\ReceiptValuationLookup;
use OCA\Shillinq\Service\Inventory\StockMoveNumber;
use OCA\Shillinq\Service\RecordStoreLog;
use OCA\Shillinq\Service\RegisterBinding;
use OCA\Shillinq\Service\SchemaRecordStore;
use OCA\Shillinq\Support\RegisterSlug;
use OCA\Shillinq\Util\ObjectRows;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * A goods receipt line resolves to the valuation its stock movement produced.
 */
#[CoversClass(ReceiptValuationLookup::class)]
#[UsesClass(StockMoveNumber::class)]
#[UsesClass(SchemaRecordStore::class)]
#[UsesClass(RegisterBinding::class)]
#[UsesClass(RecordStoreLog::class)]
#[UsesClass(RegisterSlug::class)]
#[UsesClass(ObjectRows::class)]
final class ReceiptValuationLookupTest extends TestCase {

	/**
	 * Every query the lookup sent, as schema => filters.
	 *
	 * @var array<int, array{schema: string, filters: array<string, mixed>}>
	 */
	private array $queries = [];

	/**
	 * Build a lookup over a store that answers per schema.
	 *
	 * @param array<string, array<int, array<string, mixed>>> $answers The rows per schema.
	 *
	 * @return ReceiptValuationLookup The lookup, scoped to administration "adm-1".
	 */
	private function lookup(array $answers): ReceiptValuationLookup {
		$config = $this->createMock(originalClassName: IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default=''): string => $default
		);

		$schema  = '';
		$objects = $this->createMock(originalClassName: ObjectServiceInterface::class);
		$objects->method('setRegister')->willReturnSelf();
		$objects->method('setSchema')->willReturnCallback(
			function (string $value) use (&$schema, $objects): ObjectServiceInterface {
				$schema = $value;
				return $objects;
			}
		);
		$objects->method('findAll')->willReturnCallback(
			function (array $config=[]) use (&$schema, $answers): array {
				$this->queries[] = ['schema' => $schema, 'filters' => $config['filters']];
				return ($answers[$schema] ?? []);
			}
		);

		$records = new SchemaRecordStore(
			binding: new RegisterBinding(objectService: $objects, appConfig: $config),
			log: new RecordStoreLog(logger: $this->createMock(originalClassName: LoggerInterface::class), source: 'ReceiptValuationLookupTest')
		);

		return new ReceiptValuationLookup(records: $records, administrationId: 'adm-1');

	}//end lookup()

	/**
	 * A blank receipt number or line id resolves to nothing without any query.
	 *
	 * @return void
	 */
	public function testABlankReceiptReferenceFindsNothingWithoutQuerying(): void {
		$lookup = $this->lookup(answers: []);

		$this->assertSame(expected: '', actual: $lookup->valuationIdFor(grnNumber: '', grnLineId: 'line-1'));
		$this->assertSame(expected: '', actual: $lookup->valuationIdFor(grnNumber: 'GRN-2026-1', grnLineId: ''));
		$this->assertSame(expected: [], actual: $this->queries);

	}//end testABlankReceiptReferenceFindsNothingWithoutQuerying()

	/**
	 * Without a stock movement for the line there is no valuation query.
	 *
	 * @return void
	 */
	public function testAReceiptWithoutAStockMoveFindsNothing(): void {
		$lookup = $this->lookup(answers: []);

		$this->assertSame(expected: '', actual: $lookup->valuationIdFor(grnNumber: 'GRN-2026-1', grnLineId: 'line-1'));
		$this->assertCount(expectedCount: 1, haystack: $this->queries);
		$this->assertSame(expected: 'StockMove', actual: $this->queries[0]['schema']);

	}//end testAReceiptWithoutAStockMoveFindsNothing()

	/**
	 * A stock movement without any id stops the lookup there.
	 *
	 * @return void
	 */
	public function testAStockMoveWithoutAnIdFindsNothing(): void {
		$lookup = $this->lookup(answers: ['StockMove' => [['movementNumber' => 'SM-2026-1-LINE1']]]);

		$this->assertSame(expected: '', actual: $lookup->valuationIdFor(grnNumber: 'GRN-2026-1', grnLineId: 'line-1'));
		$this->assertCount(expectedCount: 1, haystack: $this->queries);

	}//end testAStockMoveWithoutAnIdFindsNothing()

	/**
	 * The movement is looked up by its derived number, and the valuation by that movement's uuid.
	 *
	 * @return void
	 */
	public function testTheValuationIsFoundThroughTheMovementNumberAndUuid(): void {
		$lookup = $this->lookup(
			answers: [
				'StockMove'          => [['uuid' => 'move-uuid-1']],
				'InventoryValuation' => [['uuid' => 'val-uuid-9']],
			]
		);

		$this->assertSame(expected: 'val-uuid-9', actual: $lookup->valuationIdFor(grnNumber: 'GRN-2026-1', grnLineId: 'line-1'));
		$this->assertCount(expectedCount: 2, haystack: $this->queries);
		$this->assertSame(expected: 'StockMove', actual: $this->queries[0]['schema']);
		$this->assertSame(
			expected: ['administrationId' => 'adm-1', 'movementNumber' => 'SM-2026-1-LINE1'],
			actual: $this->queries[0]['filters']
		);
		$this->assertSame(expected: 'InventoryValuation', actual: $this->queries[1]['schema']);
		$this->assertSame(
			expected: ['administrationId' => 'adm-1', 'lastStockMoveUuid' => 'move-uuid-1'],
			actual: $this->queries[1]['filters']
		);

	}//end testTheValuationIsFoundThroughTheMovementNumberAndUuid()

	/**
	 * A movement without a valuation yet resolves to nothing.
	 *
	 * @return void
	 */
	public function testAMovementWithoutAValuationFindsNothing(): void {
		$lookup = $this->lookup(answers: ['StockMove' => [['uuid' => 'move-uuid-1']]]);

		$this->assertSame(expected: '', actual: $lookup->valuationIdFor(grnNumber: 'GRN-2026-1', grnLineId: 'line-1'));
		$this->assertCount(expectedCount: 2, haystack: $this->queries);

	}//end testAMovementWithoutAValuationFindsNothing()

	/**
	 * The id is read from the uuid, then the @self uuid, then the plain id.
	 *
	 * @return void
	 */
	public function testTheIdFallsBackFromUuidToSelfUuidToId(): void {
		$moves = ['StockMove' => [['uuid' => 'move-uuid-1']]];

		$self = $this->lookup(answers: $moves + ['InventoryValuation' => [['@self' => ['uuid' => 'self-uuid'], 'id' => 'plain']]]);
		$this->assertSame(expected: 'self-uuid', actual: $self->valuationIdFor(grnNumber: 'GRN-2026-1', grnLineId: 'line-1'));

		$plain = $this->lookup(answers: $moves + ['InventoryValuation' => [['id' => 'plain']]]);
		$this->assertSame(expected: 'plain', actual: $plain->valuationIdFor(grnNumber: 'GRN-2026-1', grnLineId: 'line-1'));

	}//end testTheIdFallsBackFromUuidToSelfUuidToId()
}//end class
