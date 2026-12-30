<?php

/**
 * Cancellation Policy Snapshot
 *
 * Reads an administration's active cancellation policy and answers the part an
 * appointment keeps as `appliedPolicy`, so a later policy change leaves the
 * appointment alone. Every writer of appointments (the widget, a recurring
 * series) stamps the same snapshot.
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
 * @spec openspec/specs/bookings-cancellation-rules/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service;

use OCA\Shillinq\Util\ObjectRows;
use Throwable;

/**
 * Snapshot of the active cancellation policy of an administration.
 *
 * @spec openspec/specs/bookings-cancellation-rules/spec.md
 */
class CancellationPolicySnapshot {
	/**
	 * Construct the snapshot reader.
	 *
	 * @param string $registerSlug The register the policy lives in.
	 */
	public function __construct(private readonly string $registerSlug) {
	}//end __construct()

	/**
	 * The active policy of the administration as an appointment keeps it.
	 *
	 * @param object $objectService The OpenRegister object service.
	 * @param string $administrationId The administration the appointment belongs to.
	 *
	 * @return array<string,mixed>|null The snapshot, null without an active policy.
	 *
	 * @spec openspec/specs/bookings-cancellation-rules/spec.md
	 */
	public function forAdministration(object $objectService, string $administrationId): ?array {
		foreach ($this->activePolicies(objectService: $objectService, administrationId: $administrationId) as $record) {
			return $this->snapshotOf(policy: ObjectRows::serialised(record: $record));
		}

		return null;
	}//end forAdministration()

	/**
	 * The administration's active policies, none when the read fails.
	 *
	 * @param object $objectService The OpenRegister object service.
	 * @param string $administrationId The administration.
	 *
	 * @return iterable<mixed> The stored policies.
	 */
	private function activePolicies(object $objectService, string $administrationId): iterable {
		try {
			return $objectService
				->setRegister($this->registerSlug)
				->setSchema('CancellationPolicy')
				->findAll(
					config: ['filters' => ['administrationId' => $administrationId, 'lifecycleState' => 'active'], 'limit' => 1],
					_rbac: false,
					_multitenancy: false,
				);
		} catch (Throwable) {
			return [];
		}
	}//end activePolicies()

	/**
	 * The fields of a policy an appointment keeps.
	 *
	 * @param array<string,mixed> $policy The stored policy.
	 *
	 * @return array<string,mixed> The snapshot.
	 *
	 * @spec openspec/specs/bookings-cancellation-rules/spec.md
	 */
	public function snapshotOf(array $policy): array {
		return [
			'policyId' => ($policy['policyId'] ?? null),
			'minNoticeDays' => (int)($policy['minNoticeDays'] ?? 0),
			'lateFeeBrackets' => ($policy['lateFeeBrackets'] ?? []),
			'noShowFee' => (int)($policy['noShowFee'] ?? 0),
			'refundPolicy' => ($policy['refundPolicy'] ?? null),
		];
	}//end snapshotOf()
}//end class
