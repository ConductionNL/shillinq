<?php

/**
 * Generator discovery and CSV rendering when the filesystem calls fail.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\PaymentRun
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

namespace OCA\Shillinq\Tests\Unit\PaymentRun;

use OCA\Shillinq\PaymentRun\Generator\PaymentRunCsvGenerator;
use OCA\Shillinq\PaymentRun\PaymentBlockChecker;
use OCA\Shillinq\PaymentRun\PaymentRunExportService;
use OCA\Shillinq\PaymentRun\PaymentRunReadiness;
use OCA\Shillinq\PaymentRun\RenderedFile;
use OCA\Shillinq\Tests\Unit\Repair\Support\FunctionShadow;
use OCP\Files\IRootFolder;
use OCP\IUserSession;
use OCP\SystemTag\ISystemTagManager;
use OCP\SystemTag\ISystemTagObjectMapper;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;

require_once __DIR__ . '/../Shadow/AppFunctionShadows.php';
require_once __DIR__ . '/fixtures/AbstractProbePaymentRunGenerator.php';

/**
 * A failing glob() discovers no generator, a Generator/ file that declares no
 * class is skipped, and an unreadable CSV buffer renders as empty content.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
#[CoversClass(PaymentRunExportService::class)]
#[CoversClass(PaymentRunCsvGenerator::class)]
#[UsesClass(RenderedFile::class)]
#[UsesClass(PaymentRunReadiness::class)]
final class PaymentRunGeneratorFaultTest extends TestCase {

	/**
	 * Drop the overrides.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		FunctionShadow::reset();
		parent::tearDown();

	}//end tearDown()

	/**
	 * The export service over a container that records the classes it builds.
	 *
	 * @param list<string> $built Receives each class the container is asked for.
	 *
	 * @return PaymentRunExportService
	 */
	private function service(array &$built): PaymentRunExportService {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $class) use (&$built): object {
				$built[] = ltrim($class, '\\');
				return new $class();
			}
		);

		return new PaymentRunExportService(
			container: $container,
			rootFolder: $this->createMock(IRootFolder::class),
			tagManager: $this->createMock(ISystemTagManager::class),
			tagMapper: $this->createMock(ISystemTagObjectMapper::class),
			userSession: $this->createMock(IUserSession::class),
			logger: new NullLogger(),
			blockChecker: (new \ReflectionClass(PaymentBlockChecker::class))->newInstanceWithoutConstructor(),
		);
	}//end service()

	/**
	 * A glob() failure means no generator, so nothing is rendered.
	 *
	 * @return void
	 */
	public function testAFailingGlobRendersNothing(): void {
		FunctionShadow::set('glob', static fn (string $pattern, int $flags): false => false);
		$built = [];

		self::assertSame([], $this->service($built)->renderArtefacts(['runNumber' => 'PR-1', 'paymentLines' => []]));
		self::assertSame([], $built);

	}//end testAFailingGlobRendersNothing()

	/**
	 * A file in Generator/ without a matching class, and one declaring an
	 * abstract generator, are skipped; the CSV generator next to them still
	 * renders.
	 *
	 * @return void
	 */
	public function testAFileWithoutAClassIsSkipped(): void {
		$csv = (new \ReflectionClass(PaymentRunCsvGenerator::class))->getFileName();
		FunctionShadow::set('glob', static fn (string $pattern, int $flags): array => ['/nowhere/NoSuchPaymentRunGenerator.php', '/nowhere/AbstractProbePaymentRunGenerator.php', $csv]);
		$built = [];

		$rendered = $this->service($built)->renderArtefacts(['runNumber' => 'PR-1', 'paymentLines' => []]);

		self::assertSame([PaymentRunCsvGenerator::class], $built);
		self::assertCount(1, $rendered);
		self::assertSame('PR-1.csv', $rendered[0]->fileName);

	}//end testAFileWithoutAClassIsSkipped()

	/**
	 * A CSV buffer that cannot be read back renders as empty content.
	 *
	 * @return void
	 */
	public function testAnUnreadableCsvBufferIsEmpty(): void {
		FunctionShadow::set('stream_get_contents', static fn (mixed $stream, mixed ...$rest): false => false);

		$rendered = (new PaymentRunCsvGenerator())->render(['runNumber' => 'PR-2', 'paymentLines' => []]);

		self::assertSame('', $rendered->content);
		self::assertSame('PR-2.csv', $rendered->fileName);

	}//end testAnUnreadableCsvBufferIsEmpty()
}//end class
