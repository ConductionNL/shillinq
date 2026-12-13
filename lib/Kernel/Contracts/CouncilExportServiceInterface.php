<?php

/**
 * Council Export Service contract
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
 * Contract of CouncilExportService.
 *
 * @category Kernel
 * @package  OCA\Shillinq\Kernel\Contracts
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/shillinq
 *
 * @spec exclude Structural contract, no functional requirement.
 */
interface CouncilExportServiceInterface {

	/**
	 * The posted GL transactions of one period with their personal details redacted.
	 *
	 * @param string $administrationId The administration.
	 * @param string $periodId         The fiscal period.
	 *
	 * @return array<string, mixed> administrationId, periodId, transactions, accountTotals.
	 *
	 * @spec openspec/specs/bookkeeping-rekenkamer-audit-pack/spec.md#requirement-council-members-get-the-posted-transactions-of-a-period-without-personal-details-req-rek-003
	 */
	public function export(string $administrationId, string $periodId): array;
}//end interface
