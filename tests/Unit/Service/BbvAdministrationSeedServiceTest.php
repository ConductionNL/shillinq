<?php

/**
 * Seed-file refusals and dedup keys of BbvAdministrationSeedService.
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

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Shillinq\Service\BbvAdministrationSeedService;
use OCA\Shillinq\Service\RegisterLocation;
use OCA\Shillinq\Service\Seed\SeedImporter;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;

/**
 * A missing or empty seed file is reported, an unnumbered record is skipped,
 * and a row without its dedup key never matches.
 */
#[CoversClass(\OCA\Shillinq\Service\BbvAdministrationSeedService::class)]
// phpcs:disable CustomSniffs.Functions.NamedParameters
final class BbvAdministrationSeedServiceTest extends TestCase {

	/**
	 * Importer mock.
	 *
	 * @var SeedImporter&MockObject
	 */
	private SeedImporter&MockObject $importer;

	/**
	 * Build the service over an importer reading the given file answer.
	 *
	 * @param array<string,mixed> $file What SeedImporter::read() answers.
	 *
	 * @return BbvAdministrationSeedService
	 */
	private function service(array $file): BbvAdministrationSeedService {
		$settings = $this->createMock(RegisterLocation::class);
		$settings->method('isOpenRegisterAvailable')->willReturn(true);
		$settings->method('getRegisterSlug')->willReturn('shillinq');
		$this->importer = $this->createMock(SeedImporter::class);
		$this->importer->method('read')->willReturn($file);
		$this->importer->method('failed')->willReturnCallback(static fn (string $message): array => ['success' => false, 'message' => $message]);
		$this->importer->method('nothingSeeded')->willReturnCallback(static fn (string $message): array => ['success' => true, 'message' => $message, 'seeded' => 0]);

		return new BbvAdministrationSeedService($settings, $this->importer, $this->createMock(IAppConfig::class), $this->createMock(LoggerInterface::class));
	}//end service()

	/**
	 * Every seeder returns the importer's missing-file error unchanged.
	 *
	 * @return void
	 */
	public function testAMissingSeedFileIsReported(): void {
		$error = ['success' => false, 'message' => 'seed file missing'];
		$service = $this->service(['error' => $error]);

		self::assertSame($error, $service->seedBbvAccountMappings('adm-1', 'municipality'));
		self::assertSame($error, $service->seedBbvProgrammes('adm-1'));
		self::assertSame($error, $service->seedBudgetBbvMappings('adm-1'));
	}//end testAMissingSeedFileIsReported()

	/**
	 * A demo file without programmes or mappings seeds nothing.
	 *
	 * @return void
	 */
	public function testAnEmptyDemoFileSeedsNothing(): void {
		$service = $this->service(['data' => []]);

		self::assertSame('Seed file contains no programmes, nothing to import.', $service->seedBbvProgrammes('adm-1')['message']);
		self::assertSame('Seed file contains no mappings, nothing to import.', $service->seedBudgetBbvMappings('adm-1')['message']);
	}//end testAnEmptyDemoFileSeedsNothing()

	/**
	 * A mapping record without an account number is skipped, not saved.
	 *
	 * @return void
	 */
	public function testAMappingFileWithoutRecordsFails(): void {
		$service = $this->service(['data' => ['records' => []]]);

		self::assertSame(['success' => false, 'message' => 'Seed file contains no records.'], $service->seedBbvAccountMappings('adm-1', 'municipality'));
		self::assertSame(['success' => false, 'message' => 'Seed file contains no records.'], $service->seedBbvAccountMappings('adm-1', 'waterschap'));
	}//end testAMappingFileWithoutRecordsFails()

	public function testAnUnnumberedMappingRecordIsSkipped(): void {
		$service = $this->service(['data' => ['records' => [['bbvTaakveld' => '0.1'], ['accountNumber' => '4000', 'bbvTaakveld' => '0.2']]]]);
		$store = new class {

			/**
			 * Saved rows.
			 *
			 * @var array<int,array<string,mixed>>
			 */
			public array $saved = [];

			/**
			 * Fluent.
			 *
			 * @param string $register Register.
			 *
			 * @return static
			 */
			public function setRegister(string $register): static {
				return $this;
			}

			/**
			 * Fluent.
			 *
			 * @param string $schema Schema.
			 *
			 * @return static
			 */
			public function setSchema(string $schema): static {
				return $this;
			}

			/**
			 * No existing rows.
			 *
			 * @param array<string,mixed> $config Query.
			 *
			 * @return array<int,mixed>
			 */
			public function findAll(array $config): array {
				return [];
			}

			/**
			 * Record the save.
			 *
			 * @param array<string,mixed> $object  Row.
			 * @param ObjectSaveOptions   $options Options.
			 *
			 * @return array<string,mixed>
			 */
			public function saveObject(array $object, ObjectSaveOptions $options): array {
				$this->saved[] = $object;
				return $object;
			}
		};
		$this->importer->method('objectService')->willReturn($store);

		$result = $service->seedBbvAccountMappings('adm-1', 'municipality');

		self::assertSame(['success' => true, 'seeded' => 1, 'skipped' => 0], $result);
		self::assertSame(['4000'], array_column($store->saved, 'accountNumber'));
	}//end testAnUnnumberedMappingRecordIsSkipped()

	/**
	 * A programme or budget mapping missing part of its dedup key yields no
	 * lookup filter.
	 *
	 * @return void
	 */
	public function testRowsWithoutTheirDedupKeyDoNotMatch(): void {
		$service = $this->service([]);

		$programme = (new ReflectionMethod($service, 'programmeMatch'))->invoke($service, 'adm-1');
		self::assertNull($programme(['programmeCode' => '1.1.1']));
		self::assertNull($programme(['fiscalYear' => 2026]));

		$mapping = (new ReflectionMethod($service, 'budgetMappingMatch'))->invoke($service, 'adm-1');
		self::assertNull($mapping(['glAccountNumber' => '4000', 'programmeCode' => '1.1.1']));
	}//end testRowsWithoutTheirDedupKeyDoNotMatch()
}//end class
