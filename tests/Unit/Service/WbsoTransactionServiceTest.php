<?php

/**
 * Unit tests for WbsoTransactionService.
 *
 * The Transactions list reads GLTransaction rows of the administration, each
 * with the sum of its debit GLLine amounts (REQ-WBSO-008).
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
 * @spec openspec/changes/archive/2026-12-07-wbso-lists-read-the-ledger/tasks.md#task-1.1
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\Shillinq\Service\WbsoTransactionService;
use OCA\Shillinq\Tests\Unit\Service\Support\DuckObjectServiceAdapter;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/changes/archive/2026-12-07-wbso-lists-read-the-ledger/tasks.md#task-1.1
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
final class WbsoTransactionServiceTest extends TestCase {
	/**
	 * The in-memory store: schema => rows, and the reads it served.
	 *
	 * @var object
	 */
	private object $store;

	/**
	 * Build the service over an in-memory store.
	 *
	 * @param array<string,array<int,array<string,mixed>>> $rows Per schema the rows.
	 *
	 * @return WbsoTransactionService
	 */
	private function service(array $rows): WbsoTransactionService {
		$this->store = new class($rows) {
			/**
			 * The schema set last.
			 *
			 * @var string
			 */
			private string $schema = '';

			/**
			 * The reads served, as "schema filters".
			 *
			 * @var array<int,string>
			 */
			public array $reads = [];

			/**
			 * Constructor.
			 *
			 * @param array<string,array<int,array<string,mixed>>> $rows Per schema the rows.
			 */
			public function __construct(public array $rows) {
			}

			/**
			 * Fluent.
			 *
			 * @param string $register Register.
			 *
			 * @return static
			 */
			public function setRegister(string $register): static {
				return $this;
			}

			/**
			 * Fluent.
			 *
			 * @param string $schema Schema.
			 *
			 * @return static
			 */
			public function setSchema(string $schema): static {
				$this->schema = $schema;
				return $this;
			}

			/**
			 * The rows of the schema that match the filters.
			 *
			 * @param array<string,mixed> $query Query.
			 *
			 * @return array<int,array<string,mixed>>
			 */
			public function findAll(array $query = []): array {
				$filters = ($query['filters'] ?? []);
				$this->reads[] = $this->schema . ' ' . json_encode($filters);
				return array_values(
					array_filter(
						($this->rows[$this->schema] ?? []),
						static fn (array $row): bool => array_intersect_assoc($filters, $row) === $filters
					)
				);
			}
		};

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn('shillinq');

		return new WbsoTransactionService(appConfig: $appConfig, objectService: new DuckObjectServiceAdapter($this->store));

	}//end service()

	/**
	 * Two transactions of adm-1, one of adm-2, and their lines.
	 *
	 * @return array<string,array<int,array<string,mixed>>>
	 */
	private static function ledger(): array {
		return [
			'GLTransaction' => [
				['id' => 'tx-1', 'transactionNumber' => 'MEM-2026-0007', 'postingDate' => '2026-03-31T00:00:00+00:00', 'periodId' => '2026-Q1', 'currency' => 'EUR', 'description' => 'Accrual', 'state' => 'posted', 'administrationId' => 'adm-1'],
				['id' => 'tx-2', 'transactionNumber' => 'BNK-2026-0001', 'postingDate' => '2026-04-02', 'periodId' => '2026-Q2', 'currency' => 'EUR', 'description' => 'Bank', 'state' => 'draft', 'journalType' => 'bank', 'administrationId' => 'adm-1'],
				['id' => 'tx-9', 'transactionNumber' => 'MEM-OTHER', 'postingDate' => '2026-03-01', 'periodId' => '2026-Q1', 'currency' => 'EUR', 'description' => 'Other', 'state' => 'posted', 'administrationId' => 'adm-2'],
			],
			'GLLine' => [
				['id' => 'l-1', 'transactionId' => 'tx-1', 'side' => 'debit', 'amount' => 100.0, 'periodId' => '2026-Q1'],
				['id' => 'l-2', 'transactionId' => 'tx-1', 'side' => 'debit', 'amount' => '25.50', 'periodId' => '2026-Q1'],
				['id' => 'l-3', 'transactionId' => 'tx-1', 'side' => 'credit', 'amount' => 125.5, 'periodId' => '2026-Q1'],
				['id' => 'l-9', 'transactionId' => 'tx-9', 'side' => 'debit', 'amount' => 999.0, 'periodId' => '2026-Q1'],
			],
		];

	}//end ledger()

	/**
	 * The list reads the administration's GLTransaction rows in the list shape,
	 * the amount from the debit lines and null when no line was found.
	 *
	 * @return void
	 */
	public function testTheListReadsTheLedgerOfTheAdministration(): void {
		$rows = $this->service(self::ledger())->listTransactions('adm-1');

		self::assertSame(
			[
				['id' => 'tx-1', 'transactionNumber' => 'MEM-2026-0007', 'transactionType' => 'manual', 'transactionDate' => '2026-03-31', 'description' => 'Accrual', 'amount' => 125.5, 'currency' => 'EUR', 'status' => 'posted', 'periodId' => '2026-Q1'],
				['id' => 'tx-2', 'transactionNumber' => 'BNK-2026-0001', 'transactionType' => 'bank', 'transactionDate' => '2026-04-02', 'description' => 'Bank', 'amount' => null, 'currency' => 'EUR', 'status' => 'draft', 'periodId' => '2026-Q2'],
			],
			$rows
		);
		self::assertSame(
			['GLTransaction {"administrationId":"adm-1"}', 'GLLine {"periodId":"2026-Q1"}', 'GLLine {"periodId":"2026-Q2"}'],
			$this->store->reads,
			'one transaction read and one line read per period, not one per row'
		);

	}//end testTheListReadsTheLedgerOfTheAdministration()

	/**
	 * Status, type and date filters narrow the list.
	 *
	 * @return void
	 */
	public function testFiltersNarrowTheList(): void {
		$service = $this->service(self::ledger());

		self::assertSame(['tx-2'], array_column($service->listTransactions('adm-1', ['status' => 'draft']), 'id'));
		self::assertSame(['tx-2'], array_column($service->listTransactions('adm-1', ['type' => 'bank']), 'id'));
		self::assertSame(['tx-1'], array_column($service->listTransactions('adm-1', ['dateFrom' => '2026-03-01', 'dateTo' => '2026-03-31']), 'id'));
		self::assertSame([], $service->listTransactions('adm-1', ['status' => 'reversed']));
		self::assertSame(['tx-1'], array_column($service->listTransactions('adm-1', ['status' => '', 'type' => 'manual']), 'id'));

	}//end testFiltersNarrowTheList()

	/**
	 * One transaction is found by id or number, only in its administration.
	 *
	 * @return void
	 */
	public function testOneTransactionByIdOrNumber(): void {
		$service = $this->service(self::ledger());

		self::assertSame(125.5, $service->getTransaction('adm-1', 'tx-1')['amount']);
		self::assertSame('tx-2', $service->getTransaction('adm-1', 'BNK-2026-0001')['id']);
		self::assertNull($service->getTransaction('adm-1', 'tx-9'), 'another administration\'s transaction is not found');
		self::assertNull($service->getTransaction('adm-1', 'nope'));

	}//end testOneTransactionByIdOrNumber()
}//end class
