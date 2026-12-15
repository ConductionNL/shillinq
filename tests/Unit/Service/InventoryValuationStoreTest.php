<?php

/**
 * Unit tests for InventoryValuationStore::toArray().
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/inventory-valuation-fifo-avg/spec.md#req-inv-005-each-item-shall-have-exactly-one-active-inventoryvaluation-per-warehouse
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\Shillinq\Service\InventoryValuationStore;
use OCA\Shillinq\Tests\Unit\Service\Support\InMemoryObjectServiceStub;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Rows arrive as arrays, serialisable entities or getObject() entities.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
#[CoversClass(InventoryValuationStore::class)]
final class InventoryValuationStoreTest extends TestCase {

	/**
	 * The store under test.
	 *
	 * @return InventoryValuationStore
	 */
	private function store(): InventoryValuationStore {
		return new InventoryValuationStore(new InMemoryObjectServiceStub(), 'FifoValuationService');
	}//end store()

	/**
	 * An entity without jsonSerialize() is read through getObject(); a non-array payload is empty.
	 *
	 * @return void
	 */
	public function testEntityShapes(): void {
		$withObject = new class () {
			/**
			 * The payload.
			 *
			 * @return array<string,mixed>
			 */
			public function getObject(): array {
				return ['id' => 'iv-1'];
			}//end getObject()
		};
		$serialisesScalar = new class () {
			/**
			 * Not an array.
			 *
			 * @return string
			 */
			public function jsonSerialize(): string {
				return 'iv-2';
			}//end jsonSerialize()
		};

		self::assertSame(['id' => 'iv-1'], $this->store()->toArray($withObject));
		self::assertSame([], $this->store()->toArray($serialisesScalar));
		self::assertSame(['id' => 'iv-3'], $this->store()->toArray(['id' => 'iv-3']));
	}//end testEntityShapes()

	/**
	 * Anything else is refused, naming the owning service.
	 *
	 * @return void
	 */
	public function testUnsupportedRowIsRefused(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('FifoValuationService: unsupported row type from ObjectService');

		$this->store()->toArray('iv-4');
	}//end testUnsupportedRowIsRefused()
}//end class
