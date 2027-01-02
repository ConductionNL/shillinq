<?php

/**
 * Unit tests for RegisterQuery.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/budget-projection-engine/spec.md#req-bpe-009
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Shillinq\Service\QueryFailureLog;
use OCA\Shillinq\Service\RegisterQuery;
use OCA\Shillinq\Service\RegisterSlug;
use OCA\Shillinq\Service\ShillinqRegister;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Property-filtered reads against the shillinq register: rows come back as
 * plain arrays, and a failing read is reported and answered with no rows.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
#[CoversClass(RegisterQuery::class)]
#[UsesClass(ShillinqRegister::class)]
#[UsesClass(QueryFailureLog::class)]
#[UsesClass(RegisterSlug::class)]
final class RegisterQueryTest extends TestCase {

	/**
	 * The query over a store whose findAll runs the given callback.
	 *
	 * @param callable        $findAll The findAll behaviour, given the config.
	 * @param LoggerInterface $logger  The logger the failure log writes to.
	 * @param array<int, mixed> $scoped Receives the schema the store was scoped to.
	 *
	 * @return RegisterQuery
	 */
	private function query(callable $findAll, LoggerInterface $logger, array &$scoped): RegisterQuery {
		$store = $this->createStub(type: ObjectServiceInterface::class);
		$store->method('setRegister')->willReturnSelf();
		$store->method('setSchema')->willReturnCallback(
			function (string|int $schema) use (&$scoped, $store) {
				$scoped[] = (string)$schema;
				return $store;
			}
		);
		$store->method('findAll')->willReturnCallback(static fn (array $config = []): array => $findAll($config));

		$register = new ShillinqRegister(appConfig: $this->createStub(type: IAppConfig::class), objectService: $store);

		return new RegisterQuery(register: $register, failureLog: new QueryFailureLog(logger: $logger, component: 'BudgetProjection'));
	}//end query()

	/**
	 * Array rows pass, entity rows unwrap to their payload, anything else is dropped.
	 *
	 * @return void
	 */
	public function testRowsComeBackAsPlainArraysAndTheRestIsDropped(): void {
		$entity = new class() {
			/**
			 * The payload.
			 *
			 * @return array<string, string>
			 */
			public function getObject(): array {
				return ['id' => 'from-entity'];
			}
		};
		$broken = new class() {
			/**
			 * A payload that is not an array.
			 *
			 * @return string
			 */
			public function getObject(): string {
				return 'not-an-array';
			}
		};
		$scoped = [];
		$query  = $this->query(
			static fn (): array => [['id' => 'plain'], $entity, $broken, new \stdClass(), 'text', null],
			$this->createStub(type: LoggerInterface::class),
			$scoped
		);

		$rows = $query->rows(schema: 'BudgetLine', filters: ['year' => 2026]);

		self::assertSame([['id' => 'plain'], ['id' => 'from-entity']], $rows);
		self::assertSame(['BudgetLine'], $scoped);
	}//end testRowsComeBackAsPlainArraysAndTheRestIsDropped()

	/**
	 * The filters reach the store inside the find config.
	 *
	 * @return void
	 */
	public function testTheFiltersReachTheStore(): void {
		$seen   = [];
		$scoped = [];
		$query  = $this->query(
			static function (array $config) use (&$seen): array {
				$seen = $config;
				return [];
			},
			$this->createStub(type: LoggerInterface::class),
			$scoped
		);

		self::assertSame([], $query->rows(schema: 'BudgetLine', filters: ['year' => 2026, 'status' => 'open']));
		self::assertSame(['filters' => ['year' => 2026, 'status' => 'open']], $seen);
	}//end testTheFiltersReachTheStore()

	/**
	 * A failing read is reported for its schema and answers with no rows.
	 *
	 * @return void
	 */
	public function testAFailingReadIsReportedAndAnswersWithNoRows(): void {
		$logger = $this->createMock(type: LoggerInterface::class);
		$logger->expects(self::once())->method('error')->with(
			'BudgetProjection: failed to query OpenRegister',
			['schema' => 'BudgetLine', 'exception' => 'register unavailable']
		);
		$scoped = [];
		$query  = $this->query(
			static function (): array {
				throw new \RuntimeException('register unavailable');
			},
			$logger,
			$scoped
		);

		self::assertSame([], $query->rows(schema: 'BudgetLine', filters: []));
	}//end testAFailingReadIsReportedAndAnswersWithNoRows()
}//end class
