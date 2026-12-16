<?php

/**
 * WBSO Transaction Service
 *
 * The Bookkeeping > Transactions list reads the ledger: the administration's
 * GLTransaction rows, each with the sum of its debit GLLine amounts. The
 * register holds no separate Transaction schema, and postings go through the
 * ledger's own balanced posting path, so this service only reads.
 *
 * @category Service
 * @package  OCA\Shillinq\Service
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

namespace OCA\Shillinq\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Shillinq\Kernel\Contracts\WbsoTransactionServiceInterface;
use OCA\Shillinq\Support\RegisterSlug;
use OCA\Shillinq\Util\ObjectIdentifier;
use OCP\IAppConfig;

/**
 * Reads ledger transactions in the Transactions list shape.
 *
 * @spec openspec/changes/archive/2026-12-07-wbso-lists-read-the-ledger/tasks.md#task-1.1
 */
class WbsoTransactionService implements WbsoTransactionServiceInterface {
	/**
	 * The journal type of a GLTransaction that names none.
	 *
	 * @var string
	 */
	private const DEFAULT_TYPE = 'manual';

	/**
	 * Rows per page.
	 *
	 * @var integer
	 */
	private const PAGE = 200;

	/**
	 * A ceiling on pages, so a store that ignores `offset` cannot loop forever.
	 *
	 * @var integer
	 */
	private const MAX_PAGES = 50;

	/**
	 * Constructor.
	 *
	 * @param IAppConfig $appConfig App config, for the register slug.
	 * @param ObjectServiceInterface $objectService OpenRegister object service.
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly ObjectServiceInterface $objectService,
	) {
	}//end __construct()

	/**
	 * The administration's ledger transactions, filtered.
	 *
	 * @param string $administrationId Administration scope.
	 * @param array<string,string> $filters Optional status, type, dateFrom, dateTo.
	 *
	 * @return array<int,array<string,mixed>> Rows in the list shape.
	 *
	 * @spec openspec/changes/archive/2026-12-07-wbso-lists-read-the-ledger/tasks.md#task-1.1
	 */
	public function listTransactions(string $administrationId, array $filters = []): array {
		$transactions = array_values(
			array_filter(
				$this->all(schema: 'GLTransaction', filters: ['administrationId' => $administrationId]),
				static fn (array $row): bool => self::matches(row: self::shape(transaction: $row, amount: null), filters: $filters)
			)
		);

		$amounts = $this->debitTotals(transactions: $transactions);

		return array_map(
			static fn (array $row): array => self::shape(transaction: $row, amount: ($amounts[(string)($row['id'] ?? '')] ?? null)),
			$transactions
		);

	}//end listTransactions()

	/**
	 * One ledger transaction of the administration, by id or number.
	 *
	 * @param string $administrationId Administration scope.
	 * @param string $transactionId The id or transactionNumber.
	 *
	 * @return array<string,mixed>|null The row, null when the administration has none such.
	 *
	 * @spec openspec/changes/archive/2026-12-07-wbso-lists-read-the-ledger/tasks.md#task-1.1
	 */
	public function getTransaction(string $administrationId, string $transactionId): ?array {
		foreach ($this->listTransactions(administrationId: $administrationId) as $row) {
			if ($row['id'] === $transactionId || $row['transactionNumber'] === $transactionId) {
				return $row;
			}
		}

		return null;

	}//end getTransaction()

	/**
	 * Per transaction id: the sum of its debit line amounts. Lines are read
	 * once per fiscal period the transactions fall in, not once per row.
	 *
	 * @param array<int,array<string,mixed>> $transactions The transactions.
	 *
	 * @return array<string,float>
	 */
	private function debitTotals(array $transactions): array {
		$ids = [];
		$periods = [];
		foreach ($transactions as $row) {
			$ids[(string)($row['id'] ?? '')] = true;
			$periods[(string)($row['periodId'] ?? '')] = true;
		}

		unset($ids[''], $periods['']);

		$totals = [];
		foreach (array_keys($periods) as $periodId) {
			foreach ($this->all(schema: 'GLLine', filters: ['periodId' => (string)$periodId]) as $line) {
				$transactionId = (string)($line['transactionId'] ?? '');
				if (isset($ids[$transactionId]) === false || ($line['side'] ?? '') !== 'debit' || is_numeric($line['amount'] ?? null) === false) {
					continue;
				}

				$totals[$transactionId] = round(($totals[$transactionId] ?? 0.0) + (float)$line['amount'], 2);
			}
		}

		return $totals;

	}//end debitTotals()

	/**
	 * A GLTransaction in the list shape.
	 *
	 * @param array<string,mixed> $transaction The GLTransaction.
	 * @param float|null $amount The debit total, null when no line was found.
	 *
	 * @return array<string,mixed>
	 */
	private static function shape(array $transaction, ?float $amount): array {
		$type = (string)($transaction['journalType'] ?? '');
		if ($type === '') {
			$type = self::DEFAULT_TYPE;
		}

		return [
			'id' => (string)($transaction['id'] ?? ''),
			'transactionNumber' => (string)($transaction['transactionNumber'] ?? ''),
			'transactionType' => $type,
			'transactionDate' => substr((string)($transaction['postingDate'] ?? ''), 0, 10),
			'description' => (string)($transaction['description'] ?? ''),
			'amount' => $amount,
			'currency' => (string)($transaction['currency'] ?? ''),
			'status' => (string)($transaction['state'] ?? ''),
			'periodId' => (string)($transaction['periodId'] ?? ''),
		];

	}//end shape()

	/**
	 * Whether a row passes the status, type and date filters.
	 *
	 * @param array<string,mixed> $row The row in the list shape.
	 * @param array<string,string> $filters The filters.
	 *
	 * @return bool
	 */
	private static function matches(array $row, array $filters): bool {
		$wanted = [
			'status' => (string)($filters['status'] ?? ''),
			'transactionType' => (string)($filters['type'] ?? ''),
		];
		foreach ($wanted as $field => $value) {
			if ($value !== '' && $row[$field] !== $value) {
				return false;
			}
		}

		$from = (string)($filters['dateFrom'] ?? '');
		$until = (string)($filters['dateTo'] ?? '');

		return ($from === '' || $row['transactionDate'] >= $from) && ($until === '' || $row['transactionDate'] <= $until);

	}//end matches()

	/**
	 * Every object of a schema that matches the filters, page by page.
	 *
	 * @param string $schema The schema.
	 * @param array<string,string> $filters The filters.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function all(string $schema, array $filters): array {
		$scoped = $this->objectService->setRegister($this->register())->setSchema($schema);

		$kept = [];
		for ($page = 0; $page < self::MAX_PAGES; $page++) {
			$rows = $scoped->findAll(['filters' => $filters, 'limit' => self::PAGE, 'offset' => ($page * self::PAGE)]);
			foreach ($rows as $row) {
				$record = ObjectIdentifier::recordWithId(candidate: $row);
				if ($record !== null) {
					$kept[] = $record;
				}
			}

			if (count($rows) < self::PAGE) {
				break;
			}
		}

		return $kept;

	}//end all()

	/**
	 * The register slug.
	 *
	 * @return string
	 */
	private function register(): string {
		return RegisterSlug::fromConfig(config: $this->appConfig);
	}//end register()
}//end class
