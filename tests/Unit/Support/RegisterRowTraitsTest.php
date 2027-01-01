<?php

/**
 * RegisterRowTraitsTest — the shared register row traits read the configured register.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Support;

use JsonSerializable;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Shillinq\Support\ReadsFoundRows;
use OCA\Shillinq\Support\ReadsRegisterSlug;
use OCA\Shillinq\Support\SavesRegisterRows;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;

/**
 * Covers the traits OCA\Shillinq\Support\ReadsFoundRows, SavesRegisterRows and ReadsRegisterSlug.
 */
final class RegisterRowTraitsTest extends TestCase {

	/**
	 * An app config that answers one register slug.
	 *
	 * @param string $slug The configured slug.
	 *
	 * @return IAppConfig
	 */
	private function config(string $slug): IAppConfig {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturn($slug);
		return $config;
	}//end config()

	/**
	 * A recording object service: remembers the register, schema, filters and saves.
	 *
	 * @param mixed $found What findAll() answers.
	 *
	 * @return object
	 */
	private function service(mixed $found): object {
		return new class($found) {

			/** @var array<string,mixed> */
			public array $log = [];

			/**
			 * Constructor.
			 *
			 * @param mixed $found What findAll() answers.
			 */
			public function __construct(private mixed $found) {
			}//end __construct()

			/**
			 * Records the register.
			 *
			 * @param string $register The register.
			 *
			 * @return static
			 */
			public function setRegister(string $register): static {
				$this->log['register'] = $register;
				return $this;
			}//end setRegister()

			/**
			 * Records the schema.
			 *
			 * @param string $schema The schema.
			 *
			 * @return static
			 */
			public function setSchema(string $schema): static {
				$this->log['schema'] = $schema;
				return $this;
			}//end setSchema()

			/**
			 * Records the filters and answers the rows.
			 *
			 * @param array<string,mixed> $query The query.
			 *
			 * @return mixed
			 */
			public function findAll(array $query): mixed {
				$this->log['filters'] = $query['filters'];
				return $this->found;
			}//end findAll()

			/**
			 * Records the save and answers a serialisable object.
			 *
			 * @param array<string,mixed> $object  The object.
			 * @param ObjectSaveOptions   $options The options.
			 *
			 * @return JsonSerializable
			 */
			public function saveObject(array $object, ObjectSaveOptions $options): JsonSerializable {
				$this->log['saved'] = $object;
				$this->log['uuid']  = $options->uuid;
				return new class($object) implements JsonSerializable {

					/**
					 * Constructor.
					 *
					 * @param array<string,mixed> $data The data.
					 */
					public function __construct(private array $data) {
					}//end __construct()

					/**
					 * The payload.
					 *
					 * @return mixed
					 */
					public function jsonSerialize(): mixed {
						return $this->data + ['stored' => true];
					}//end jsonSerialize()
				};
			}//end saveObject()
		};
	}//end service()

	/**
	 * A host class using the three traits through the two fields they expect.
	 *
	 * @param object     $service The object service.
	 * @param IAppConfig $config  The app config.
	 *
	 * @return object
	 */
	private function host(object $service, IAppConfig $config): object {
		return new class($service, $config) {

			use ReadsRegisterSlug;

			/**
			 * Constructor.
			 *
			 * @param object     $objectService The object service.
			 * @param IAppConfig $appConfig     The app config.
			 */
			public function __construct(private object $objectService, private IAppConfig $appConfig) {
			}//end __construct()

			/**
			 * The slug through ReadsRegisterSlug.
			 *
			 * @return string
			 */
			public function slug(): string {
				return $this->getRegisterSlug();
			}//end slug()
		};
	}//end host()

	/**
	 * ReadsRegisterSlug returns the configured slug, `shillinq` when empty.
	 *
	 * @return void
	 */
	public function testReadsRegisterSlugReturnsTheConfiguredSlug(): void {
		$this->assertSame('finance', $this->host($this->service([]), $this->config('finance'))->slug());
		$this->assertSame('shillinq', $this->host($this->service([]), $this->config(''))->slug());
	}//end testReadsRegisterSlugReturnsTheConfiguredSlug()

	/**
	 * ReadsFoundRows reads the schema's rows in the configured register as arrays.
	 *
	 * @return void
	 */
	public function testReadsFoundRowsReadsRowsInTheConfiguredRegister(): void {
		$service = $this->service([['id' => 'a'], ['id' => 'b'], 'junk']);
		$host    = new class($service, $this->config('finance')) {

			use ReadsFoundRows;

			/**
			 * Constructor.
			 *
			 * @param object     $objectService The object service.
			 * @param IAppConfig $appConfig     The app config.
			 */
			public function __construct(private object $objectService, private IAppConfig $appConfig) {
			}//end __construct()

			/**
			 * Reads rows.
			 *
			 * @return array<int,array<string,mixed>>
			 */
			public function read(): array {
				return $this->rows('invoice', ['status' => 'open']);
			}//end read()
		};

		$this->assertSame([['id' => 'a'], ['id' => 'b']], $host->read());
		$this->assertSame('finance', $service->log['register']);
		$this->assertSame('invoice', $service->log['schema']);
		$this->assertSame(['status' => 'open'], $service->log['filters']);
	}//end testReadsFoundRowsReadsRowsInTheConfiguredRegister()

	/**
	 * Builds a SavesRegisterRows host.
	 *
	 * @param object $service The object service.
	 *
	 * @return object
	 */
	private function saver(object $service): object {
		return new class($service, $this->config('finance')) {

			use SavesRegisterRows;

			/**
			 * Constructor.
			 *
			 * @param object     $objectService The object service.
			 * @param IAppConfig $appConfig     The app config.
			 */
			public function __construct(private object $objectService, private IAppConfig $appConfig) {
			}//end __construct()

			/**
			 * Reads rows.
			 *
			 * @return array<int,array<string,mixed>>
			 */
			public function read(): array {
				return $this->rows('invoice', []);
			}//end read()

			/**
			 * Saves an object.
			 *
			 * @param array<string,mixed> $data The object.
			 *
			 * @return array<string,mixed>
			 */
			public function write(array $data): array {
				return $this->save('invoice', $data);
			}//end write()
		};
	}//end saver()

	/**
	 * SavesRegisterRows reads rows from a `results` envelope and from a bare list.
	 *
	 * @return void
	 */
	public function testSavesRegisterRowsReadsAnEnvelopeAndABareList(): void {
		$this->assertSame([['id' => 'a']], $this->saver($this->service(['results' => [['id' => 'a']]]))->read());
		$this->assertSame([['id' => 'b']], $this->saver($this->service([['id' => 'b']]))->read());
	}//end testSavesRegisterRowsReadsAnEnvelopeAndABareList()

	/**
	 * A save without an id creates (no uuid); an id, top-level or in `@self`, updates that object.
	 *
	 * @return void
	 */
	public function testSavesRegisterRowsPassesTheIdAsUuid(): void {
		$service = $this->service([]);
		$saver   = $this->saver($service);

		$this->assertSame(['name' => 'x', 'stored' => true], $saver->write(['name' => 'x']));
		$this->assertNull($service->log['uuid']);
		$this->assertSame('finance', $service->log['register']);
		$this->assertSame('invoice', $service->log['schema']);

		$saver->write(['id' => 'abc', 'name' => 'x']);
		$this->assertSame('abc', $service->log['uuid']);

		$saver->write(['@self' => ['id' => 'def']]);
		$this->assertSame('def', $service->log['uuid']);
	}//end testSavesRegisterRowsPassesTheIdAsUuid()
}//end class
