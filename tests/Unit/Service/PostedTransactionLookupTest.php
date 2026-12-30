<?php

/**
 * Posted Transaction Lookup Test
 *
 * Unit tests for the lookup of an existing ledger transaction.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://shillinq.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Shillinq\Service\PostedTransactionLookup;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * An existing ledger transaction is found by administration and number, and a failing query reads as none.
 *
 * @spec openspec/changes/inventory-single-posting-path/tasks.md#task-2
 */
#[CoversClass(PostedTransactionLookup::class)]
#[UsesClass(\OCA\Shillinq\Service\SchemaRecordStore::class)]
#[UsesClass(\OCA\Shillinq\Service\RegisterBinding::class)]
#[UsesClass(\OCA\Shillinq\Service\RecordStoreLog::class)]
#[UsesClass(\OCA\Shillinq\Service\RegisterSlug::class)]
#[UsesClass(\OCA\Shillinq\Service\ObjectRows::class)]
class PostedTransactionLookupTest extends TestCase {

	/**
	 * The schema and filters of every query the store sent.
	 *
	 * @var list<array{schema: string, filters: array<string, mixed>}>
	 */
	private array $queries = [];

	/**
	 * The lookup over an object service that answers the given rows, or throws.
	 *
	 * @param list<array<string, mixed>> $rows   The rows every query answers.
	 * @param boolean                    $failing Whether the query throws.
	 *
	 * @return PostedTransactionLookup
	 */
	private function lookup(array $rows=[], bool $failing=false): PostedTransactionLookup {
		$config = $this->createStub(type: IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default=''): string => $default
		);

		$schema  = '';
		$objects = $this->createStub(type: ObjectServiceInterface::class);
		$objects->method('setRegister')->willReturnSelf();
		$objects->method('setSchema')->willReturnCallback(
			function (string $name) use (&$schema, $objects): ObjectServiceInterface {
				$schema = $name;
				return $objects;
			}
		);
		$objects->method('findAll')->willReturnCallback(
			function (array $request=[]) use (&$schema, $rows, $failing): array {
				if ($failing === true) {
					throw new \RuntimeException('query down');
				}

				$this->queries[] = ['schema' => $schema, 'filters' => $request['filters']];
				return $rows;
			}
		);

		return new PostedTransactionLookup(
			objectService: $objects,
			appConfig: $config,
			logger: $this->createStub(type: LoggerInterface::class),
			source: 'PostedTransactionLookupTest'
		);
	}//end lookup()

	/**
	 * The transaction posted under the number is returned from the GLTransaction schema, filtered on both keys.
	 *
	 * @return void
	 */
	public function testExistingFindsTheTransactionByAdministrationAndNumber(): void {
		$transaction = ['id' => 't-1', 'transactionNumber' => 'INV-2026-0001'];
		$lookup      = $this->lookup(rows: [$transaction]);

		self::assertSame(expected: $transaction, actual: $lookup->existing(administrationId: 'adm-1', transactionNumber: 'INV-2026-0001'));
		self::assertSame(
			expected: [['schema' => 'GLTransaction', 'filters' => ['administrationId' => 'adm-1', 'transactionNumber' => 'INV-2026-0001']]],
			actual: $this->queries
		);
	}//end testExistingFindsTheTransactionByAdministrationAndNumber()

	/**
	 * An empty number never matches and sends no query; a number with no row, or a failing query, reads as none.
	 *
	 * @return void
	 */
	public function testExistingIsNullForAnEmptyNumberNoRowOrAFailingQuery(): void {
		$lookup = $this->lookup(rows: [['id' => 't-1']]);
		self::assertNull(actual: $lookup->existing(administrationId: 'adm-1', transactionNumber: ''));
		self::assertSame(expected: [], actual: $this->queries);

		self::assertNull(actual: $this->lookup(rows: [])->existing(administrationId: 'adm-1', transactionNumber: 'INV-1'));
		self::assertNull(actual: $this->lookup(failing: true)->existing(administrationId: 'adm-1', transactionNumber: 'INV-1'));
	}//end testExistingIsNullForAnEmptyNumberNoRowOrAFailingQuery()

	/**
	 * The active inventory config is the active row of the administration on its own schema.
	 *
	 * @return void
	 */
	public function testActiveInventoryConfigReadsTheActiveRowOfTheAdministration(): void {
		$config = ['id' => 'c-1', 'isActive' => true];
		$lookup = $this->lookup(rows: [$config]);

		self::assertSame(expected: $config, actual: $lookup->activeInventoryConfig(administrationId: 'adm-1'));
		self::assertSame(
			expected: [['schema' => 'InventoryGLConfig', 'filters' => ['administrationId' => 'adm-1', 'isActive' => true]]],
			actual: $this->queries
		);
		self::assertNull(actual: $this->lookup(rows: [$config])->activeInventoryConfig(administrationId: ''));
	}//end testActiveInventoryConfigReadsTheActiveRowOfTheAdministration()

	/**
	 * A movement already on the ledger answers not posted, already posted, with the transaction and its number.
	 *
	 * @return void
	 */
	public function testAlreadyPostedNamesTheTransaction(): void {
		$transaction = ['id' => 't-1', 'transactionNumber' => 'INV-2026-0001'];

		self::assertSame(
			expected: ['posted' => false, 'alreadyPosted' => true, 'transaction' => $transaction, 'message' => 'already posted as INV-2026-0001'],
			actual: $this->lookup()->alreadyPosted(transaction: $transaction)
		);
		self::assertSame(expected: 'already posted as ', actual: $this->lookup()->alreadyPosted(transaction: [])['message']);
	}//end testAlreadyPostedNamesTheTransaction()
}//end class
