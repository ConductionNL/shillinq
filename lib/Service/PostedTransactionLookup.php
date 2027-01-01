<?php

/**
 * Posted transaction lookup
 *
 * Finds the GLTransaction a posting service already wrote for a movement,
 * by the deterministic transaction number the service gives it. The three
 * inventory posting paths (COGS on a sale dispatch, GR/IR clearing on a goods
 * receipt, the count-variance adjustment) ask it before they write, so a
 * second post of the same movement creates no second transaction.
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
 * @spec openspec/changes/inventory-single-posting-path/tasks.md#task-2
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCP\IAppConfig;
use Psr\Log\LoggerInterface;

/**
 * Reads an existing GLTransaction by administration and transaction number.
 *
 * @spec openspec/changes/inventory-single-posting-path/tasks.md#task-2
 */
final class PostedTransactionLookup {

	/**
	 * The schema the ledger transactions live on.
	 */
	public const SCHEMA = 'GLTransaction';

	/**
	 * Build the lookup on the app's register.
	 *
	 * @param ObjectServiceInterface $objectService OpenRegister's object service.
	 * @param IAppConfig $appConfig App config for the register slug.
	 * @param LoggerInterface $logger Logger for a failing query.
	 * @param string $source The service asking, named in the log.
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
		private readonly IAppConfig $appConfig,
		private readonly LoggerInterface $logger,
		private readonly string $source,
	) {
	}//end __construct()

	/**
	 * The transaction already posted under this number, or null.
	 *
	 * An empty transaction number never matches. A failing query reads as
	 * no transaction, so the caller posts as it did before this lookup.
	 *
	 * @param string $administrationId The administration the posting belongs to.
	 * @param string $transactionNumber The deterministic transaction number.
	 *
	 * @return array<string,mixed>|null The existing transaction, or null.
	 *
	 * @spec openspec/changes/inventory-single-posting-path/tasks.md#task-2
	 */
	public function existing(string $administrationId, string $transactionNumber): ?array {
		if ($transactionNumber === '') {
			return null;
		}

		return $this->store()->findOne(
			schema: self::SCHEMA,
			filters: [
				'administrationId' => $administrationId,
				'transactionNumber' => $transactionNumber,
			]
		);
	}//end existing()

	/**
	 * The administration's active InventoryGLConfig row, or null.
	 *
	 * @param string $administrationId The administration.
	 *
	 * @return array<string,mixed>|null The config row, or null when none is active.
	 *
	 * @spec openspec/specs/inventory-cogs-posting/spec.md
	 */
	public function activeInventoryConfig(string $administrationId): ?array {
		if ($administrationId === '') {
			return null;
		}

		return $this->store()->findOne(
			schema: 'InventoryGLConfig',
			filters: ['administrationId' => $administrationId, 'isActive' => true]
		);
	}//end activeInventoryConfig()

	/**
	 * The record store on the app's register, logging as the asking service.
	 *
	 * @return SchemaRecordStore The record store.
	 */
	private function store(): SchemaRecordStore {
		return new SchemaRecordStore(
			binding: new RegisterBinding(objectService: $this->objectService, appConfig: $this->appConfig),
			log: new RecordStoreLog(logger: $this->logger, source: $this->source)
		);
	}//end store()

	/**
	 * The not-posted result for a movement that is already on the ledger.
	 *
	 * @param array<string,mixed> $transaction The existing transaction.
	 *
	 * @return array<string,mixed> Result envelope.
	 *
	 * @spec openspec/changes/inventory-single-posting-path/tasks.md#task-2
	 */
	public function alreadyPosted(array $transaction): array {
		return [
			'posted' => false,
			'alreadyPosted' => true,
			'transaction' => $transaction,
			'message' => 'already posted as ' . (string)($transaction['transactionNumber'] ?? ''),
		];
	}//end alreadyPosted()
}//end class
