<?php

/**
 * Transaction Sample Service contract
 *
 * @category Kernel
 * @package  OCA\Shillinq\Kernel\Contracts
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

namespace OCA\Shillinq\Kernel\Contracts;

/**
 * Contract of TransactionSampleService.
 *
 * @category Kernel
 * @package  OCA\Shillinq\Kernel\Contracts
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/shillinq
 *
 * @spec exclude Structural contract, no functional requirement.
 */
interface TransactionSampleServiceInterface {

	/**
	 * A reproducible sample of the posted GL transactions of one period.
	 *
	 * @param string  The administration.
	 * @param string          The fiscal period.
	 * @param int    $sampleSize       How many transactions to draw.
	 * @param string $seed             The seed: the same seed draws the same sample.
	 *
	 * @return array{administrationId: string, periodId: string, sampleSize: int, seed: string, seedHash: string, population: int, results: array<int, array<string, mixed>>}
	 *
	 * @spec openspec/specs/bookkeeping-rekenkamer-audit-pack/spec.md#requirement-an-auditor-draws-a-reproducible-sample-of-posted-transactions-req-rek-002
	 */
	public function sample(string $administrationId, string $periodId, int $sampleSize, string $seed): array;
}//end interface
