<?php

/**
 * Unit tests for SettingsService::seedLegislationPack() and the jurisdiction stamp.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conductio.nl>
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

use OCA\Shillinq\Service\Ledger\Booking\AdministrationVatCodeLinker;
use OCA\Shillinq\Service\RegisterLocation;
use OCA\Shillinq\Service\SettingsService;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Tests for seeding an administration from a country's legislation pack.
 */
#[CoversClass(\OCA\Shillinq\Service\SettingsService::class)]
#[UsesClass(\OCA\Shillinq\Service\RegisterLocation::class)]
#[UsesClass(\OCA\Shillinq\Support\RegisterSlug::class)]
#[UsesClass(\OCA\Shillinq\Service\Jurisdiction\LegislationPackSeeder::class)]
#[UsesClass(\OCA\Shillinq\Service\Jurisdiction\AdministrationJurisdiction::class)]
#[UsesClass(\OCA\Shillinq\Service\Seed\SeedImporter::class)]
#[UsesClass(\OCA\Shillinq\Service\Seed\SeedImport::class)]
#[UsesClass(\OCA\Shillinq\Service\Seed\SeedMessages::class)]
#[UsesClass(\OCA\Shillinq\Util\ObjectIdentifier::class)]
final class SettingsServiceLegislationPackTest extends TestCase {

	/**
	 * The recording object service double.
	 *
	 * @var LegislationPackObjectService
	 */
	private LegislationPackObjectService $objects;

	/**
	 * Logger mock.
	 *
	 * @var LoggerInterface&\PHPUnit\Framework\MockObject\MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * Build the service under test.
	 *
	 * @param bool $installed Whether OpenRegister is installed.
	 * @param bool $linkFails Whether linking the VAT codes throws.
	 *
	 * @return SettingsService
	 */
	private function service(bool $installed=true, bool $linkFails=false): SettingsService {
		$this->objects = new LegislationPackObjectService();
		$this->logger  = $this->createMock(LoggerInterface::class);

		$appManager = $this->createStub(IAppManager::class);
		$appManager->method('isInstalled')->willReturn($installed);
		$appManager->method('isEnabledForUser')->willReturn($installed);

		$appConfig = $this->createStub(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default=''): string => ($key === 'register' ? 'books' : $default)
		);

		$objects = $this->objects;
		$linker  = $this->createStub(AdministrationVatCodeLinker::class);
		$linker->method('link')->willReturn(['linked' => 1, 'unlinked' => ['low-sales' => 'no VAT ledger carries account number 2110']]);
		if ($linkFails === true) {
			$linker = $this->createStub(AdministrationVatCodeLinker::class);
			$linker->method('link')->willThrowException(new RuntimeException('no VatCode schema'));
		}

		$container = $this->createStub(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static fn (string $id): object => ($id === AdministrationVatCodeLinker::class ? $linker : $objects)
		);

		return new SettingsService(
			appConfig: $appConfig,
			registerLocation: new RegisterLocation(appConfig: $appConfig, appManager: $appManager),
			container: $container,
			groupManager: $this->createStub(IGroupManager::class),
			userSession: $this->createStub(IUserSession::class),
			logger: $this->logger,
		);

	}//end service()

	/**
	 * Without OpenRegister nothing is seeded and nothing is looked up.
	 *
	 * @return void
	 */
	public function testRefusesWithoutOpenRegister(): void {
		$result = $this->service(installed: false)->seedLegislationPack(country: 'BE', administrationId: 'ADM-1');

		self::assertSame(['success' => false, 'message' => 'OpenRegister is not installed or enabled.'], $result);
		self::assertSame([], $this->objects->saved);
		self::assertSame([], $this->objects->patched);

	}//end testRefusesWithoutOpenRegister()

	/**
	 * A failing pack is returned as is and the administration is not stamped.
	 *
	 * @return void
	 */
	public function testAFailingPackDoesNotStampTheJurisdiction(): void {
		$result = $this->service()->seedLegislationPack(country: 'XX', administrationId: 'ADM-1');

		self::assertFalse($result['success']);
		self::assertSame('No legislation pack for XX.', $result['message']);
		self::assertSame([], $this->objects->patched);

	}//end testAFailingPackDoesNotStampTheJurisdiction()

	/**
	 * A seeded pack stamps the pack's country on the administration.
	 *
	 * @return void
	 */
	public function testASeededPackStampsTheJurisdiction(): void {
		$service = $this->service();
		$this->objects->administration = ['id' => 'uuid-adm-1', 'jurisdiction' => 'NL'];

		$result = $service->seedLegislationPack(country: 'be', administrationId: 'ADM-1');

		self::assertTrue($result['success']);
		self::assertSame('BE', $result['country']);
		self::assertSame(['linked' => 1, 'unlinked' => ['low-sales' => 'no VAT ledger carries account number 2110']], $result['vatCodes']);
		self::assertNotSame([], $this->objects->saved);
		self::assertCount(1, $this->objects->patched);
		$patch = $this->objects->patched[0];
		self::assertSame('uuid-adm-1', $patch->objectId);
		self::assertSame(['jurisdiction' => 'BE'], $patch->data);
		self::assertSame('Administration', $patch->target->schema);
		self::assertSame('books', $patch->target->register);

	}//end testASeededPackStampsTheJurisdiction()

	/**
	 * An administration already in the pack's country is not patched again.
	 *
	 * @return void
	 */
	public function testAnAdministrationAlreadyInTheCountryIsLeftAlone(): void {
		$service = $this->service();
		$this->objects->administration = ['@self' => ['id' => 'uuid-adm-1'], 'jurisdiction' => 'BE'];

		$result = $service->seedLegislationPack(country: 'BE', administrationId: 'ADM-1');

		self::assertTrue($result['success']);
		self::assertSame([], $this->objects->patched);

	}//end testAnAdministrationAlreadyInTheCountryIsLeftAlone()

	/**
	 * A failing patch is logged and the seed still reports success.
	 *
	 * @return void
	 */
	public function testAFailingStampIsLoggedNotFatal(): void {
		$service = $this->service();
		$this->objects->administration = ['id' => 'uuid-adm-1'];
		$this->objects->patchFails     = true;

		$this->logger->expects(self::once())->method('warning')->with(
			self::stringContains('could not set the administration\'s jurisdiction'),
			self::callback(
				static fn (array $context): bool => $context['administrationId'] === 'ADM-1'
					&& $context['country'] === 'BE'
					&& $context['exception'] === 'patch refused'
			)
		);

		$result = $service->seedLegislationPack(country: 'BE', administrationId: 'ADM-1');

		self::assertTrue($result['success']);

	}//end testAFailingStampIsLoggedNotFatal()

	/**
	 * A failing VAT code link is logged; the seed still succeeds and carries no link report.
	 *
	 * @return void
	 */
	public function testAFailingVatCodeLinkIsLoggedNotFatal(): void {
		$service = $this->service(linkFails: true);
		$this->objects->administration = ['id' => 'uuid-adm-1', 'jurisdiction' => 'BE'];

		$this->logger->expects(self::once())->method('warning')->with(
			'Shillinq: could not link the VAT codes after seeding the chart',
			['administrationId' => 'ADM-1', 'exception' => 'no VatCode schema']
		);

		$result = $service->seedLegislationPack(country: 'BE', administrationId: 'ADM-1');

		self::assertTrue($result['success']);
		self::assertArrayNotHasKey('vatCodes', $result);

	}//end testAFailingVatCodeLinkIsLoggedNotFatal()

	/**
	 * An empty OECD schema folder is accepted and stored.
	 *
	 * @return void
	 */
	public function testAnEmptyOecdSchemaFolderIsAccepted(): void {
		$stored     = [];
		$appConfig  = $this->createStub(IAppConfig::class);
		$appManager = $this->createStub(IAppManager::class);
		$appManager->method('isInstalled')->willReturn(true);
		$appManager->method('isEnabledForUser')->willReturn(true);
		$appConfig->method('setValueString')->willReturnCallback(
			static function (string $app, string $key, string $value) use (&$stored): bool {
				$stored[$key] = $value;
				return true;
			}
		);
		$appConfig->method('getValueString')->willReturnCallback(
			static function (string $app, string $key, string $default='') use (&$stored): string {
				return ($stored[$key] ?? $default);
			}
		);
		$service = new SettingsService(
			appConfig: $appConfig,
			registerLocation: new RegisterLocation(appConfig: $appConfig, appManager: $appManager),
			container: $this->createStub(ContainerInterface::class),
			groupManager: $this->createStub(IGroupManager::class),
			userSession: $this->createStub(IUserSession::class),
			logger: $this->createStub(LoggerInterface::class),
		);

		$service->updateSettings(['oecd_xsd_folder' => '   ']);

		self::assertArrayHasKey('oecd_xsd_folder', $stored);

	}//end testAnEmptyOecdSchemaFolderIsAccepted()
}//end class

/**
 * Object-service double: records saves and patches, answers one administration.
 */
final class LegislationPackObjectService {

	/**
	 * Saved rows.
	 *
	 * @var array<int, mixed>
	 */
	public array $saved = [];

	/**
	 * Patches received.
	 *
	 * @var array<int, object>
	 */
	public array $patched = [];

	/**
	 * The administration find() answers.
	 *
	 * @var array<string, mixed>
	 */
	public array $administration = [];

	/**
	 * Whether patchObject() throws.
	 *
	 * @var bool
	 */
	public bool $patchFails = false;

	/**
	 * Scope to a register.
	 *
	 * @param string $register The register.
	 *
	 * @return self
	 */
	public function setRegister(string $register): self {
		return $this;

	}//end setRegister()

	/**
	 * Scope to a schema.
	 *
	 * @param string $schema The schema.
	 *
	 * @return self
	 */
	public function setSchema(string $schema): self {
		return $this;

	}//end setSchema()

	/**
	 * No row exists yet.
	 *
	 * @param array<string, mixed> $config The query.
	 *
	 * @return array<int, mixed>
	 */
	public function findAll(array $config=[]): array {
		return [];

	}//end findAll()

	/**
	 * Answer the administration.
	 *
	 * @param string $id   The id.
	 * @param mixed  ...$rest Ignored.
	 *
	 * @return array<string, mixed>
	 */
	public function find(string $id, mixed ...$rest): array {
		return $this->administration;

	}//end find()

	/**
	 * Record a save.
	 *
	 * @param mixed $object  The row.
	 * @param mixed $options The options.
	 *
	 * @return array<string, mixed>
	 */
	public function saveObject(mixed $object, mixed $options=null): array {
		$this->saved[] = $object;
		return ['id' => 'saved-' . count($this->saved)];

	}//end saveObject()

	/**
	 * Record a patch.
	 *
	 * @param object $patch The patch.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws RuntimeException When configured to fail.
	 */
	public function patchObject(object $patch): array {
		if ($this->patchFails === true) {
			throw new RuntimeException('patch refused');
		}

		$this->patched[] = $patch;
		return [];

	}//end patchObject()
}//end class
