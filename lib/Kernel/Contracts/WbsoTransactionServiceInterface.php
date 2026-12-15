<?php

/**
 * Contract of WbsoTransactionService
 *
 * The public surface of WbsoTransactionService that other components call, so they depend
 * on this contract instead of the implementation.
 *
 * @category  Kernel
 * @package   OCA\Shillinq\Kernel\Contracts
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/shillinq
 *
 * @spec exclude Structural contract, no functional requirement.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Kernel\Contracts;

/**
 * Contract of WbsoTransactionService.
 *
 * @category Kernel
 * @package  OCA\Shillinq\Kernel\Contracts
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/shillinq
 *
 * @spec exclude Structural contract, no functional requirement.
 */
interface WbsoTransactionServiceInterface {
	/**
	 * The administration's ledger transactions in the list shape, filtered.
	 *
	 * @param string $administrationId Administration scope.
	 * @param array<string,string> $filters Optional status, type, dateFrom, dateTo.
	 *
	 * @return array<int,array<string,mixed>>
	 *
	 * @spec exclude Structural contract, no functional requirement.
	 */
	public function listTransactions(string $administrationId, array $filters = []): array;

	/**
	 * One ledger transaction of the administration, by id or number.
	 *
	 * @param string $administrationId Administration scope.
	 * @param string $transactionId The id or transactionNumber.
	 *
	 * @return array<string,mixed>|null
	 *
	 * @spec exclude Structural contract, no functional requirement.
	 */
	public function getTransaction(string $administrationId, string $transactionId): ?array;
}//end interface
