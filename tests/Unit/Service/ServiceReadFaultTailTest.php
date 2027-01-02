<?php

/**
 * Seed and dataset files that exist but cannot be read.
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

use OCA\Shillinq\Service\DemoDataService;
use OCA\Shillinq\Service\ENSIAQuestionSetLoader;
use OCA\Shillinq\Service\MilestoneTemplateService;
use OCA\Shillinq\Service\RegisterLocation;
use OCA\Shillinq\Service\Seed\SeedImporter;
use OCA\Shillinq\Service\TemplateSeedService;
use OCA\Shillinq\Tests\Unit\Service\Support\ServiceFunctionShadow;
use OCP\App\IAppManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use RuntimeException;

/**
 * A read that fails after the existence check is reported as unreadable,
 * never decoded as if it were content.
 *
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
#[CoversClass(\OCA\Shillinq\Service\DemoDataService::class)]
#[CoversClass(\OCA\Shillinq\Service\MilestoneTemplateService::class)]
#[CoversClass(\OCA\Shillinq\Service\TemplateSeedService::class)]
#[CoversClass(\OCA\Shillinq\Service\ENSIAQuestionSetLoader::class)]
final class ServiceReadFaultTailTest extends TestCase {

	/**
	 * A real file the services see as existing.
	 *
	 * @var string
	 */
	private string $file = '';

	/**
	 * A temporary app directory holding the demo descriptor.
	 *
	 * @var string
	 */
	private string $appDir = '';

	/**
	 * Create a readable fixture file.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->appDir = sys_get_temp_dir() . '/shillinq-readfault-' . bin2hex(random_bytes(4));
		mkdir($this->appDir . '/lib/Settings', 0777, true);
		$this->file = $this->appDir . '/lib/Settings/shillinq_mock_register.json';
		file_put_contents($this->file, '{"components":{"objects":[]}}');

	}//end setUp()

	/**
	 * Drop the overrides and the fixture.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		ServiceFunctionShadow::reset();
		@unlink($this->file);
		@rmdir($this->appDir . '/lib/Settings');
		@rmdir($this->appDir . '/lib');
		@rmdir($this->appDir);
		parent::tearDown();

	}//end tearDown()

	/**
	 * Make file_get_contents() fail for the paths matched by $isTarget only.
	 *
	 * @param callable(string):bool $isTarget Which paths fail.
	 *
	 * @return void
	 */
	private static function failReadsOf(callable $isTarget): void {
		ServiceFunctionShadow::set(ServiceFunctionShadow::SERVICE, 'file_get_contents',
			static fn (string $path, mixed ...$rest): string|false => $isTarget($path) === true ? false : \file_get_contents($path, ...$rest)
		);

	}//end failReadsOf()

	/**
	 * The demo dataset service.
	 *
	 * @return DemoDataService
	 */
	private function demoService(): DemoDataService {
		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('getAppPath')->willReturn($this->appDir);

		return new DemoDataService($appManager, $this->createMock(ContainerInterface::class), $this->createMock(LoggerInterface::class));

	}//end demoService()

	/**
	 * A descriptor that is_readable() refuses is reported as unreadable.
	 *
	 * @return void
	 */
	public function testDemoDescriptorThatIsNotReadableIsReportedSo(): void {
		$file = $this->file;
		ServiceFunctionShadow::set(ServiceFunctionShadow::SERVICE, 'is_readable',
			static fn (string $path): bool => $path !== $file && \is_readable($path)
		);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('The demo dataset could not be read: ' . $file);
		$this->demoService()->install();

	}//end testDemoDescriptorThatIsNotReadableIsReportedSo()

	/**
	 * A descriptor whose read fails is reported as unreadable, not as invalid JSON.
	 *
	 * @return void
	 */
	public function testDemoDescriptorWhoseReadFailsIsReportedSo(): void {
		$file = $this->file;
		self::failReadsOf(static fn (string $path): bool => $path === $file);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('The demo dataset could not be read: ' . $file);
		$this->demoService()->install();

	}//end testDemoDescriptorWhoseReadFailsIsReportedSo()

	/**
	 * A milestone templates file whose read fails is refused.
	 *
	 * @return void
	 */
	public function testMilestoneTemplatesReadFailureIsRefused(): void {
		$file = $this->file;
		self::failReadsOf(static fn (string $path): bool => $path === $file);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Failed to read milestone templates file.');
		(new MilestoneTemplateService($file))->getTemplate('jaarrekening');

	}//end testMilestoneTemplatesReadFailureIsRefused()

	/**
	 * An allocation rule seed file whose read fails yields no rules and a warning.
	 *
	 * @return void
	 */
	public function testAllocationRuleSeedReadFailureYieldsNoRules(): void {
		self::failReadsOf(static fn (string $path): bool => str_contains($path, 'allocation-rules/'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')
			->with('Shillinq: failed to read allocation rule seed file: ' . self::firstAllocationSeed());
		$service = new TemplateSeedService(
			$this->createMock(RegisterLocation::class),
			$this->createMock(SeedImporter::class),
			$logger
		);

		$rules = (new ReflectionMethod(TemplateSeedService::class, 'allocationRules'))->invoke($service, self::firstAllocationSeed());

		$this->assertSame([], $rules);

	}//end testAllocationRuleSeedReadFailureYieldsNoRules()

	/**
	 * The name of one shipped allocation rule seed file.
	 *
	 * @return string
	 */
	private static function firstAllocationSeed(): string {
		$files = \glob(SeedImporter::SEED_DIR . 'allocation-rules/*.json');
		self::assertNotEmpty($files, 'an allocation rule seed file ships');

		return basename($files[0]);

	}//end firstAllocationSeed()

	/**
	 * An ENSIA question seed whose read fails loads as the unknown set.
	 *
	 * @return void
	 */
	public function testEnsiaQuestionSeedReadFailureLoadsTheUnknownSet(): void {
		$file = $this->file;
		$readable = new ENSIAQuestionSetLoader($file);
		$expected = (new ENSIAQuestionSetLoader($this->appDir . '/missing.json'))->load(2026, [], 'c1', 'adm-1');
		file_put_contents($file, '{"questionSetVersion":"TEST-1"}');
		$this->assertSame('TEST-1', $readable->load(2026, [], 'c1', 'adm-1')['questionSetVersion'], 'read for real it loads');
		$this->assertNotSame($expected, $readable->load(2026, [], 'c1', 'adm-1'));
		self::failReadsOf(static fn (string $path): bool => $path === $file);

		$this->assertSame($expected, $readable->load(2026, [], 'c1', 'adm-1'));

	}//end testEnsiaQuestionSeedReadFailureLoadsTheUnknownSet()
}//end class
