<?php

/**
 * Scenarios of inventory-barcode-sku about the demo barcodes and their re-seeding.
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
 * @spec openspec/specs/inventory-barcode-sku/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Scenario;

use OCA\Shillinq\Service\InventorySeedService;
use OCA\Shillinq\Service\RegisterLocation;
use OCA\Shillinq\Service\Seed\SeedImporter;
use OCA\Shillinq\Service\SettingsService;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Seeds the real barcode file twice into an in-memory object store.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
final class InventoryBarcodeSeedScenariosTest extends TestCase {

	/**
	 * An object store that answers findAll() from what saveObject() was given.
	 *
	 * @return object
	 */
	private function store(): object {
		return new class() {

			/** @var array<int, array<string, mixed>> */
			public array $objects = [];

			/** @var string */
			public string $schema = '';

			/**
			 * @param string $register The register.
			 *
			 * @return static
			 */
			public function setRegister(string $register): static {
				return $this;
			}

			/**
			 * @param string $schema The schema.
			 *
			 * @return static
			 */
			public function setSchema(string $schema): static {
				$this->schema = $schema;
				return $this;
			}

			/**
			 * @param array<string, mixed> $query The query holding the filters.
			 *
			 * @return array<int, array<string, mixed>>
			 */
			public function findAll(array $query): array {
				return array_values(
					array_filter(
						$this->objects,
						static function (array $object) use ($query): bool {
							foreach ($query['filters'] as $field => $value) {
								if (($object[$field] ?? null) !== $value) {
									return false;
								}
							}

							return true;
						}
					)
				);
			}

			/**
			 * @param array<string, mixed> $object  The object to store.
			 * @param mixed                $options The save options.
			 *
			 * @return void
			 */
			public function saveObject(array $object, mixed $options): void {
				$this->objects[] = $object;
			}
		};
	}//end store()

	/**
	 * The seed service wired to the real importer and the given store.
	 *
	 * @param object $store The object store.
	 *
	 * @return InventorySeedService
	 */
	private function service(object $store): InventorySeedService {
		$location = $this->createStub(RegisterLocation::class);
		$location->method('getRegisterSlug')->willReturn('shillinq');
		$container = $this->createStub(ContainerInterface::class);
		$container->method('get')->willReturn($store);
		$logger = $this->createStub(LoggerInterface::class);
		$settings = $this->createStub(SettingsService::class);
		$settings->method('isOpenRegisterAvailable')->willReturn(true);

		return new InventorySeedService(
			settings: $settings,
			importer: new SeedImporter(settings: $location, container: $container, logger: $logger),
			logger: $logger,
		);
	}//end service()

	/**
	 * A first install creates the five example barcodes of the seed file.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/inventory-barcode-sku/spec.md#scenario-demo-data-is-loaded-on-installation
	 */
	public function testTheRepairStepCreatesTheFiveExampleBarcodes(): void {
		$store = $this->store();

		$result = $this->service(store: $store)->seedInventoryBarcodes();

		self::assertTrue($result['success']);
		self::assertSame(5, $result['seeded']);
		self::assertSame(0, $result['skipped']);
		self::assertCount(5, $store->objects);
		self::assertSame('Barcode', $store->schema);
		self::assertEqualsCanonicalizing(
			['5410317126589', '15410317126586', '00123456789123456789', 'OLD-VIT-001', '012345678912'],
			array_column($store->objects, 'barcode')
		);
	}//end testTheRepairStepCreatesTheFiveExampleBarcodes()

	/**
	 * Running the repair step again creates no duplicate, and keeps an operator's edit.
	 *
	 * @return void
	 */
	public function testSeedingAgainCreatesNoDuplicateBarcode(): void {
		$store = $this->store();
		$service = $this->service(store: $store);
		$service->seedInventoryBarcodes();
		$store->objects[0]['notes'] = 'Edited by the warehouse manager';

		$second = $service->seedInventoryBarcodes();

		self::assertTrue($second['success']);
		self::assertSame(0, $second['seeded']);
		self::assertSame(5, $second['skipped']);
		self::assertCount(5, $store->objects);
		self::assertSame('Edited by the warehouse manager', $store->objects[0]['notes']);
	}//end testSeedingAgainCreatesNoDuplicateBarcode()

	/**
	 * The same barcode value in another unit of measure counts as a new barcode.
	 *
	 * @return void
	 */
	public function testTheSameBarcodeInAnotherUnitIsNotSkipped(): void {
		$store = $this->store();
		$service = $this->service(store: $store);
		$service->seedInventoryBarcodes();
		$store->objects[0]['uomCode'] = 'CA';

		$again = $service->seedInventoryBarcodes();

		self::assertSame(1, $again['seeded']);
		self::assertSame(4, $again['skipped']);
		self::assertCount(6, $store->objects);
	}//end testTheSameBarcodeInAnotherUnitIsNotSkipped()
}//end class
