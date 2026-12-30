<?php

/**
 * The settings `load` action: a forced re-import of the register
 * configuration, and the answer when OpenRegister is not installed.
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
 * @spec openspec/specs/app-administration/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\Shillinq\Controller\SettingsController;
use OCA\Shillinq\Service\RegisterLocation;
use OCA\Shillinq\Service\SettingsService;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Drives SettingsService::loadConfigurationForced() with and without OpenRegister.
 */
final class SettingsServiceLoadActionTest extends TestCase {

	/**
	 * The calls the stand-in OpenRegister importer received.
	 *
	 * @var array<int,array<string,mixed>>
	 */
	private array $imports = [];

	/**
	 * A settings service with or without OpenRegister installed.
	 *
	 * @param bool $installed Whether OpenRegister is installed.
	 *
	 * @return SettingsService The service; its imports land in $this->imports.
	 */
	private function service(bool $installed): SettingsService {
		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('isInstalled')->willReturn($installed);

		$test = $this;
		$importer = new class($test) {
			/**
			 * Constructor.
			 *
			 * @param SettingsServiceLoadActionTest $test The test collecting the calls.
			 */
			public function __construct(private readonly SettingsServiceLoadActionTest $test) {
			}

			/**
			 * Record the import and answer as OpenRegister does for a new version.
			 *
			 * @param string              $appId   App id.
			 * @param array<string,mixed> $data    Register configuration.
			 * @param string              $version Configuration version.
			 * @param bool                $force   Force re-import.
			 *
			 * @return array<string,mixed>
			 */
			public function importFromApp(string $appId, array $data, string $version, bool $force): array {
				$this->test->record(['appId' => $appId, 'version' => $version, 'force' => $force]);
				return ['version' => $version, 'registers' => [['slug' => 'shillinq']]];
			}
		};

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($importer);
		$appConfig = $this->createMock(IAppConfig::class);

		return new SettingsService(
			$appConfig,
			new RegisterLocation($appConfig, $appManager),
			$container,
			$this->createMock(IGroupManager::class),
			$this->createMock(IUserSession::class),
			$this->createMock(LoggerInterface::class)
		);
	}//end service()

	/**
	 * Keep one import call; used by the stand-in importer.
	 *
	 * @param array<string,mixed> $import The import as received.
	 *
	 * @return void
	 */
	public function record(array $import): void {
		$this->imports[] = $import;
	}//end record()

	/**
	 * The load action imports with force on and answers success with the imported version.
	 *
	 * @return void
	 */
	public function testTheLoadActionForcesTheImportAndReportsTheVersion(): void {
		$service = $this->service(installed: true);
		$controller = new SettingsController($this->createMock(IRequest::class), $service);

		$answer = $controller->load()->getData();

		self::assertCount(1, $this->imports);
		self::assertSame('shillinq', $this->imports[0]['appId']);
		self::assertTrue($this->imports[0]['force'], 'The re-import is forced');
		self::assertTrue($answer['success']);
		self::assertSame($this->imports[0]['version'], $answer['version'], 'The answer carries the version that was imported');
		self::assertNotSame('', $answer['version']);
	}//end testTheLoadActionForcesTheImportAndReportsTheVersion()

	/**
	 * Without OpenRegister the load action answers a failure and imports nothing.
	 *
	 * @return void
	 */
	public function testTheLoadActionAnswersAFailureWithoutOpenRegister(): void {
		$service = $this->service(installed: false);
		$controller = new SettingsController($this->createMock(IRequest::class), $service);

		$answer = $controller->load()->getData();

		self::assertFalse($answer['success']);
		self::assertStringContainsString('OpenRegister is not installed', $answer['message']);
		self::assertSame([], $this->imports, 'Nothing is imported');
	}//end testTheLoadActionAnswersAFailureWithoutOpenRegister()
}//end class
