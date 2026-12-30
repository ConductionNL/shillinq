<?php

/**
 * Query path of TransactionalGuard::lockResourceRow.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service\Booking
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

namespace OCA\Shillinq\Tests\Unit\Service\Booking;

use OCA\Shillinq\Service\Booking\TransactionalGuard;
use OCP\DB\IResult;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\DB\QueryBuilder\IQueryFunction;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Inside a transaction the guard selects the object row carrying the
 * resource id FOR UPDATE and reports whether a row was locked.
 *
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
#[CoversClass(\OCA\Shillinq\Service\Booking\TransactionalGuard::class)]
final class TransactionalGuardRowLockQueryTest extends TestCase {

	/**
	 * A connection inside a transaction whose FOR UPDATE select fetches $row.
	 *
	 * @param mixed $row What the statement's fetch() answers.
	 *
	 * @return IDBConnection
	 */
	private function db(mixed $row): IDBConnection {
		$function = $this->createMock(IQueryFunction::class);

		$expr = $this->createMock(IExpressionBuilder::class);
		$expr->expects(self::once())->method('like')
			->with(self::identicalTo($function), ':dcValue1')
			->willReturn('CAST LIKE :dcValue1');

		$query = $this->createMock(IQueryBuilder::class);
		$query->expects(self::once())->method('select')->with('id')->willReturnSelf();
		$query->expects(self::once())->method('from')->with('openregister_objects')->willReturnSelf();
		$query->expects(self::once())->method('where')->with('CAST LIKE :dcValue1')->willReturnSelf();
		$query->expects(self::once())->method('setMaxResults')->with(1)->willReturnSelf();
		$query->method('expr')->willReturn($expr);
		$query->expects(self::once())->method('createFunction')
			->with('CAST("object" AS TEXT)')->willReturn($function);
		$query->expects(self::once())->method('createNamedParameter')
			->with('%"resourceId":"res-7"%')->willReturn(':dcValue1');
		$query->method('getSQL')->willReturn('SELECT id FROM oc_openregister_objects');
		$query->method('getParameters')->willReturn(['dcValue1' => '%"resourceId":"res-7"%']);

		$result = $this->createMock(IResult::class);
		$result->expects(self::once())->method('fetch')->willReturn($row);
		$result->expects(self::once())->method('closeCursor')->willReturn(true);

		$db = $this->createMock(IDBConnection::class);
		$db->method('inTransaction')->willReturn(true);
		$db->method('getQueryBuilder')->willReturn($query);
		$db->expects(self::once())->method('executeQuery')
			->with(
				'SELECT id FROM oc_openregister_objects FOR UPDATE',
				['dcValue1' => '%"resourceId":"res-7"%']
			)
			->willReturn($result);

		return $db;

	}//end db()

	/**
	 * A fetched row means the row is locked.
	 *
	 * @return void
	 */
	public function testAFetchedRowIsLocked(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::never())->method('info');
		$guard = new TransactionalGuard($this->db(row: ['id' => 42]), $logger);

		self::assertTrue($guard->lockResourceRow('res-7'));

	}//end testAFetchedRowIsLocked()

	/**
	 * No row means nothing was locked, without falling back to the log.
	 *
	 * @return void
	 */
	public function testNoRowIsNotLocked(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::never())->method('info');
		$guard = new TransactionalGuard($this->db(row: false), $logger);

		self::assertFalse($guard->lockResourceRow('res-7'));

	}//end testNoRowIsNotLocked()
}//end class
