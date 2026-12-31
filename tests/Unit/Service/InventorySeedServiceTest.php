<?php

/**
 * Unit tests for InventorySeedService.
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
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\Shillinq\Service\InventorySeedService;
use OCA\Shillinq\Service\Seed\SeedImport;
use OCA\Shillinq\Service\Seed\SeedImporter;
use OCA\Shillinq\Service\SettingsService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Early returns and dedup keys of the inventory seeders.
 */
#[CoversClass(\OCA\Shillinq\Service\InventorySeedService::class)]
#[UsesClass(\OCA\Shillinq\Service\Seed\SeedImport::class)]
#[UsesClass(\OCA\Shillinq\Service\Seed\SeedMessages::class)]
final class InventorySeedServiceTest extends TestCase {

	/**
	 * Settings mock (OpenRegister available, administration configured).
	 *
	 * @var SettingsService&MockObject
	 */
	private SettingsService&MockObject $settings;

	/**
	 * Seed importer mock.
	 *
	 * @var SeedImporter&MockObject
	 */
	private SeedImporter&MockObject $importer;

	/**
	 * The service under test.
	 *
	 * @var InventorySeedService
	 */
	private InventorySeedService $service;

	/**
	 * Wire the service to mocks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->settings = $this->createMock(SettingsService::class);
		$this->settings->method('isOpenRegisterAvailable')->willReturn(true);
		$this->settings->method('getSettings')->willReturn(['administration_id' => 'adm-1']);
		$this->importer = $this->createMock(SeedImporter::class);
		$this->importer->method('nothingSeeded')->willReturnCallback(
			static fn (string $message): array => ['success' => true, 'nothing' => $message]
		);
		$this->service = new InventorySeedService(
			settings: $this->settings,
			importer: $this->importer,
			logger: $this->createMock(LoggerInterface::class),
		);
	}//end setUp()

	/**
	 * Every seeder answering from a seed file.
	 *
	 * @return array<string, array{0: string, 1: string, 2: string}>
	 */
	public static function fileSeeders(): array {
		return [
			'barcodes' => ['seedInventoryBarcodes', 'inventory-barcodes-demo.json', 'Seed file contains no barcodes, nothing to import.'],
			'lots' => ['seedInventoryLots', 'inventory-lots-demo.json', 'Seed file contains no lots, nothing to import.'],
			'valuations' => ['seedInventoryValuationExamples', 'inventory-valuation-examples.json', 'Seed file contains no valuations, nothing to import.'],
			'gl config' => ['seedInventoryGLConfig', 'inventory-gl-config-2026.json', 'No InventoryGLConfig entries in seed file.'],
		];
	}//end fileSeeders()

	/**
	 * Call a seeder; the administration-scoped ones get 'adm-1'.
	 *
	 * @param string $method The seeder method.
	 *
	 * @return array<string,mixed>
	 */
	private function seed(string $method): array {
		if ($method === 'seedInventoryBarcodes' || $method === 'seedInventoryLots') {
			return $this->service->{$method}();
		}

		return $this->service->{$method}('adm-1');
	}//end seed()

	/**
	 * A seed file the importer cannot read returns the importer's error as is.
	 *
	 * @param string $method The seeder method.
	 * @param string $file The seed file it reads.
	 * @param string $empty Its nothing-seeded message.
	 *
	 *
	 * @return void
	 */
	#[DataProvider('fileSeeders')]
	public function testUnreadableSeedFileReturnsTheImporterError(string $method, string $file, string $empty): void {
		$error = ['success' => false, 'message' => 'Seed file not found'];
		$this->importer->expects(self::once())->method('read')
			->with(self::identicalTo($file), self::anything())
			->willReturn(['error' => $error]);
		$this->importer->expects(self::never())->method('import');

		self::assertSame($error, $this->seed(method: $method));
	}//end testUnreadableSeedFileReturnsTheImporterError()

	/**
	 * A seed file without rows imports nothing.
	 *
	 * @param string $method The seeder method.
	 * @param string $file The seed file it reads.
	 * @param string $empty Its nothing-seeded message.
	 *
	 *
	 * @return void
	 */
	#[DataProvider('fileSeeders')]
	public function testEmptySeedFileSeedsNothing(string $method, string $file, string $empty): void {
		$this->importer->method('read')->willReturn(['data' => []]);
		$this->importer->expects(self::never())->method('import');

		self::assertSame(['success' => true, 'nothing' => $empty], $this->seed(method: $method));
	}//end testEmptySeedFileSeedsNothing()

	/**
	 * The valuation dedup key needs productId and warehouse; with both it
	 * pins the active valuation of the administration.
	 *
	 * @return void
	 */
	public function testValuationMatchKey(): void {
		$import = $this->captureImport();
		$this->importer->method('read')->willReturn(['data' => ['valuations' => [['productId' => 'p-1', 'warehouse' => 'AMS']]]]);

		self::assertSame(['seeded' => 1], $this->service->seedInventoryValuationExamples('adm-1'));
		self::assertSame('InventoryValuation', $import->value->schema);
		$match = $import->value->match;
		self::assertNull($match(['productId' => 'p-1']));
		self::assertNull($match(['warehouse' => 'AMS']));
		self::assertSame(
			['productId' => 'p-1', 'warehouse' => 'AMS', 'status' => 'active', 'administrationId' => 'adm-1'],
			$match(['productId' => 'p-1', 'warehouse' => 'AMS'])
		);
	}//end testValuationMatchKey()

	/**
	 * Barcodes are matched on barcode value and unit of measure, so a second run finds the first run's records.
	 *
	 * @spec openspec/specs/inventory-barcode-sku/spec.md#scenario-seed-data-is-idempotent
	 *
	 * @return void
	 */
	public function testBarcodeMatchKeyIsTheValueAndTheUnitOfMeasure(): void {
		$import = $this->captureImport();
		$this->importer->method('read')->willReturn(['data' => ['barcodes' => [['barcode' => '8710000000011', 'uomCode' => 'EA']]]]);

		self::assertSame(['seeded' => 1], $this->service->seedInventoryBarcodes());
		self::assertSame('Barcode', $import->value->schema);
		self::assertSame([['barcode' => '8710000000011', 'uomCode' => 'EA']], $import->value->rows);
		$match = $import->value->match;
		$record = ['barcode' => '8710000000011', 'uomCode' => 'EA', 'productSku' => 'SKU-1'];
		self::assertSame(['barcode' => '8710000000011', 'uomCode' => 'EA'], $match($record));
		self::assertNotSame($match(['barcode' => '8710000000011', 'uomCode' => 'EA']), $match(['barcode' => '8710000000011', 'uomCode' => 'CTN']));
	}//end testBarcodeMatchKeyIsTheValueAndTheUnitOfMeasure()

	/**
	 * The stock dedup key needs productSku and locationCode.
	 *
	 * @return void
	 */
	public function testStockMatchKey(): void {
		$import = $this->captureImport();

		self::assertSame(['seeded' => 1], $this->service->seedInventoryStockExamples('adm-1'));
		self::assertSame('InventoryStock', $import->value->schema);
		self::assertNotEmpty($import->value->rows);
		$match = $import->value->match;
		self::assertNull($match(['productSku' => 'SKU-1']));
		self::assertNull($match(['locationCode' => 'AMS-01']));
		self::assertSame(
			['administrationId' => 'adm-1', 'productSku' => 'SKU-1', 'locationCode' => 'AMS-01'],
			$match(['productSku' => 'SKU-1', 'locationCode' => 'AMS-01'])
		);
	}//end testStockMatchKey()

	/**
	 * Make import() record its SeedImport and answer ['seeded' => 1].
	 *
	 * @return \stdClass Holder whose ->value becomes the SeedImport.
	 */
	private function captureImport(): \stdClass {
		$holder = new \stdClass();
		$holder->value = null;
		$this->importer->expects(self::once())->method('import')->willReturnCallback(
			static function (SeedImport $import) use ($holder): array {
				$holder->value = $import;
				return ['seeded' => 1];
			}
		);

		return $holder;
	}//end captureImport()
}//end class
