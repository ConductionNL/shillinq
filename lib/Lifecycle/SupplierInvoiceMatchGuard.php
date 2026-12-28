<?php

/**
 * Supplier Invoice Match Guard
 *
 * The `requires` of the SupplierInvoice transitions that enter and approve the
 * three-way match: an invoice of a blocked payee does not go through it, so a
 * credit hold stops invoices with an order as well as those without one.
 *
 * @category Lifecycle
 * @package  OCA\Shillinq\Lifecycle
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bookkeeping-accounts-payable-core/spec.md#req-ap-002
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Lifecycle;

use OCA\OpenRegister\Lifecycle\GuardResult;
use OCA\OpenRegister\Lifecycle\LifecycleGuardInterface;
use OCA\Shillinq\Kernel\Contracts\SupplierInvoiceChecksInterface;
use Throwable;

/**
 * Refuses the three-way match for an invoice whose payee is blocked.
 *
 * @spec openspec/specs/bookkeeping-accounts-payable-core/spec.md#req-ap-002
 */
class SupplierInvoiceMatchGuard implements LifecycleGuardInterface {

	/**
	 * Constructor.
	 *
	 * @param SupplierInvoiceChecksInterface $checks  The shared supplier invoice checks.
	 * @param BlockedPayeeRefusal            $refusal The blocked-payee message, shared with the booking guard.
	 */
	public function __construct(
		private readonly SupplierInvoiceChecksInterface $checks,
		private readonly BlockedPayeeRefusal $refusal = new BlockedPayeeRefusal(),
	) {

	}//end __construct()

	/**
	 * Allow the transition, or refuse it naming the payee's block.
	 *
	 * @param array<string, mixed> $object The SupplierInvoice.
	 * @param string               $action The transition name.
	 * @param string               $userId The acting user.
	 *
	 * @return GuardResult
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) The signature is LifecycleGuardInterface's.
	 *
	 * @spec openspec/specs/bookkeeping-accounts-payable-core/spec.md#req-ap-002
	 */
	public function check(array $object, string $action, string $userId): GuardResult {
		try {
			$payee = $this->checks->payee(supplierId: (string)($object['supplierId'] ?? ''));
		} catch (Throwable $e) {
			return GuardResult::deny('The invoice cannot be matched: its supplier could not be checked.');
		}

		if ($payee !== null) {
			$refusal = $this->refusal->forPayee(payee: $payee);
			if ($refusal !== null) {
				return GuardResult::deny($refusal);
			}
		}

		return GuardResult::allow();

	}//end check()
}//end class
