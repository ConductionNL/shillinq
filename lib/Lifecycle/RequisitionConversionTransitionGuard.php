<?php

/**
 * Requisition Conversion Transition Guard
 *
 * Lets OpenRegister's lifecycle call the guard the Requisition schema names on
 * `convertToPO`, `RequisitionConversionGuard::canConvert`. The tag was never
 * registered, so OpenRegister refused every conversion after the purchase
 * order had already been created: the requisition stayed `approved` and the
 * caller got a 409 (the same gap as shillinq#433 for the commitment guards).
 *
 * The incoming data already says `converted`, so the guard judges the STORED
 * requisition: it may be converted only while it is `approved`.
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
 * @spec openspec/specs/purchase-requisition/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Lifecycle;

use OCA\OpenRegister\Lifecycle\GuardResult;
use OCA\OpenRegister\Lifecycle\LifecycleGuardContext;
use OCA\OpenRegister\Lifecycle\LifecycleTransitionGuardInterface;
use OCA\Shillinq\Kernel\Contracts\RequisitionConversionGuardInterface;

/**
 * Adapts RequisitionConversionGuard::canConvert to OpenRegister's transition guard.
 *
 * @spec openspec/specs/purchase-requisition/spec.md
 */
final class RequisitionConversionTransitionGuard implements LifecycleTransitionGuardInterface {

	/**
	 * The refusal a caller sees.
	 */
	private const DENY = 'Only an approved requisition can be converted to a purchase order.';

	/**
	 * Constructor.
	 *
	 * @param RequisitionConversionGuardInterface $guard The status precondition.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly RequisitionConversionGuardInterface $guard,
	) {
	}//end __construct()

	/**
	 * Judge the stored requisition: it must still be `approved`.
	 *
	 * @param LifecycleGuardContext $context The incoming data, the stored object, the action and the caller.
	 *
	 * @return GuardResult
	 *
	 * @spec openspec/specs/purchase-requisition/spec.md
	 */
	public function checkTransition(LifecycleGuardContext $context): GuardResult {
		return $this->verdict(allowed: $this->guard->canConvert(requisitionId: $context->uuid(), object: $context->storedData()));
	}//end checkTransition()

	/**
	 * Without the stored object, let the guard read the requisition from the register.
	 *
	 * @param array<string,mixed> $object The incoming data.
	 * @param string              $action The transition.
	 * @param string              $userId The caller.
	 *
	 * @return GuardResult
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) The interface fixes the signature.
	 *
	 * @spec openspec/specs/purchase-requisition/spec.md
	 */
	public function check(array $object, string $action, string $userId): GuardResult {
		$id = (string)($object['id'] ?? ($object['@self']['id'] ?? ''));

		return $this->verdict(allowed: $id !== '' && $this->guard->canConvert(requisitionId: $id));
	}//end check()

	/**
	 * The guard's answer as a GuardResult.
	 *
	 * @param bool $allowed Whether the conversion may go ahead.
	 *
	 * @return GuardResult
	 */
	private function verdict(bool $allowed): GuardResult {
		if ($allowed === true) {
			return GuardResult::allow();
		}

		return GuardResult::deny(self::DENY);
	}//end verdict()
}//end class
