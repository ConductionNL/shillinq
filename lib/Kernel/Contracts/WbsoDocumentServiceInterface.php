<?php

/**
 * Contract of WbsoDocumentService
 *
 * The public surface of WbsoDocumentService that other components call, so they depend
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
 * Contract of WbsoDocumentService.
 *
 * @category Kernel
 * @package  OCA\Shillinq\Kernel\Contracts
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/shillinq
 *
 * @spec exclude Structural contract, no functional requirement.
 */
interface WbsoDocumentServiceInterface {
	/**
	 * The administration's financial documents in the list shape.
	 *
	 * @param string $administrationId Administration scope.
	 *
	 * @return array<int,array<string,mixed>>
	 *
	 * @spec exclude Structural contract, no functional requirement.
	 */
	public function getDocumentsByAdministration(string $administrationId): array;

	/**
	 * The administration's financial documents of one type.
	 *
	 * @param string $administrationId Administration scope.
	 * @param string $type One of quote, invoice, credit-note, payment-request, payout.
	 *
	 * @return array<int,array<string,mixed>>
	 *
	 * @throws \InvalidArgumentException When the type is none of those.
	 *
	 * @spec exclude Structural contract, no functional requirement.
	 */
	public function getDocumentsByType(string $administrationId, string $type): array;

	/**
	 * One financial document of the administration, by id or number.
	 *
	 * @param string $administrationId Administration scope.
	 * @param string $documentId The id or document number.
	 *
	 * @return array<string,mixed>|null
	 *
	 * @spec exclude Structural contract, no functional requirement.
	 */
	public function getDocument(string $administrationId, string $documentId): ?array;
}//end interface
