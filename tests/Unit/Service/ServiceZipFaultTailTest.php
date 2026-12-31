<?php

/**
 * ZIP exports whose temp file cannot be allocated, opened, closed or read back.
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
require_once __DIR__ . '/SepaAuditServiceTest.php';

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Shillinq\Service\AccountantsdossierExportService;
use OCA\Shillinq\Service\AdministrationContextService;
use OCA\Shillinq\Service\AuditExportService;
use OCA\Shillinq\Service\AuditPackageRun;
use OCA\Shillinq\Service\ENSIAVerklaringGenerator;
use OCA\Shillinq\Service\IcpCalculator;
use OCA\Shillinq\Service\IcpFilingService;
use OCA\Shillinq\Service\IcpService;
use OCA\Shillinq\Service\SepaAuditService;
use OCA\Shillinq\Service\ViesService;
use OCA\Shillinq\Tests\Unit\Service\Support\DuckObjectServiceAdapter;
use OCA\Shillinq\Tests\Unit\Service\Support\ServiceFunctionShadow;
use OCP\IAppConfig;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use ReflectionClass;
use ReflectionMethod;
use RuntimeException;

/**
 * Every ZIP writer refuses (or answers null) rather than returning a broken
 * archive when a step of the temp-file round trip fails.
 *
 * A temp "file" that is a symlink to a directory makes ZipArchive::open()
 * fail while unlink() still removes it without a warning.
 *
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
#[CoversClass(\OCA\Shillinq\Service\SepaAuditService::class)]
#[CoversClass(\OCA\Shillinq\Service\ENSIAVerklaringGenerator::class)]
#[CoversClass(\OCA\Shillinq\Service\AuditExportService::class)]
#[CoversClass(\OCA\Shillinq\Service\AccountantsdossierExportService::class)]
#[CoversClass(\OCA\Shillinq\Service\IcpFilingService::class)]
#[UsesClass(\OCA\Shillinq\Service\IcpCalculator::class)]
#[UsesClass(\OCA\Shillinq\Support\RegisterSlug::class)]
#[UsesClass(\OCA\Shillinq\Util\ObjectRows::class)]
#[UsesClass(\OCA\Shillinq\Tests\Unit\Service\Support\DuckObjectServiceAdapter::class)]
final class ServiceZipFaultTailTest extends TestCase {

	/**
	 * A scratch directory.
	 *
	 * @var string
	 */
	private string $dir = '';

	/**
	 * Create the scratch directory.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->dir = sys_get_temp_dir() . '/shillinq-zipfault-' . bin2hex(random_bytes(4));
		mkdir($this->dir);

	}//end setUp()

	/**
	 * Drop the overrides and the scratch directory.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		ServiceFunctionShadow::reset();
		foreach ((array)\glob($this->dir . '/{,.}[!.]*', GLOB_BRACE) as $path) {
			if (is_link($path) === true || is_file($path) === true) {
				unlink($path);
			} else if (is_dir($path) === true) {
				rmdir($path);
			}
		}

		rmdir($this->dir);
		parent::tearDown();

	}//end tearDown()

	/**
	 * A path that is a symlink to a directory: ZipArchive cannot open it.
	 *
	 * @return string
	 */
	private function unopenablePath(): string {
		mkdir($this->dir . '/target');
		$link = $this->dir . '/link';
		symlink($this->dir . '/target', $link);

		return $link;

	}//end unopenablePath()

	/**
	 * Make tempnam() answer $result for the given prefix only.
	 *
	 * @param string       $prefix The tempnam prefix the service uses.
	 * @param string|false $result What tempnam() answers.
	 *
	 * @return void
	 */
	private static function tempnamFor(string $prefix, string|false $result): void {
		ServiceFunctionShadow::set(ServiceFunctionShadow::SERVICE, 'tempnam',
			static fn (string $directory, string $given): string|false => $given === $prefix ? $result : \tempnam($directory, $given)
		);

	}//end tempnamFor()

	/**
	 * A SEPA audit service holding one accessible mandate.
	 *
	 * @param LoggerInterface $logger The logger.
	 *
	 * @return SepaAuditService
	 */
	private function sepaService(LoggerInterface $logger): SepaAuditService {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn('shillinq');
		$context = $this->createMock(AdministrationContextService::class);
		$context->method('canAccess')->willReturnCallback(static fn (string $id): bool => $id === 'admin-A');
		$fake = new FakeSepaObjectService(
			[
				'SepaMandate' => [['id' => 'm', 'administrationId' => 'admin-A', 'mandateReference' => 'M1']],
				'DirectDebitCollection' => [],
			]
		);

		return new SepaAuditService($appConfig, $context, $logger, objectService: new DuckObjectServiceAdapter($fake));

	}//end sepaService()

	/**
	 * Each failing temp-file step answers null and logs the failed assembly.
	 *
	 * @return void
	 */
	public function testSepaDossierZipFailuresAnswerNull(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->exactly(3))->method('error')
			->with('SepaAuditService: failed to assemble audit dossier ZIP', ['mandateId' => 'm']);
		$service = $this->sepaService($logger);
		$this->assertIsArray($service->buildMandateDossier('m'), 'builds for real');

		self::tempnamFor('sepa-dossier-', false);
		$this->assertNull($service->buildMandateDossier('m'), 'no temp file');

		$link = $this->unopenablePath();
		self::tempnamFor('sepa-dossier-', $link);
		$this->assertNull($service->buildMandateDossier('m'), 'unopenable temp file');
		$this->assertFalse(is_link($link), 'the temp path is removed');

		ServiceFunctionShadow::reset();
		ServiceFunctionShadow::set(ServiceFunctionShadow::SERVICE, 'file_get_contents',
			static fn (string $path, mixed ...$rest): string|false => str_contains(basename($path), 'sepa-dossier-') === true ? false : \file_get_contents($path, ...$rest)
		);
		$this->assertNull($service->buildMandateDossier('m'), 'unreadable archive');

	}//end testSepaDossierZipFailuresAnswerNull()

	/**
	 * The verklaring DOCX refuses when its temp file cannot be allocated or opened.
	 *
	 * @return void
	 */
	public function testVerklaringDocxTempFailuresAreRefused(): void {
		$generator = new ENSIAVerklaringGenerator();
		$messages = [];

		self::tempnamFor('ensia-verklaring-', false);
		try {
			$generator->render([], [], []);
		} catch (RuntimeException $e) {
			$messages[] = $e->getMessage();
		}

		$link = $this->unopenablePath();
		self::tempnamFor('ensia-verklaring-', $link);
		try {
			$generator->render([], [], []);
		} catch (RuntimeException $e) {
			$messages[] = $e->getMessage();
		}

		$this->assertSame(['Failed to allocate DOCX temp file', 'Failed to open DOCX ZIP for writing'], $messages);
		$this->assertFalse(is_link($link), 'the temp path is removed');

	}//end testVerklaringDocxTempFailuresAreRefused()

	/**
	 * The audit package refuses when its temp file cannot be allocated or opened.
	 *
	 * @return void
	 */
	public function testAuditPackageZipTempFailuresAreRefused(): void {
		$service = new AuditExportService(
			$this->createMock(ContainerInterface::class),
			$this->createMock(IAppConfig::class),
			$this->createMock(AdministrationContextService::class),
			$this->createMock(IUserSession::class),
			$this->createMock(LoggerInterface::class),
		);
		$run = (new ReflectionClass(AuditPackageRun::class))->newInstanceWithoutConstructor();
		$writeZip = new ReflectionMethod(AuditExportService::class, 'writeZip');
		$messages = [];

		self::tempnamFor('shillinq-audit-', false);
		try {
			$writeZip->invoke($service, $run);
		} catch (RuntimeException $e) {
			$messages[] = $e->getMessage();
		}

		// The service opens "<tempnam>.zip"; make that a directory.
		mkdir($this->dir . '/pkg.zip');
		self::tempnamFor('shillinq-audit-', $this->dir . '/pkg');
		try {
			$writeZip->invoke($service, $run);
		} catch (RuntimeException $e) {
			$messages[] = $e->getMessage();
		}

		$this->assertSame(['Failed to allocate audit package temp file', 'Failed to open audit package ZIP for writing'], $messages);

	}//end testAuditPackageZipTempFailuresAreRefused()

	/**
	 * The accountantsdossier refuses when its ZIP cannot be opened or closed.
	 *
	 * @return void
	 */
	public function testAccountantsdossierZipOpenAndCloseFailuresAreRefused(): void {
		$service = new AccountantsdossierExportService(
			$this->createMock(IAppConfig::class),
			$this->createMock(IUserSession::class),
			$this->createMock(LoggerInterface::class),
			$this->createMock(ObjectServiceInterface::class),
		);
		$writeZip = new ReflectionMethod(AccountantsdossierExportService::class, 'writeZip');
		$bundle = [
			'auditProtocol' => null,
			'toleranceMatrix' => [],
			'materialiteit' => [],
			'auditSamples' => [],
			'auditFindings' => [],
			'verklaringDraft' => null,
			'sisaAssurance' => [],
		];
		$package = basename($this->dir);
		$messages = [];

		// "<tmp>/<package>.zip" is a directory: open fails.
		mkdir($this->dir . '.zip');
		try {
			$writeZip->invoke($service, ['packageId' => $package, 'manifest' => [], 'ledger' => [], 'summaryHtml' => ''], $bundle);
		} catch (RuntimeException $e) {
			$messages[] = $e->getMessage();
		} finally {
			rmdir($this->dir . '.zip');
		}

		// "<tmp>/<package>/missing/x.zip" opens, but close cannot create the file.
		set_error_handler(static fn (): bool => true, E_WARNING);
		try {
			$writeZip->invoke(
				$service,
				['packageId' => $package . '/missing/x', 'manifest' => [], 'ledger' => [], 'summaryHtml' => ''],
				$bundle
			);
		} catch (RuntimeException $e) {
			$messages[] = $e->getMessage();
		} finally {
			restore_error_handler();
		}

		$this->assertCount(2, $messages);
		$this->assertStringStartsWith('Failed to open accountantsdossier ZIP: ', $messages[0]);
		$this->assertSame('Failed to close accountantsdossier ZIP', $messages[1]);

	}//end testAccountantsdossierZipOpenAndCloseFailuresAreRefused()

	/**
	 * The ICP inspection bundle refuses when its temp file is gone before opening.
	 *
	 * @return void
	 */
	public function testIcpInspectionBundleRefusesAnUnopenableTempFile(): void {
		$objectService = $this->createMock(ObjectServiceInterface::class);
		$objectService->method('setRegister')->willReturnSelf();
		$objectService->method('setSchema')->willReturnSelf();
		$objectService->method('findAll')->willReturn([]);
		$icp = $this->createMock(IcpService::class);
		$icp->method('suppliesInPeriod')->willReturn([]);
		$service = new IcpFilingService(
			$this->createMock(IAppConfig::class),
			new IcpCalculator(),
			$icp,
			$this->createMock(ViesService::class),
			$objectService,
		);
		self::tempnamFor('icp_audit_', $this->dir . '/never-created.zip');

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Unable to create ICP inspection bundle.');
		$service->exportForInspection('adm-1', '2026-Q2');

	}//end testIcpInspectionBundleRefusesAnUnopenableTempFile()
}//end class
