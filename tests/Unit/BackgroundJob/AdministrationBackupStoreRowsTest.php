<?php

/**
 * Tests for how AdministrationBackupStore reads a page of administrations.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\BackgroundJob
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

namespace OCA\Shillinq\Tests\Unit\BackgroundJob;

use OCA\Shillinq\BackgroundJob\AdministrationBackupStore;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Array rows are kept, entities are read through getObject(), and an entity
 * whose payload is not an array, an object without getObject() or a scalar
 * is skipped.
 */
#[CoversClass(AdministrationBackupStore::class)]
final class AdministrationBackupStoreRowsTest extends TestCase {

	/**
	 * A page mixing every row shape keeps only the readable rows, in order.
	 *
	 * @return void
	 */
	public function testOnlyArrayPayloadsAreKept(): void {
		$entity = new class {
			/**
			 * @return array<string,string>
			 */
			public function getObject(): array {
				return ['id' => 'adm-2'];
			}
		};
		$opaque = new class {
			/**
			 * @return string
			 */
			public function getObject(): string {
				return 'not a record';
			}
		};
		$page = [['id' => 'adm-1'], $entity, $opaque, new \stdClass(), 42];

		$service = new class($page) {
			/** @var list<array<string,mixed>> */
			public array $queries = [];

			/**
			 * @param list<mixed> $page The one page findAll() answers.
			 */
			public function __construct(private array $page) {
			}

			public function setRegister(string $register): static {
				return $this;
			}

			public function setSchema(string $schema): static {
				return $this;
			}

			/**
			 * @param array<string,mixed> $query The page query.
			 *
			 * @return list<mixed>
			 */
			public function findAll(array $query): array {
				$this->queries[] = $query;
				return $this->page;
			}
		};

		$store = new AdministrationBackupStore(objectService: $service, register: 'shillinq', logger: new NullLogger());

		self::assertSame([['id' => 'adm-1'], ['id' => 'adm-2']], $store->fetchAdministrations());
		self::assertSame([['limit' => 100, 'offset' => 0]], $service->queries);
	}//end testOnlyArrayPayloadsAreKept()
}//end class
