<?php

/**
 * Four Eyes Submission Guard
 *
 * Guards `approve` on a VatReturn or BcfClaim: whoever prepared or changed the
 * return may not also approve it. The segregation-of-duties check is the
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

use OCA\Shillinq\Lifecycle\FourEyesPaymentRunGuard;

/**
 * The approver of a VAT return or BCF claim is not its preparer.
 *
 * @spec openspec/changes/submission-approval-evidence/design.md#d4-four-eyes
 */
final class FourEyesSubmissionGuard extends FourEyesPaymentRunGuard {

	public const MESSAGE_SELF_APPROVAL = 'You prepared or changed this, so you cannot also approve it. A different controller must approve it.';

	public const MESSAGE_NO_APPROVER = 'This cannot be approved: the approving user could not be identified. Sign in and try again.';

	public const MESSAGE_NO_OBJECT = 'This cannot be approved: it could not be identified for the four-eyes check.';

	public const MESSAGE_INDETERMINATE = 'This cannot be approved now: who prepared it could not be determined from the audit trail.';
}//end class
