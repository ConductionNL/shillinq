<?php

/**
 * Blocked Payee Refusal
 *
 * The one message a supplier invoice of a blocked payee is refused with, on
 * the path without an order and on the three-way match alike.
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

/**
 * Words the refusal for an invoice whose payee is on hold.
 *
 * @spec openspec/specs/bookkeeping-accounts-payable-core/spec.md#req-ap-002
 */
class BlockedPayeeRefusal {

	/**
	 * The refusal for the payee, or null when it is not blocked.
	 *
	 * @param array<string, mixed> $payee The payee.
	 *
	 * @return string|null
	 *
	 * @spec openspec/specs/bookkeeping-accounts-payable-core/spec.md#req-ap-002
	 */
	public function forPayee(array $payee): string|null {
		if (($payee['lifecycleState'] ?? '') !== 'blocked') {
			return null;
		}

		$reason = trim((string)($payee['paymentBlockReason'] ?? ''));
		if ($reason === '') {
			return 'The invoice cannot be booked: its supplier is blocked. Unblock the supplier first.';
		}

		return sprintf('The invoice cannot be booked: its supplier is blocked (%s). Unblock the supplier first.', $reason);

	}//end forPayee()
}//end class
