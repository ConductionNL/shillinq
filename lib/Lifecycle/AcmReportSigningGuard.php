<?php

/**
 * ACM Report Signing Guard
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Lifecycle precondition for the ACMReport `sign` transition
 * (`awaiting-signature` -> `ready-for-submission`): the report advances only when
 * the signature has concluded (`signingStatus` is `signed`) or the decision has
 * been approved (`decisionOutcome` is `approved`). A signature that was only
 * requested, declined or expired leaves the report where it is (REQ-SIGN-003).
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
 * @spec openspec/specs/shillinq-delegate-signing/spec.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\Lifecycle;

/**
 * Referenced from ACMReport x-openregister-lifecycle transitions.sign.requires as
 * OCA\Shillinq\Lifecycle\AcmReportSigningGuard::canSign.
 */
class AcmReportSigningGuard {

	/**
	 * Whether the report's signature or decision has concluded in favour.
	 *
	 * @param string                    $acmReportId The report id (named for the log, not read).
	 * @param array<string, mixed>|null $object      The report as the lifecycle engine holds it.
	 *
	 * @return bool False when the object is missing or neither outcome is in.
	 *
	 * @spec openspec/specs/shillinq-delegate-signing/spec.md
	 */
	public function canSign(string $acmReportId, ?array $object = null): bool {
		if ($object === null || $acmReportId === '') {
			return false;
		}

		return ($object['signingStatus'] ?? null) === 'signed' || ($object['decisionOutcome'] ?? null) === 'approved';
	}//end canSign()
}//end class
