<?php

/**
 * BBV catalogue files that are missing, unreadable, invalid or keyless.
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

use OCA\Shillinq\Service\BbvSeedService;
use OCA\Shillinq\Tests\Unit\Service\Support\ServiceFunctionShadow;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * A catalogue whose file cannot be used contributes nothing (a missing file
 * is warned about, an invalid one logged as an error), and a row without its
 * dedup value is neither looked up nor saved.
 *
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
#[CoversClass(\OCA\Shillinq\Service\BbvSeedService::class)]
#[UsesClass(\OCA\Shillinq\Support\RegisterSlug::class)]
final class BbvSeedServiceFileTailTest extends TestCase {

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
	 * Each catalogue file's fate is reflected in the counts and the log.
	 *
	 * @return void
	 */
	public function testUnusableFilesAndKeylessRowsSeedNothing(): void {
		ServiceFunctionShadow::set(ServiceFunctionShadow::SERVICE, 'file_exists',
			static fn (string $path): bool => basename($path) !== 'bbv-taakvelden-gemeente-2025.json' && \file_exists($path)
		);
		$bodies = [
			'bbv-taakvelden-provincia-2025.json' => false,
			'bbv-taakvelden-waterschap-2025.json' => '{broken',
			'economische-categorieen-2025.json' => '{"economischeCategorieen":[{"name":"no code"},{"code":"E1"}]}',
			'beleidsindicatoren-bbv-2025.json' => '{}',
			'rgs-decentraal-2025.json' => '{"mappings":[{"rgsDecentraalCode":"R1"},{"accountNumber":"4250","administrationId":"template"}]}',
		];
		ServiceFunctionShadow::set(ServiceFunctionShadow::SERVICE, 'file_get_contents',
			static fn (string $path, mixed ...$rest): string|false => array_key_exists(basename($path), $bodies) === true ? $bodies[basename($path)] : \file_get_contents($path, ...$rest)
		);

		$objectService = new class {

			/**
			 * Looked-up filters per schema.
			 *
			 * @var list<array{0:string,1:array<string,mixed>}>
			 */
			public array $lookups = [];

			/**
			 * Saved objects.
			 *
			 * @var list<array<string,mixed>>
			 */
			public array $saved = [];

			/**
			 * The pending schema.
			 *
			 * @var string
			 */
			private string $schema = '';

			/**
			 * Fluent register setter.
			 *
			 * @param string $register The register.
			 *
			 * @return static
			 */
			public function setRegister(string $register): static {
				return $this;
			}//end setRegister()

			/**
			 * Fluent schema setter.
			 *
			 * @param string $schema The schema.
			 *
			 * @return static
			 */
			public function setSchema(string $schema): static {
				$this->schema = $schema;
				return $this;
			}//end setSchema()

			/**
			 * Record a lookup; nothing exists yet.
			 *
			 * @param array<string,mixed> $params The query.
			 *
			 * @return array<int,mixed>
			 */
			public function findAll(array $params): array {
				$this->lookups[] = [$this->schema, $params['filters']];
				return [];
			}//end findAll()

			/**
			 * Record a save.
			 *
			 * @param array<string,mixed> $object  The object.
			 * @param mixed               $options The options.
			 *
			 * @return void
			 */
			public function saveObject(array $object, mixed $options): void {
				$this->saved[] = $object;
			}//end saveObject()
		};

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($objectService);
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => $default
		);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::once())->method('warning')
			->with('Shillinq: BBV seed file not found: bbv-taakvelden-gemeente-2025.json');
		$logger->expects(self::once())->method('error')
			->with('Shillinq: BBV seed parse error in bbv-taakvelden-waterschap-2025.json: Syntax error');

		$service = new BbvSeedService(container: $container, appConfig: $appConfig, logger: $logger);

		self::assertSame(
			[
				'success' => true,
				'counts' => [
					'Taakveld' => ['seeded' => 0, 'skipped' => 0],
					'EconomischeCategorie' => ['seeded' => 1, 'skipped' => 0],
					'BeleidsIndicator' => ['seeded' => 0, 'skipped' => 0],
					'BbvAccountMapping' => ['seeded' => 1, 'skipped' => 0],
				],
			],
			$service->seedAll()
		);
		self::assertSame(
			[
				['EconomischeCategorie', ['code' => 'E1']],
				['BbvAccountMapping', ['accountNumber' => '4250', 'administrationId' => 'template']],
			],
			$objectService->lookups
		);
		self::assertSame([['code' => 'E1'], ['accountNumber' => '4250', 'administrationId' => 'template']], $objectService->saved);

	}//end testUnusableFilesAndKeylessRowsSeedNothing()
}//end class
