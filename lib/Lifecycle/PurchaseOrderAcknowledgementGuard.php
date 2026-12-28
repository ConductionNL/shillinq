<?php

/**
 * Purchase Order Acknowledgement Guard
 *
 * The precondition on the acknowledge transition: an issued order is acknowledged once.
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
 * @spec openspec/changes/portal-supplier-po-acknowledgement/specs/portal-supplier-po-acknowledgement/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Lifecycle;

use OCA\OpenRegister\Lifecycle\GuardResult;
use OCA\OpenRegister\Lifecycle\LifecycleGuardInterface;

/**
 * Refuses an acknowledgement of an order that is not issued or already acknowledged.
 *
 * @spec openspec/changes/portal-supplier-po-acknowledgement/specs/portal-supplier-po-acknowledgement/spec.md
 */
class PurchaseOrderAcknowledgementGuard implements LifecycleGuardInterface {

	public const REFUSAL_ALREADY = 'This purchase order has already been acknowledged.';

	public const REFUSAL_NOT_ISSUED = 'Only an issued purchase order can be acknowledged.';

	/**
	 * Allow the acknowledgement only for a `sent` order without an acknowledgedAt.
	 *
	 * @param array<string, mixed> $object The purchase order.
	 * @param string               $action The transition name.
	 * @param string               $userId The acting user, empty for a system run.
	 *
	 * @return GuardResult The verdict.
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) The guard interface fixes the signature.
	 *
	 * @spec openspec/changes/portal-supplier-po-acknowledgement/specs/portal-supplier-po-acknowledgement/spec.md
	 */
	public function check(array $object, string $action, string $userId): GuardResult {
		if ((string)($object['statusCode'] ?? '') !== 'sent') {
			return GuardResult::deny(self::REFUSAL_NOT_ISSUED);
		}

		if (trim((string)($object['acknowledgedAt'] ?? '')) !== '') {
			return GuardResult::deny(self::REFUSAL_ALREADY);
		}

		return GuardResult::allow();
	}//end check()
}//end class
