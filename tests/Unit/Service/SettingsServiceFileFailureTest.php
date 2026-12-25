<?php

/**
 * File-failure unit tests for SettingsService.
 *
 * Covers what SettingsService does when a bundled seed, register or manifest
 * file is missing, unreadable or invalid JSON, and when a register fragment
 * is unusable. The files live at paths fixed by `__DIR__`, so the failures are
 * staged through ServiceFunctionShadow's namespaced filesystem functions.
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

require_once __DIR__ . '/Support/ServiceFunctionShadow.php';

use OCA\Shillinq\Service\RegisterLocation;
use OCA\Shillinq\Service\Seed\SeedImport;
use OCA\Shillinq\Service\Seed\SeedImporter;
use OCA\Shillinq\Service\Seed\SeedMessages;
use OCA\Shillinq\Service\SettingsService;
use OCA\Shillinq\Tests\Unit\Service\Support\InMemoryObjectServiceStub;
use OCA\Shillinq\Tests\Unit\Service\Support\ServiceFunctionShadow;
use OCA\Shillinq\Util\ObjectIdentifier;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * SettingsService file-failure tests.
 */
#[CoversClass(SettingsService::class)]
#[UsesClass(RegisterLocation::class)]
#[UsesClass(\OCA\Shillinq\Service\OpenRegisterAppImport::class)]
#[UsesClass(SeedImporter::class)]
#[UsesClass(SeedImport::class)]
#[UsesClass(SeedMessages::class)]
#[UsesClass(ObjectIdentifier::class)]
#[UsesClass(\OCA\Shillinq\Support\RegisterSlug::class)]
final class SettingsServiceFileFailureTest extends TestCase {

	/**
	 * Drop every filesystem override.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		ServiceFunctionShadow::reset();
		parent::tearDown();

	}//end tearDown()

	/**
	 * Build the service.
	 *
	 * @param object|null          $objectService What the container hands out as ObjectService.
	 * @param LoggerInterface|null $logger        Optional logger mock.
	 * @param object|null          $configService What the container hands out as ConfigurationService.
	 * @param IAppConfig|null      $appConfig     Optional app config double.
	 *
	 * @return SettingsService
	 */
	private function makeService(
		?object $objectService = null,
		?LoggerInterface $logger = null,
		?object $configService = null,
		?IAppConfig $appConfig = null,
	): SettingsService {
		if ($appConfig === null) {
			$appConfig = $this->createStub(IAppConfig::class);
			$appConfig->method('getValueString')->willReturnCallback(
				static fn (string $app, string $key, string $default = ''): string => $default
			);
		}

		$appManager = $this->createStub(IAppManager::class);
		$appManager->method('isInstalled')->willReturn(true);

		$container = $this->createStub(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $id) use ($objectService, $configService): ?object {
				if ($id === 'OCA\OpenRegister\Service\ConfigurationService') {
					return $configService;
				}

				return $objectService;
			}
		);

		$user = $this->createStub(IUser::class);
		$user->method('getUID')->willReturn('admin');
		$userSession = $this->createStub(IUserSession::class);
		$userSession->method('getUser')->willReturn($user);

		return new SettingsService(
			appConfig: $appConfig,
			registerLocation: new RegisterLocation(appConfig: $appConfig, appManager: $appManager),
			container: $container,
			groupManager: $this->createStub(IGroupManager::class),
			userSession: $userSession,
			logger: ($logger ?? $this->createStub(LoggerInterface::class)),
		);

	}//end makeService()

	/**
	 * Make one function in one namespace fail for paths ending in $suffix.
	 *
	 * @param string $namespace ServiceFunctionShadow namespace key.
	 * @param string $function  'file_exists' or 'file_get_contents'.
	 * @param string $suffix    Path suffix the failure applies to.
	 * @param mixed  $answer    What the call returns for a matching path.
	 *
	 * @return void
	 */
	private function failFor(string $namespace, string $function, string $suffix, mixed $answer): void {
		ServiceFunctionShadow::set(
			$namespace,
			$function,
			static function (string $path, mixed ...$rest) use ($function, $suffix, $answer): mixed {
				if (str_ends_with($path, $suffix) === true) {
					return $answer;
				}

				return ('\\' . $function)($path, ...$rest);
			}
		);

	}//end failFor()

	/**
	 * Each read failure of an RGS seed file, with the result it returns.
	 *
	 * @return array<string,array{0: string, 1: mixed, 2: array<string,mixed>}>
	 */
	public static function rgsSeedFailures(): array {
		return [
			'missing'    => ['file_exists', false, ['success' => false, 'message' => 'Seed file not found: rgs-3.5-mkb.json']],
			'unreadable' => ['file_get_contents', false, ['success' => false, 'message' => 'Failed to read seed file.']],
			'invalid'    => ['file_get_contents', '{broken', ['success' => false, 'message' => 'Failed to parse seed file: Syntax error']],
			'no accounts' => ['file_get_contents', '{"accounts": []}', ['success' => false, 'message' => 'Seed file contains no accounts.']],
		];

	}//end rgsSeedFailures()

	/**
	 * An unusable RGS seed file is reported and nothing is imported.
	 *
	 * @param string              $function The failing function.
	 * @param mixed               $answer   What it returns for the seed file.
	 * @param array<string,mixed> $expected The expected result.
	 *
	 * @return void
	 */
	#[DataProvider('rgsSeedFailures')]
	public function testRgsSeedFileFailureIsReported(string $function, mixed $answer, array $expected): void {
		$this->failFor(namespace: ServiceFunctionShadow::SERVICE, function: $function, suffix: 'seeds/rgs-3.5-mkb.json', answer: $answer);
		$os = new InMemoryObjectServiceStub();

		$result = $this->makeService(objectService: $os)->seedRgsTemplate(templateVariant: 'mkb', administrationId: 'ADM-001');

		self::assertSame($expected, $result);
		self::assertSame([], $os->saved);

	}//end testRgsSeedFileFailureIsReported()

	/**
	 * A missing RGS seed file is logged with its path.
	 *
	 * @return void
	 */
	public function testMissingRgsSeedFileIsLogged(): void {
		$this->failFor(namespace: ServiceFunctionShadow::SERVICE, function: 'file_exists', suffix: 'seeds/rgs-bbv.json', answer: false);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with(
			$this->callback(
				static fn (string $m): bool => str_starts_with($m, 'Shillinq: seed file not found at ')
					&& str_ends_with($m, '/../Settings/seeds/rgs-bbv.json')
			)
		);

		$result = $this->makeService(logger: $logger)->seedRgsTemplate(templateVariant: 'bbv', administrationId: 'ADM-001');

		self::assertSame(['success' => false, 'message' => 'Seed file not found: rgs-bbv.json'], $result);

	}//end testMissingRgsSeedFileIsLogged()

	/**
	 * Each way the default-administration seed can be unreadable for the code lookup.
	 *
	 * @return array<string,array{0: string, 1: mixed}>
	 */
	public static function defaultAdministrationCodeFailures(): array {
		return [
			'missing'      => ['file_exists', false],
			'unreadable'   => ['file_get_contents', false],
			'invalid JSON' => ['file_get_contents', 'not json'],
		];

	}//end defaultAdministrationCodeFailures()

	/**
	 * When the administrationCode cannot be read back, the seed still
	 * succeeds but no membership is granted.
	 *
	 * @param string $function The failing function.
	 * @param mixed  $answer   What it returns for the seed file.
	 *
	 * @return void
	 */
	#[DataProvider('defaultAdministrationCodeFailures')]
	public function testUnreadableDefaultAdministrationCodeGrantsNothing(string $function, mixed $answer): void {
		// Only SettingsService's own lookup fails; SeedImporter reads the file for real.
		$this->failFor(namespace: ServiceFunctionShadow::SERVICE, function: $function, suffix: 'administraties/default.json', answer: $answer);
		$os = new InMemoryObjectServiceStub();

		$result = $this->makeService(objectService: $os)->seedDefaultAdministration();

		self::assertTrue($result['success']);
		self::assertSame(1, $result['seeded']);
		self::assertSame('', $result['administrationCode']);
		self::assertSame(['granted' => false, 'reason' => 'no administrationCode'], $result['membership']);
		$schemas = array_column($os->saved, 'schema');
		self::assertNotContains('AdministrationMembership', $schemas);

	}//end testUnreadableDefaultAdministrationCodeGrantsNothing()

	/**
	 * A generic seed file the importer cannot read is reported as-is.
	 *
	 * @return void
	 */
	public function testGenericSeedReadErrorIsReturned(): void {
		$this->failFor(namespace: ServiceFunctionShadow::SEED, function: 'file_exists', suffix: 'rj-270-stages.json', answer: false);
		$os = new InMemoryObjectServiceStub();

		$result = $this->makeService(objectService: $os)->seedRj270Stages();

		self::assertSame(['success' => false, 'message' => 'Seed file not found: rj-270-stages.json'], $result);
		self::assertSame([], $os->saved);

	}//end testGenericSeedReadErrorIsReturned()

	/**
	 * A generic seed file without its items key is refused.
	 *
	 * @return void
	 */
	public function testGenericSeedWithoutItemsIsRefused(): void {
		$this->failFor(namespace: ServiceFunctionShadow::SEED, function: 'file_get_contents', suffix: 'btw-tariffs-2026.json', answer: '{"tariffs": []}');

		$result = $this->makeService(objectService: new InMemoryObjectServiceStub())->seedBtwTariffs();

		self::assertSame(['success' => false, 'message' => 'Seed file btw-tariffs-2026.json contains no tariffs.'], $result);

	}//end testGenericSeedWithoutItemsIsRefused()

	/**
	 * Each read failure of the fixed-assets demo seed, with the result it returns.
	 *
	 * @return array<string,array{0: string, 1: mixed, 2: array<string,mixed>}>
	 */
	public static function fixedAssetsSeedFailures(): array {
		return [
			'missing'    => ['file_exists', false, ['success' => false, 'message' => 'Seed file not found: fixed-assets-demo.json']],
			'unreadable' => ['file_get_contents', false, ['success' => false, 'message' => 'Failed to read fixed-assets-demo.json']],
			'invalid'    => ['file_get_contents', '[', ['success' => false, 'message' => 'Failed to parse fixed-assets-demo.json: Syntax error']],
		];

	}//end fixedAssetsSeedFailures()

	/**
	 * An unusable fixed-assets demo seed is reported and nothing is written.
	 *
	 * @param string              $function The failing function.
	 * @param mixed               $answer   What it returns for the seed file.
	 * @param array<string,mixed> $expected The expected result.
	 *
	 * @return void
	 */
	#[DataProvider('fixedAssetsSeedFailures')]
	public function testFixedAssetsSeedFileFailureIsReported(string $function, mixed $answer, array $expected): void {
		$this->failFor(namespace: ServiceFunctionShadow::SERVICE, function: $function, suffix: 'seeds/fixed-assets-demo.json', answer: $answer);
		$os = new InMemoryObjectServiceStub();

		$result = $this->makeService(objectService: $os)->seedFixedAssetsDemo(administrationId: 'ADM-001');

		self::assertSame($expected, $result);
		self::assertSame([], $os->saved);

	}//end testFixedAssetsSeedFileFailureIsReported()

	/**
	 * A ConfigurationService stand-in recording what importFromApp() received.
	 *
	 * @return object
	 */
	private function recordingConfigService(): object {
		return new class {
			/**
			 * Arguments of the last importFromApp() call, or null when never called.
			 *
			 * @var array<string,mixed>|null
			 */
			public ?array $lastCall = null;

			/**
			 * Mirror of ConfigurationService::importFromApp().
			 *
			 * @param string              $appId   App id.
			 * @param array<string,mixed> $data    Configuration.
			 * @param string              $version Version.
			 * @param bool                $force   Force flag.
			 *
			 * @return array<string,mixed>
			 */
			public function importFromApp(string $appId, array $data, string $version, bool $force): array {
				$this->lastCall = ['data' => $data, 'version' => $version];
				return ['version' => $version];
			}
		};

	}//end recordingConfigService()

	/**
	 * Each read failure of shillinq_register.json, with its message and log line.
	 *
	 * @return array<string,array{0: string, 1: mixed, 2: string, 3: string}>
	 */
	public static function registerConfigFailures(): array {
		return [
			'missing'    => ['file_exists', false, 'Configuration file shillinq_register.json not found.', 'Shillinq: shillinq_register.json not found at '],
			'unreadable' => ['file_get_contents', false, 'Failed to read configuration file.', 'Shillinq: failed to read shillinq_register.json'],
			'invalid'    => ['file_get_contents', '{"info":', 'Failed to parse configuration file: Syntax error', 'Shillinq: failed to parse shillinq_register.json: Syntax error'],
		];

	}//end registerConfigFailures()

	/**
	 * An unusable register configuration is logged, reported and never imported.
	 *
	 * @param string $function The failing function.
	 * @param mixed  $answer   What it returns for the register file.
	 * @param string $message  The expected result message.
	 * @param string $logStart The expected start of the error log line.
	 *
	 * @return void
	 */
	#[DataProvider('registerConfigFailures')]
	public function testRegisterConfigFailureIsReported(string $function, mixed $answer, string $message, string $logStart): void {
		$this->failFor(namespace: ServiceFunctionShadow::SERVICE, function: $function, suffix: 'Settings/shillinq_register.json', answer: $answer);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with(
			$this->callback(static fn (string $m): bool => str_starts_with($m, $logStart))
		);
		$config = $this->recordingConfigService();

		$result = $this->makeService(logger: $logger, configService: $config)->loadConfiguration();

		self::assertSame(['success' => false, 'message' => $message], $result);
		self::assertNull($config->lastCall);

	}//end testRegisterConfigFailureIsReported()

	/**
	 * Unreadable and malformed register fragments are skipped (the malformed
	 * one with a warning); only usable fragments are merged and signed into the version.
	 *
	 * @return void
	 */
	public function testUnusableRegisterFragmentsAreSkipped(): void {
		$good = '{"components":{"schemas":{"ShadowProbe":{"type":"object"}}}}';
		$also = '{"components":{"schemas":{"ShadowProbe":{"title":"Probe"}}}}';
		ServiceFunctionShadow::set(
			ServiceFunctionShadow::SERVICE,
			'glob',
			static fn (string $pattern): array => [
				dirname($pattern) . '/b-unreadable.json',
				dirname($pattern) . '/c-good.json',
				dirname($pattern) . '/a-malformed.json',
				dirname($pattern) . '/d-also.json',
			]
		);
		ServiceFunctionShadow::set(
			ServiceFunctionShadow::SERVICE,
			'file_get_contents',
			static function (string $path) use ($good, $also): string|false {
				return match (basename($path)) {
					'b-unreadable.json' => false,
					'a-malformed.json' => '{oops',
					'c-good.json' => $good,
					'd-also.json' => $also,
					default => \file_get_contents($path),
				};
			}
		);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')
			->with('Shillinq: skipping malformed register fragment a-malformed.json: Syntax error');
		$config = $this->recordingConfigService();

		$result = $this->makeService(logger: $logger, configService: $config)->loadConfiguration();

		self::assertTrue($result['success']);
		$base = json_decode((string)\file_get_contents(__DIR__ . '/../../../lib/Settings/shillinq_register.json'), true);
		$expectedVersion = $base['info']['version'] . '+frag.' . substr(md5('c-good.json:' . md5($good) . ';d-also.json:' . md5($also) . ';'), 0, 8);
		self::assertSame($expectedVersion, $config->lastCall['version']);
		self::assertSame(
			['type' => 'object', 'title' => 'Probe'],
			$config->lastCall['data']['components']['schemas']['ShadowProbe']
		);

	}//end testUnusableRegisterFragmentsAreSkipped()

	/**
	 * Without a register.d directory the base version is used unsigned.
	 *
	 * @return void
	 */
	public function testMissingFragmentDirectoryKeepsBaseVersion(): void {
		$this->failFor(namespace: ServiceFunctionShadow::SERVICE, function: 'is_dir', suffix: 'Settings/register.d', answer: false);
		$config = $this->recordingConfigService();

		$this->makeService(configService: $config)->loadConfiguration();

		$base = json_decode((string)\file_get_contents(__DIR__ . '/../../../lib/Settings/shillinq_register.json'), true);
		self::assertSame($base['info']['version'], $config->lastCall['version']);
		self::assertSame($base, $config->lastCall['data']);

	}//end testMissingFragmentDirectoryKeepsBaseVersion()

	/**
	 * Unusable statement manifests are skipped with a warning; the usable one is still stored.
	 *
	 * @return void
	 */
	public function testUnusableStatementManifestsAreSkipped(): void {
		ServiceFunctionShadow::set(
			ServiceFunctionShadow::SERVICE,
			'file_get_contents',
			static function (string $path): string|false {
				return match (basename($path)) {
					'rj270-pl.json' => false,
					'rj270-cash-flow.json' => '{"_meta":',
					default => \file_get_contents($path),
				};
			}
		);
		ServiceFunctionShadow::set(ServiceFunctionShadow::SERVICE, 'file_exists', static fn (string $path): bool => match (basename($path)) {
			'rj270-balance-sheet.json' => false,
			default => \file_exists($path),
		});

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn('');
		$appConfig->expects($this->never())->method('setValueString');
		$warnings = [];
		$logger = $this->createMock(LoggerInterface::class);
		$logger->method('warning')->willReturnCallback(
			static function (string $message) use (&$warnings): void {
				$warnings[] = $message;
			}
		);

		$result = $this->makeService(logger: $logger, appConfig: $appConfig)->seedStatementManifests();

		self::assertSame(
			['success' => true, 'message' => 'Statement manifests imported.', 'imported' => 0, 'skipped' => 0],
			$result
		);
		self::assertSame(
			[
				'Shillinq: statement manifest not found: rj270-balance-sheet.json',
				'Shillinq: failed to read statement manifest: rj270-pl.json',
				'Shillinq: failed to parse statement manifest rj270-cash-flow.json: Syntax error',
			],
			$warnings
		);

	}//end testUnusableStatementManifestsAreSkipped()

	/**
	 * Without the commercial-activities seed directory the WMO seed is refused.
	 *
	 * @return void
	 */
	public function testWmoSeedWithoutDirectoryIsRefused(): void {
		$this->failFor(namespace: ServiceFunctionShadow::SERVICE, function: 'is_dir', suffix: 'seeds/commercial-activities', answer: false);

		$result = $this->makeService(objectService: new InMemoryObjectServiceStub())->seedWmoCommercialActivities(administrationId: 'ADM-001');

		self::assertFalse($result['success']);
		self::assertStringStartsWith('WMO seed directory not found: ', $result['message']);
		self::assertStringEndsWith('/../Settings/seeds/commercial-activities', $result['message']);

	}//end testWmoSeedWithoutDirectoryIsRefused()

	/**
	 * Missing, unreadable and malformed WMO seed files are skipped (the
	 * malformed one with a warning); the remaining file is still seeded.
	 *
	 * @return void
	 */
	public function testUnusableWmoSeedFilesAreSkipped(): void {
		// Every file's presence and content is staged, so the test does not
		// depend on which of the four bundled files exist on disk.
		ServiceFunctionShadow::set(ServiceFunctionShadow::SERVICE, 'file_exists', static fn (string $path): bool => match (basename($path)) {
			'sportaccommodaties-gemeente.json' => false,
			default => true,
		});
		ServiceFunctionShadow::set(ServiceFunctionShadow::SERVICE, 'file_get_contents', static fn (string $path): string|false => match (basename($path)) {
			'waterschap-slibruimte.json' => false,
			'abb-example-gemeente.json' => '{"besluiten": [{"reference": "ABB-SHADOW-1", "_meta": {"note": "x"}}]}',
			'integral-cost-price-example-q1-2026.json' => 'nope',
			default => \file_get_contents($path),
		});
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'Shillinq: failed to parse WMO seed file: integral-cost-price-example-q1-2026.json',
			['error' => 'Syntax error']
		);
		$os = new InMemoryObjectServiceStub();

		$result = $this->makeService(objectService: $os, logger: $logger)->seedWmoCommercialActivities(administrationId: 'ADM-001');

		self::assertTrue($result['success']);
		self::assertSame(1, $result['seeded']);
		self::assertSame(0, $result['skipped']);
		self::assertSame(['AlgemeenBelangBesluit'], array_column($os->saved, 'schema'));
		self::assertSame('ABB-SHADOW-1', $os->saved[0]['object']['reference']);
		self::assertSame('ADM-001', $os->saved[0]['object']['administrationId']);
		self::assertArrayNotHasKey('_meta', $os->saved[0]['object']);

	}//end testUnusableWmoSeedFilesAreSkipped()
}//end class
