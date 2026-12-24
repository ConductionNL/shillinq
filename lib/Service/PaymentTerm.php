<?php

/**
 * The payment term a customer without its own term is invoiced with.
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
 * @spec openspec/changes/payment-term-default-14/specs/bookkeeping-accounts-receivable-core/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service;

/**
 * One home for the default payment term: CustomerMaster.paymentTermDays's
 * schema default (register.d/zzzzzzz-customer-payment-term-default.json) and
 * every invoice path's fallback for a customer that carries no term read it.
 *
 * @spec openspec/changes/payment-term-default-14/specs/bookkeeping-accounts-receivable-core/spec.md
 */
final class PaymentTerm {

	/**
	 * Days after the invoice date an invoice is due when the customer has no term.
	 *
	 * @var int
	 */
	public const DEFAULT_DAYS = 14;

	/**
	 * Constants only.
	 */
	private function __construct() {
	}//end __construct()
}//end class
