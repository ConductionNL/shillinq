<?php

/**
 * Contract invoice context
 *
 * Who an invoice of a contract is for: the contract id, the customer billed
 * and the yearly billing day.
 *
 * @category Service
 * @package  OCA\Shillinq\Service\Billing
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/recurring-invoicing/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service\Billing;

/**
 * The ids and billing day a contract's invoices are written with.
 *
 * @spec openspec/specs/recurring-invoicing/spec.md
 */
final class ContractInvoiceContext {

	/**
	 * Constructor.
	 *
	 * @param string                $contractId The contract id.
	 * @param string                $customerId The shillinq customer billed.
	 * @param array{0: int, 1: int} $billingDay The yearly billing day, as [month, day].
	 */
	public function __construct(
		public readonly string $contractId,
		public readonly string $customerId,
		public readonly array $billingDay=[12, 1],
	) {
	}//end __construct()
}//end class
