<?php

/**
 * Host Object Fee
 *
 * The fee published for a host object's type, as the finance leaves report it
 * next to their rows so a desk reads the tariff on the record instead of in a
 * verordening, and can raise it in one click (REQ-SOPR-008).
 *
 * @category Service
 * @package  OCA\Shillinq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/leges-at-intake/specs/object-payment-requests/spec.md (REQ-SOPR-008)
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Shillinq\Kernel\Contracts\FeeScheduleServiceInterface;
use OCA\Shillinq\Util\ObjectIdentifier;

/**
 * Resolves the published fee of the object a leaf stands on.
 *
 * @spec openspec/changes/leges-at-intake/specs/object-payment-requests/spec.md (REQ-SOPR-008)
 */
final class HostObjectFee {

	/**
	 * Constructor.
	 *
	 * @param ObjectServiceInterface $objectService OpenRegister's object service (ADR-083).
	 * @param FeeScheduleServiceInterface $feeSchedules The published fee per object type.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
		private readonly FeeScheduleServiceInterface $feeSchedules,
	) {
	}//end __construct()

	/**
	 * The published fee for the host object's type at the desk, or null when it carries none.
	 *
	 * Never throws: a fee that cannot be resolved must not take the leaf's rows
	 * down with it, because the rows are the part a handler actually needs. The
	 * object is read through ObjectIdentifier, which reads OpenRegister's
	 * entity rows; a lookup that kept only array rows never found the object on
	 * a live instance, so no fee was ever shown.
	 *
	 * @param string $register The host object's register.
	 * @param string $schema The host object's schema.
	 * @param string $objectId The host object's id.
	 * @param string $intakeChannel The channel to price for; the desk when not given.
	 *
	 * @return array<string, mixed>|null The schedule, or null.
	 *
	 * @spec openspec/changes/leges-at-intake/specs/object-payment-requests/spec.md (REQ-SOPR-008)
	 * @spec openspec/changes/archive/2026-11-30-fees-payments-and-the-contract-register/tasks.md#task-7.2
	 */
	public function forObject(string $register, string $schema, string $objectId, string $intakeChannel = 'desk'): ?array {
		try {
			$scoped = ObjectIdentifier::scopedTo(objectService: $this->objectService, register: $register, schema: $schema);
			if ($scoped === null) {
				return null;
			}

			$object = ObjectIdentifier::findOne(scoped: $scoped, id: $objectId);
			if ($object === null || $object === []) {
				return null;
			}

			return $this->feeSchedules->resolveForObject(
				register: $register,
				schema: $schema,
				object: $object,
				intakeChannel: $intakeChannel,
			);
		} catch (\Throwable $e) {
			return null;
		}
	}//end forObject()
}//end class
