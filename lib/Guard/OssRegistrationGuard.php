<?php

/**
 * OSS Registration Guard
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The `OssRegistration.optInVoluntary` and `OssRegistration.deregister`
 * transitions declare `"requires": "OCA\\Shillinq\\Guard\\OssThresholdGuard::canEnableVoluntary"`
 * and `"...::canDeregister"` in `register.d/bookkeeping-btw-oss-eu.json`, but no
 * DI service was registered under those literal tags, so OpenRegister's
 * `LifecycleGuardRegistry::resolve()` threw and the save answered with HTTP 500
 * (the shillinq#425 / #433 defect class). `OssThresholdGuard::canDeregister()`
 * also takes a second argument, the date, which the single-array adapter
 * cannot supply.
 *
 * This guard is the single-array form of the two preconditions: it reads the
 * date a deregistration takes effect from the registration itself
 * (`deregistrationDate`, else today) and delegates the decision to the
 * unmodified {@see OssThresholdGuard}.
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

/**
 * Preconditions for the OSS registration transitions.
 *
 * @spec openspec/specs/bookkeeping-btw-oss-eu/spec.md
 */
class OssRegistrationGuard {

	/**
	 * Construct the guard over the threshold guard that holds the rules.
	 *
	 * @param OssThresholdGuard $threshold The threshold and lock-in rules.
	 */
	public function __construct(
		private readonly OssThresholdGuard $threshold,
	) {
	}//end __construct()

	/**
	 * May the seller opt in voluntarily (REQ-OSS-009)?
	 *
	 * @param array<string,mixed> $registration The OssRegistration object.
	 *
	 * @return bool True when the opt-in is permitted.
	 *
	 * @spec openspec/specs/bookkeeping-btw-oss-eu/spec.md
	 */
	public function canEnableVoluntary(array $registration): bool {
		return $this->threshold->canEnableVoluntary($registration);
	}//end canEnableVoluntary()

	/**
	 * May the registration be deregistered on its deregistration date (REQ-OSS-009, REQ-OSS-012)?
	 *
	 * @param array<string,mixed> $registration The OssRegistration object.
	 *
	 * @return bool True when the deregistration is permitted.
	 *
	 * @spec openspec/specs/bookkeeping-btw-oss-eu/spec.md
	 */
	public function canDeregister(array $registration): bool {
		$onDate = substr((string)($registration['deregistrationDate'] ?? ''), 0, 10);
		if ($onDate === '') {
			$onDate = gmdate('Y-m-d');
		}

		return $this->threshold->canDeregister($registration, $onDate);
	}//end canDeregister()
}//end class
