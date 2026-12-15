<?php

/**
 * Faults of global functions called from the Service sub-namespaces.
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

use OCA\Shillinq\Service\Booking\TimezoneResolver;
use OCA\Shillinq\Service\Cbcr\CbcXsdSet;
use OCA\Shillinq\Service\Platform\CustomRecordTypeService;
use OCA\Shillinq\Service\RegisterLocation;
use OCA\Shillinq\Service\Seed\SeedImporter;
use OCA\Shillinq\Service\Treasury\FxRevaluationService;
use OCA\Shillinq\Service\Treasury\TreasuryRateService;
use OCA\Shillinq\Tests\Unit\Service\Cbcr\CbcXsdSetTest;
use OCA\Shillinq\Tests\Unit\Service\Support\InMemoryObjectServiceStub;
use OCA\Shillinq\Tests\Unit\Service\Support\ServiceFunctionShadow;
use OCP\IAppConfig;
use OCP\IConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * A global function that fails inside a Service sub-namespace takes the
 * class's own fallback instead of crashing or using the bad answer.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
#[CoversClass(SeedImporter::class)]
#[CoversClass(FxRevaluationService::class)]
#[CoversClass(CbcXsdSet::class)]
#[CoversClass(CustomRecordTypeService::class)]
#[CoversClass(TimezoneResolver::class)]
final class ServiceSubNamespaceFaultTailTest extends TestCase {

	/**
	 * A temporary folder the test removes.
	 *
	 * @var string
	 */
	private string $folder = '';

	/**
	 * Drop every override and the temporary folder.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		ServiceFunctionShadow::reset();
		if ($this->folder !== '') {
			$this->remove(path: $this->folder);
		}

		parent::tearDown();

	}//end tearDown()

	/**
	 * Remove a path recursively.
	 *
	 * @param string $path The path.
	 *
	 * @return void
	 */
	private function remove(string $path): void {
		if (is_dir($path) === true) {
			foreach (scandir($path) as $entry) {
				if ($entry !== '.' && $entry !== '..') {
					$this->remove(path: $path . '/' . $entry);
				}
			}

			rmdir($path);
			return;
		}

		unlink($path);

	}//end remove()

	/**
	 * Make the temporary folder.
	 *
	 * @return string
	 */
	private function folder(): string {
		$this->folder = sys_get_temp_dir() . '/shillinq-subns-' . bin2hex(random_bytes(4));
		mkdir($this->folder, 0777, true);
		return $this->folder;

	}//end folder()

	/**
	 * A seed file that exists but cannot be read fails as unreadable, by name.
	 *
	 * @return void
	 */
	public function testASeedFileThatCannotBeReadIsReportedUnreadable(): void {
		$fileName = 'rgs-to-bbv-mapping.json';
		self::assertFileExists(SeedImporter::SEED_DIR . $fileName);
		ServiceFunctionShadow::set(
			ServiceFunctionShadow::SEED,
			'file_get_contents',
			static fn (string $path, mixed ...$rest): string|false => str_ends_with($path, $fileName) === true ? false : \file_get_contents($path, ...$rest)
		);

		$importer = new SeedImporter(
			settings: $this->createStub(RegisterLocation::class),
			container: $this->createStub(ContainerInterface::class),
			logger: $this->createStub(LoggerInterface::class),
		);

		self::assertSame(
			['error' => ['success' => false, 'message' => 'Failed to read ' . $fileName]],
			$importer->read(fileName: $fileName)
		);
		self::assertSame(
			['error' => ['success' => false, 'message' => 'no read']],
			$importer->read(fileName: $fileName, messages: ['missing' => 'gone', 'unreadable' => 'no read', 'invalid' => 'bad'])
		);

	}//end testASeedFileThatCannotBeReadIsReportedUnreadable()

	/**
	 * A period whose month-start date cannot be built is skipped as invalid.
	 *
	 * @return void
	 */
	public function testAPeriodWhoseDateCannotBeBuiltIsSkipped(): void {
		ServiceFunctionShadow::set(
			ServiceFunctionShadow::TREASURY,
			'sprintf',
			static fn (string $format, mixed ...$args): string => $format === '%04d-%02d-01' ? 'not a date' : \sprintf($format, ...$args)
		);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::once())->method('warning')->with(
			'FxRevaluationService: invalid periodId — skipping revaluation',
			['periodId' => '2026-03']
		);
		$store = new InMemoryObjectServiceStub();

		$service = new FxRevaluationService(
			$this->createStub(IAppConfig::class),
			$this->createStub(TreasuryRateService::class),
			$logger,
			$store
		);

		self::assertSame(
			['postingCount' => 0, 'positionsEvaluated' => 0, 'functionalCurrency' => '', 'periodId' => '2026-03'],
			$service->reval('adm-1', '2026-03')
		);

	}//end testAPeriodWhoseDateCannotBeBuiltIsSkipped()

	/**
	 * A folder listing that fails gives the checksum of no files.
	 *
	 * @return void
	 */
	public function testAFailedListingChecksumsNoFiles(): void {
		$folder = $this->folder();
		file_put_contents($folder . '/' . CbcXsdSet::MAIN_XSD, CbcXsdSetTest::fixtureXsd());
		$set  = new CbcXsdSet($folder);
		$real = $set->checksum();

		ServiceFunctionShadow::set(ServiceFunctionShadow::CBCR, 'glob', static fn (string $pattern, int $flags = 0): array|false => false);

		self::assertSame(hash('sha256', ''), $set->checksum());
		self::assertNotSame($real, $set->checksum());

	}//end testAFailedListingChecksumsNoFiles()

	/**
	 * XML that does not load but leaves no libxml error is still refused as not well formed.
	 *
	 * @return void
	 */
	public function testXmlThatFailsWithoutAnErrorIsNotWellFormed(): void {
		$folder = $this->folder();
		file_put_contents($folder . '/' . CbcXsdSet::MAIN_XSD, CbcXsdSetTest::fixtureXsd());
		ServiceFunctionShadow::set(ServiceFunctionShadow::CBCR, 'libxml_get_errors', static fn (): array => []);

		$outcome = (new CbcXsdSet($folder))->validate('not xml');

		self::assertFalse($outcome['valid']);
		self::assertSame(
			[['line' => 0, 'element' => '', 'message' => 'The file is not well-formed XML.']],
			$outcome['errors']
		);

	}//end testXmlThatFailsWithoutAnErrorIsNotWellFormed()

	/**
	 * A register.d listing that fails leaves only the main register's schemas.
	 *
	 * @return void
	 */
	public function testAFailedRegisterDListingKeepsTheMainRegister(): void {
		$folder = $this->folder();
		mkdir($folder . '/register.d');
		file_put_contents($folder . '/shillinq_register.json', '{"components":{"schemas":{"Invoice":{}}}}');
		file_put_contents($folder . '/register.d/extra.json', '{"components":{"schemas":{"Extra":{}}}}');
		$service = fn (): CustomRecordTypeService => new CustomRecordTypeService(
			container: $this->createStub(ContainerInterface::class),
			registerLocation: $this->createStub(RegisterLocation::class),
			appConfig: $this->createStub(IAppConfig::class),
			logger: $this->createStub(LoggerInterface::class),
			settingsDir: $folder,
		);
		self::assertSame(['invoice', 'extra'], $service()->shippedSlugs());

		ServiceFunctionShadow::set(ServiceFunctionShadow::PLATFORM, 'glob', static fn (string $pattern, int $flags = 0): array|false => false);

		self::assertSame(['invoice'], $service()->shippedSlugs());

	}//end testAFailedRegisterDListingKeepsTheMainRegister()

	/**
	 * Without a user or valid server timezone the resolver answers UTC.
	 *
	 * @return void
	 */
	public function testAnInvalidServerTimezoneFallsBackToUtc(): void {
		$resolver = new TimezoneResolver($this->createStub(IConfig::class), $this->createStub(LoggerInterface::class));

		ServiceFunctionShadow::set(ServiceFunctionShadow::BOOKING, 'date_default_timezone_get', static fn (): string => 'Mars/Olympus_Mons');
		self::assertSame('UTC', $resolver->resolve(null));

		ServiceFunctionShadow::set(ServiceFunctionShadow::BOOKING, 'date_default_timezone_get', static fn (): string => '');
		self::assertSame('UTC', $resolver->resolve(''));

		ServiceFunctionShadow::set(ServiceFunctionShadow::BOOKING, 'date_default_timezone_get', static fn (): string => 'Europe/Amsterdam');
		self::assertSame('Europe/Amsterdam', $resolver->resolve(null));

	}//end testAnInvalidServerTimezoneFallsBackToUtc()
}//end class
