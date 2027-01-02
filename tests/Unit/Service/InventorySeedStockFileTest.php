<?php

/**
 * Stock seed files that are missing, unreadable or invalid.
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
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

require_once __DIR__ . '/Support/ServiceFunctionShadow.php';

use OCA\Shillinq\Service\InventorySeedService;
use OCA\Shillinq\Service\Seed\SeedImporter;
use OCA\Shillinq\Service\SettingsService;
use OCA\Shillinq\Tests\Unit\Service\Support\ServiceFunctionShadow;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Each of the three warehouse files that cannot be used is logged by name
 * and left out; with none left the stock seed imports nothing.
 *
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
#[CoversClass(\OCA\Shillinq\Service\InventorySeedService::class)]
final class InventorySeedStockFileTest extends TestCase {

	/**
	 * Drop the function overrides.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		ServiceFunctionShadow::reset();
		parent::tearDown();

	}//end tearDown()

	/**
	 * Seed the stock with a logger expecting one warning per warehouse file.
	 *
	 * @param string                    $message  The expected warning.
	 * @param callable(string): array   $context  The expected context of a file name.
	 *
	 * @return array<string,mixed> The seed result.
	 */
	private function seedExpectingWarnings(string $message, callable $context): array {
		$settings = $this->createMock(SettingsService::class);
		$settings->method('isOpenRegisterAvailable')->willReturn(true);
		$importer = $this->createMock(SeedImporter::class);
		$importer->expects(self::never())->method('import');
		$importer->expects(self::once())->method('nothingSeeded')
			->with('No InventoryStock seed rows found.')
			->willReturn(['success' => true, 'seeded' => 0]);

		$logged = [];
		$logger = $this->createMock(LoggerInterface::class);
		$logger->method('warning')->willReturnCallback(
			static function (string $msg, array $ctx) use (&$logged): void {
				$logged[] = [$msg, $ctx];
			}
		);

		$service = new InventorySeedService(settings: $settings, importer: $importer, logger: $logger);
		$result = $service->seedInventoryStockExamples('adm-1');

		$expected = [];
		foreach (['stock-amsterdam.json', 'stock-rotterdam.json', 'stock-utrecht.json'] as $file) {
			$expected[] = [$message, $context($file)];
		}

		self::assertSame($expected, $logged);
		return $result;

	}//end seedExpectingWarnings()

	/**
	 * Missing files are skipped and nothing is seeded.
	 *
	 * @return void
	 */
	public function testMissingFilesSeedNothing(): void {
		ServiceFunctionShadow::set(ServiceFunctionShadow::SERVICE, 'file_exists', static fn (string $path): bool => str_contains($path, '/stock-') === false && \file_exists($path));

		$result = $this->seedExpectingWarnings(
			'Shillinq: InventoryStock seed file missing, skipping',
			static fn (string $file): array => ['file' => $file]
		);

		self::assertSame(['success' => true, 'seeded' => 0], $result);

	}//end testMissingFilesSeedNothing()

	/**
	 * Unreadable files are skipped.
	 *
	 * @return void
	 */
	public function testUnreadableFilesAreSkipped(): void {
		ServiceFunctionShadow::set(ServiceFunctionShadow::SERVICE, 'file_get_contents', static fn (string $path, mixed ...$rest): string|false => str_contains($path, '/stock-') === true ? false : \file_get_contents($path, ...$rest));

		$this->seedExpectingWarnings(
			'Shillinq: failed to read InventoryStock seed file',
			static fn (string $file): array => ['file' => $file]
		);

	}//end testUnreadableFilesAreSkipped()

	/**
	 * Files that are not JSON are skipped with the parse error.
	 *
	 * @return void
	 */
	public function testInvalidJsonFilesAreSkipped(): void {
		ServiceFunctionShadow::set(ServiceFunctionShadow::SERVICE, 'file_get_contents', static fn (string $path, mixed ...$rest): string|false => str_contains($path, '/stock-') === true ? '{not json' : \file_get_contents($path, ...$rest));

		$this->seedExpectingWarnings(
			'Shillinq: failed to parse InventoryStock seed file',
			static fn (string $file): array => ['file' => $file, 'error' => 'Syntax error']
		);

	}//end testInvalidJsonFilesAreSkipped()
}//end class
