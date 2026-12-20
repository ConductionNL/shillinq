<?php

/**
 * OSS Return Guard
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The `OssReturn.submit` transition declares
 * `"requires": "OCA\\Shillinq\\Service\\OssReturnFormatter::canFinalize"`, but no DI
 * service was registered under that literal tag and `canFinalize()` takes TWO
 * arrays, so every attempt to submit a return answered HTTP 500 instead of the
 * refusal REQ-OSS-005 asks for. This guard is the single-array adapter that tag
 * implied: it resolves the return's OssRegistration and delegates to the
 * unmodified OssReturnFormatter::canFinalize(). Fail-closed: a registration
 * that cannot be read denies the transition.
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
 * @spec openspec/specs/bookkeeping-btw-oss-eu/spec.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\Guard;

use OCA\Shillinq\Service\OssRecordResolver;
use OCA\Shillinq\Service\OssReturnFormatter;

/**
 * Precondition for `OssReturn.submit`.
 *
 * Registered as the literal DI tag
 * `OCA\Shillinq\Service\OssReturnFormatter::canFinalize` in GuardRegistrar
 * (via RegisterRequiresGuardAdapter).
 *
 * @spec openspec/specs/bookkeeping-btw-oss-eu/spec.md
 */
class OssReturnGuard {
	/**
	 * Construct the guard.
	 *
	 * @param OssRecordResolver $resolver Reads the return's OssRegistration.
	 * @param OssReturnFormatter $formatter Holds the finalisation rule.
	 */
	public function __construct(
		private readonly OssRecordResolver $resolver,
		private readonly OssReturnFormatter $formatter,
	) {

	}//end __construct()

	/**
	 * Precondition: the return has a valid, active OSS registration (REQ-OSS-005).
	 *
	 * @param array<string,mixed> $ossReturn The OssReturn being submitted.
	 *
	 * @return bool True when the transition is permitted.
	 *
	 * @spec openspec/specs/bookkeeping-btw-oss-eu/spec.md
	 */
	public function canFinalize(array $ossReturn): bool {
		$registration = $this->resolver->findRegistrationForReturn(ossReturn: $ossReturn);
		if ($registration === null) {
			return false;
		}

		return $this->formatter->canFinalize(ossReturn: $ossReturn, registration: $registration);
	}//end canFinalize()
}//end class
