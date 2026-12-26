<?php

/**
 * Four Eyes Submission Guard
 *
 * Guards `approve` on a VatReturn or BcfClaim: whoever prepared or changed the
 * return may not also approve it. The segregation-of-duties decision is the
 * payment run's (FourEyesPaymentRunGuard reads the preparers from
 * OpenRegister's audit trail and fails closed); this guard only words its
 * refusals for a return or claim.
 *
 * @category Guard
 * @package  OCA\Shillinq\Guard
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/submission-approval-evidence/design.md#d4-four-eyes
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Guard;

use OCA\OpenRegister\Lifecycle\GuardResult;
use OCA\OpenRegister\Lifecycle\LifecycleGuardInterface;
use OCA\Shillinq\Lifecycle\FourEyesPaymentRunGuard;

/**
 * The approver of a VAT return or BCF claim is not its preparer.
 *
 * @spec openspec/changes/submission-approval-evidence/design.md#d4-four-eyes
 */
final class FourEyesSubmissionGuard implements LifecycleGuardInterface {

	public const MESSAGE_SELF_APPROVAL = 'You prepared or changed this, so you cannot also approve it. A different controller must approve it.';

	public const MESSAGE_UNDETERMINED = 'This cannot be approved now: who prepared it, or who is approving, could not be determined.';

	/**
	 * Construct the guard.
	 *
	 * @param FourEyesPaymentRunGuard $fourEyes The segregation-of-duties check.
	 */
	public function __construct(
		private readonly FourEyesPaymentRunGuard $fourEyes,
	) {
	}//end __construct()

	/**
	 * Allow the approval only when the approver did not prepare the object.
	 *
	 * @param array<string, mixed> $object The VatReturn or BcfClaim.
	 * @param string               $action The transition.
	 * @param string               $userId The approving user.
	 *
	 * @return GuardResult The decision.
	 *
	 * @spec openspec/changes/submission-approval-evidence/design.md#d4-four-eyes
	 */
	public function check(array $object, string $action, string $userId): GuardResult {
		$result = $this->fourEyes->check(object: $object, action: $action, userId: $userId);
		if ($result->isAllowed() === true) {
			return $result;
		}

		return GuardResult::deny(self::wordingFor(message: (string)$result->getMessage()));
	}//end check()

	/**
	 * The refusal worded for a return or claim.
	 *
	 * @param string $message The payment run's refusal.
	 *
	 * @return string The refusal to show.
	 *
	 * @spec openspec/changes/submission-approval-evidence/design.md#d4-four-eyes
	 */
	public static function wordingFor(string $message): string {
		if ($message === FourEyesPaymentRunGuard::MESSAGE_SELF_APPROVAL) {
			return self::MESSAGE_SELF_APPROVAL;
		}

		return self::MESSAGE_UNDETERMINED;
	}//end wordingFor()
}//end class
