<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * First Denying Guard
 *
 * Runs several lifecycle guards for one `requires` tag, in order, and answers
 * with the first refusal. A transition names one guard tag; when a register
 * fragment replaces the base declaration's tag, this keeps both checks.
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
 * @spec openspec/specs/expense-capture-core/spec.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\Lifecycle;

use OCA\OpenRegister\Lifecycle\GuardResult;
use OCA\OpenRegister\Lifecycle\LifecycleGuardInterface;

/**
 * Allows a transition only when every guard allows it.
 *
 * @spec openspec/specs/expense-capture-core/spec.md
 */
final class FirstDenyingGuard implements LifecycleGuardInterface {
	/**
	 * Construct with the guards, in the order they run.
	 *
	 * @param list<LifecycleGuardInterface> $guards The guards.
	 */
	public function __construct(
		private readonly array $guards,
	) {
	}//end __construct()

	/**
	 * The first refusal, or an allow when no guard refuses.
	 *
	 * @param array<string, mixed> $object The object.
	 * @param string               $action The transition.
	 * @param string               $userId The acting user.
	 *
	 * @return GuardResult
	 *
	 * @spec openspec/specs/expense-capture-core/spec.md#requirement-req-ec-007
	 */
	public function check(array $object, string $action, string $userId): GuardResult {
		foreach ($this->guards as $guard) {
			$result = $guard->check(object: $object, action: $action, userId: $userId);
			if ($result->isAllowed() === false) {
				return $result;
			}
		}

		return GuardResult::allow();
	}//end check()
}//end class
