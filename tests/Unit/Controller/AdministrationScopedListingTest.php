<?php

/**
 * Unit tests for the AdministrationScopedListing trait.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Controller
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

namespace OCA\Shillinq\Tests\Unit\Controller;

use OCA\Shillinq\Controller\AdministrationScopedListing;
use OCA\Shillinq\Kernel\Contracts\AdministrationContextServiceInterface;
use OCP\AppFramework\Http;
use PHPUnit\Framework\TestCase;

final class AdministrationScopedListingTest extends TestCase {
	/**
	 * Harness using the trait over a context and a fake object service.
	 *
	 * @param array<int, string>          $ids  Accessible administration ids.
	 * @param array<string, array<mixed>> $rows Rows per administration id.
	 * @param array<int, array<mixed>>    $log  Filters the service was asked for.
	 *
	 * @return object
	 */
	private function harness(array $ids, array $rows, array &$log): object {
		$context = $this->createMock(AdministrationContextServiceInterface::class);
		$context->method('accessibleAdministrationIds')->willReturn($ids);

		$service = new class ($rows, $log) {
			public function __construct(private array $rows, private array &$log) {
			}

			public function setRegister(string $register): static {
				return $this;
			}

			public function setSchema(string $schema): static {
				return $this;
			}

			public function findAll(array $query): array {
				$this->log[] = $query['filters'];
				return $this->rows[$query['filters']['administrationId']] ?? [];
			}
		};

		return new class ($context, $service) {
			use AdministrationScopedListing;

			public function __construct(private object $context, private object $objectService) {
			}

			public function rows(string $schema, array $filter): array {
				return $this->scopedRows($schema, $filter);
			}

			public function response(array $rows): mixed {
				return self::listed($rows);
			}
		};

	}//end harness()

	/**
	 * Rows of every accessible administration are merged, each queried under its own id.
	 *
	 * @return void
	 */
	public function testQueriesEachAccessibleAdministration(): void {
		$log  = [];
		$list = $this->harness(['a1', 'a2'], ['a1' => [['id' => 1]], 'a2' => [['id' => 2], ['id' => 3]]], $log);

		self::assertSame([['id' => 1], ['id' => 2], ['id' => 3]], $list->rows('invoice', ['status' => 'open']));
		self::assertSame(
			[['status' => 'open', 'administrationId' => 'a1'], ['status' => 'open', 'administrationId' => 'a2']],
			$log
		);

	}//end testQueriesEachAccessibleAdministration()

	/**
	 * No accessible administrations means no queries and an empty list.
	 *
	 * @return void
	 */
	public function testNoAdministrationsMeansNoRows(): void {
		$log  = [];
		$list = $this->harness([], [], $log);

		self::assertSame([], $list->rows('invoice', []));
		self::assertSame([], $log);

	}//end testNoAdministrationsMeansNoRows()

	/**
	 * The listing response carries rows, a total and status 200.
	 *
	 * @return void
	 */
	public function testListedResponseShape(): void {
		$log      = [];
		$response = $this->harness([], [], $log)->response([['id' => 1], ['id' => 2]]);

		self::assertSame(Http::STATUS_OK, $response->getStatus());
		self::assertSame(['data' => [['id' => 1], ['id' => 2]], 'total' => 2], $response->getData());

	}//end testListedResponseShape()
}//end class
