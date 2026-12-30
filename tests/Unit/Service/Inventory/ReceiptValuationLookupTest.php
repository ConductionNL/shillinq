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
 * @spec openspec/specs/inventory-cogs-posting/spec.md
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
 * A goods-receipt line resolves to the valuation its stock move last touched, inside one administration.
 *
 * @spec openspec/specs/inventory-cogs-posting/spec.md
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
	 * The schema each query went to, with its filters, in order.
	 *
	 * @var list<array{schema: string, filters: array<string, string>}>
	 */
	private array $queries = [];

	/**
	 * A lookup in administration `adm-1` over a register holding the given rows per schema.
	 *
	 * Each row is returned for a query on its schema when every filter matches one of its fields.
	 *
	 * @param array<string, list<array<string, mixed>>> $rows Rows per schema.
	 *
	 * @return ReceiptValuationLookup The lookup.
	 */
	private function lookup(array $rows): ReceiptValuationLookup {
		$config = $this->createStub(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default=''): string => $default
		);

		$schema  = '';
		$objects = $this->createStub(ObjectServiceInterface::class);
		$objects->method('setRegister')->willReturnSelf();
		$objects->method('setSchema')->willReturnCallback(
			function (string $name) use (&$schema, $objects): ObjectServiceInterface {
				$schema = $name;
				return $objects;
			}
		);
		$objects->method('findAll')->willReturnCallback(
			function (array $config=[]) use (&$schema, $rows): array {
				$filters         = $config['filters'];
				$this->queries[] = ['schema' => $schema, 'filters' => $filters];
				$found           = [];
				foreach ($rows[$schema] ?? [] as $row) {
					if (array_intersect_assoc($filters, $row) === $filters) {
						$found[] = $row;
					}
				}

				return $found;
			}
		);

		$records = new SchemaRecordStore(
			binding: new RegisterBinding(objectService: $objects, appConfig: $config),
			log: new RecordStoreLog(logger: $this->createStub(LoggerInterface::class), source: 'ReceiptValuationLookupTest')
		);

		return new ReceiptValuationLookup(records: $records, administrationId: 'adm-1');

	}//end lookup()

	/**
	 * The movement number of a receipt line, as the posting derives it.
	 *
	 * @param string $grn  The goods-receipt number.
	 * @param string $line The receipt line id.
	 *
	 * @return string The movement number.
	 */
	private static function move(string $grn, string $line): string {
		return (new StockMoveNumber())->forReceiptLine(grnNumber: $grn, grnLineId: $line);

	}//end move()

	/**
	 * The receipt line's stock move leads to the valuation that move last updated.
	 *
	 * @return void
	 */
	public function testAReceiptLineResolvesToTheValuationItsMoveLastTouched(): void {
		$lookup = $this->lookup(
			rows: [
				'StockMove'          => [['uuid' => 'move-1', 'administrationId' => 'adm-1', 'movementNumber' => self::move(grn: 'GRN-2026-001', line: 'line-a')]],
				'InventoryValuation' => [['uuid' => 'val-9', 'administrationId' => 'adm-1', 'lastStockMoveUuid' => 'move-1']],
			]
		);

		$this->assertSame(expected: 'val-9', actual: $lookup->valuationIdFor(grnNumber: 'GRN-2026-001', grnLineId: 'line-a'));
		$this->assertSame(
			expected: [
				['schema' => 'StockMove', 'filters' => ['administrationId' => 'adm-1', 'movementNumber' => self::move(grn: 'GRN-2026-001', line: 'line-a')]],
				['schema' => 'InventoryValuation', 'filters' => ['administrationId' => 'adm-1', 'lastStockMoveUuid' => 'move-1']],
			],
			actual: $this->queries
		);
	}//end testAReceiptLineResolvesToTheValuationItsMoveLastTouched()

	/**
	 * A row that carries its uuid only in `@self`, or only an `id`, still resolves.
	 *
	 * @return void
	 */
	public function testTheIdIsReadFromSelfOrId(): void {
		$lookup = $this->lookup(
			rows: [
				'StockMove'          => [['@self' => ['uuid' => 'move-2'], 'administrationId' => 'adm-1', 'movementNumber' => self::move(grn: 'GRN-7', line: 'l1')]],
				'InventoryValuation' => [['id' => 'val-3', 'administrationId' => 'adm-1', 'lastStockMoveUuid' => 'move-2']],
			]
		);

		$this->assertSame(expected: 'val-3', actual: $lookup->valuationIdFor(grnNumber: 'GRN-7', grnLineId: 'l1'));
	}//end testTheIdIsReadFromSelfOrId()

	/**
	 * An empty receipt number or line id asks nothing of the register and finds no valuation.
	 *
	 * @return void
	 */
	public function testAnIncompleteReceiptLineQueriesNothing(): void {
		$lookup = $this->lookup(rows: []);

		$this->assertSame(expected: '', actual: $lookup->valuationIdFor(grnNumber: '', grnLineId: 'line-a'));
		$this->assertSame(expected: '', actual: $lookup->valuationIdFor(grnNumber: 'GRN-1', grnLineId: ''));
		$this->assertSame(expected: [], actual: $this->queries);
	}//end testAnIncompleteReceiptLineQueriesNothing()

	/**
	 * A receipt line with no stock move finds no valuation and does not look for one.
	 *
	 * @return void
	 */
	public function testNoStockMoveMeansNoValuation(): void {
		$lookup = $this->lookup(
			rows: ['InventoryValuation' => [['uuid' => 'val-9', 'administrationId' => 'adm-1', 'lastStockMoveUuid' => '']]]
		);

		$this->assertSame(expected: '', actual: $lookup->valuationIdFor(grnNumber: 'GRN-2026-001', grnLineId: 'line-a'));
		$this->assertCount(expectedCount: 1, haystack: $this->queries);
		$this->assertSame(expected: 'StockMove', actual: $this->queries[0]['schema']);
	}//end testNoStockMoveMeansNoValuation()

	/**
	 * A stock move without any id stops the lookup there, without asking for a valuation.
	 *
	 * @return void
	 */
	public function testAStockMoveWithoutAnIdFindsNothing(): void {
		$lookup = $this->lookup(
			rows: [
				'StockMove'          => [['administrationId' => 'adm-1', 'movementNumber' => self::move(grn: 'GRN-2026-001', line: 'line-a')]],
				'InventoryValuation' => [['uuid' => 'val-9', 'administrationId' => 'adm-1', 'lastStockMoveUuid' => '']],
			]
		);

		$this->assertSame(expected: '', actual: $lookup->valuationIdFor(grnNumber: 'GRN-2026-001', grnLineId: 'line-a'));
		$this->assertCount(expectedCount: 1, haystack: $this->queries);
	}//end testAStockMoveWithoutAnIdFindsNothing()

	/**
	 * A stock move of another administration is not used, so the line finds no valuation.
	 *
	 * @return void
	 */
	public function testAMoveOfAnotherAdministrationIsNotUsed(): void {
		$lookup = $this->lookup(
			rows: [
				'StockMove'          => [['uuid' => 'move-1', 'administrationId' => 'adm-2', 'movementNumber' => self::move(grn: 'GRN-2026-001', line: 'line-a')]],
				'InventoryValuation' => [['uuid' => 'val-9', 'administrationId' => 'adm-2', 'lastStockMoveUuid' => 'move-1']],
			]
		);

		$this->assertSame(expected: '', actual: $lookup->valuationIdFor(grnNumber: 'GRN-2026-001', grnLineId: 'line-a'));
	}//end testAMoveOfAnotherAdministrationIsNotUsed()

	/**
	 * A stock move that no valuation points at gives an empty valuation id.
	 *
	 * @return void
	 */
	public function testAMoveWithoutValuationGivesNoValuation(): void {
		$lookup = $this->lookup(
			rows: ['StockMove' => [['uuid' => 'move-1', 'administrationId' => 'adm-1', 'movementNumber' => self::move(grn: 'GRN-2026-001', line: 'line-a')]]]
		);

		$this->assertSame(expected: '', actual: $lookup->valuationIdFor(grnNumber: 'GRN-2026-001', grnLineId: 'line-a'));
		$this->assertCount(expectedCount: 2, haystack: $this->queries);
	}//end testAMoveWithoutValuationGivesNoValuation()
}//end class
