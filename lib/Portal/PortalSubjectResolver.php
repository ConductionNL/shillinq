<?php

/**
 * Portal Subject Resolver
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The ownership chain every portal write receiver in shillinq starts with: the
 * target must be an opaque object id (never a URL or a path), and the subject's
 * `customerMasterId` comes from their OWN portalAccount row in portaliq's
 * register, read the way portaliq's `PortalObjectReader::resolveClaim()` reads
 * it. The frozen A6 assertion carries only sub, audience, organisation, trust
 * and jti, never an app-specific claim, so the receiver derives the claim
 * itself. The pay receiver and the decline receiver share this one copy of the
 * security boundary instead of each keeping their own.
 *
 * Portal subjects are not Nextcloud users, so the read bypasses NC RBAC and
 * multitenancy (`_rbac: false, _multitenancy: false`); the audience and subject
 * filters ARE the boundary (ADR-005).
 *
 * @category Portal
 * @package  OCA\Shillinq\Portal
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/portal-payment-initiation/spec.md (REQ-SPPI-002, REQ-SPPI-003)
 * @spec openspec/changes/voluntary-contribution-reminder/specs/school-contributions/spec.md (REQ-SCON-013)
 */

declare(strict_types=1);

namespace OCA\Shillinq\Portal;

use OCA\Shillinq\Util\ObjectIdentifier;

/**
 * Checks the target shape and resolves the subject's customer.
 *
 * @spec openspec/changes/voluntary-contribution-reminder/specs/school-contributions/spec.md (REQ-SCON-013)
 */
final class PortalSubjectResolver {
	/**
	 * Portaliq's own register, read cross-app and never written.
	 *
	 * @var string
	 */
	private const PORTALIQ_REGISTER = 'portaliq';

	/**
	 * The schema carrying the server-managed `claims` map.
	 *
	 * @var string
	 */
	private const SCHEMA_PORTAL_ACCOUNT = 'portalAccount';

	/**
	 * The claim namespace this app's scope claim lives under.
	 *
	 * @var string
	 */
	private const CLAIM_APP_ID = 'shillinq';

	/**
	 * The claim resolved from the subject's portal account.
	 *
	 * @var string
	 */
	private const CLAIM_NAME = 'customerMasterId';

	/**
	 * SSRF hardening: the target is used only as an opaque OpenRegister id,
	 * never to build a request. A URL, an absolute path or a parent traversal
	 * is refused.
	 *
	 * @param string $target The client-supplied target id.
	 *
	 * @return bool True when the target is safe to use as an opaque id.
	 *
	 * @spec openspec/specs/portal-payment-initiation/spec.md (REQ-SPPI-003)
	 * @spec openspec/changes/voluntary-contribution-reminder/specs/school-contributions/spec.md (REQ-SCON-013)
	 */
	public function isOpaqueId(string $target): bool {
		if ($target === '' || str_contains($target, '://') === true || str_contains($target, '..') === true) {
			return false;
		}

		return str_starts_with($target, '/') === false && str_starts_with($target, '\\') === false;
	}//end isOpaqueId()

	/**
	 * The subject's `claims.shillinq.customerMasterId`, from their own portal
	 * account for the asserted audience.
	 *
	 * @param object $objectService OpenRegister's ObjectService.
	 * @param string $subjectRef The verified assertion's `sub`.
	 * @param string $audience The verified assertion's `audience`.
	 *
	 * @return string|null The customer, or null when absent or malformed.
	 *
	 * @spec openspec/specs/portal-payment-initiation/spec.md (REQ-SPPI-002)
	 * @spec openspec/changes/voluntary-contribution-reminder/specs/school-contributions/spec.md (REQ-SCON-013)
	 */
	public function customerMasterId(object $objectService, string $subjectRef, string $audience): ?string {
		if ($subjectRef === '' || $audience === '') {
			return null;
		}

		$rows = $objectService
			->setRegister(self::PORTALIQ_REGISTER)
			->setSchema(self::SCHEMA_PORTAL_ACCOUNT)
			->findAll(
				config: [
					'filters' => [
						'subjectRef' => $subjectRef,
						'audience' => $audience,
					],
					'limit' => 2,
				],
				_rbac: false,
				_multitenancy: false,
			);

		return $this->customerMasterIdFromClaims(claims: $this->firstAccountClaims(rows: $rows));
	}//end customerMasterId()

	/**
	 * The claims of the first portal account found, or null when none was found.
	 *
	 * @param mixed $rows The findAll() result.
	 *
	 * @return mixed The account's claims, or null.
	 *
	 * @spec openspec/specs/portal-payment-initiation/spec.md (REQ-SPPI-002)
	 */
	private function firstAccountClaims(mixed $rows): mixed {
		if (is_array($rows) === false || empty($rows) === true) {
			return null;
		}

		$account = ObjectIdentifier::recordWithId(candidate: reset($rows));
		if ($account === null) {
			return null;
		}

		return ($account['claims'] ?? null);
	}//end firstAccountClaims()

	/**
	 * The `shillinq.customerMasterId` claim, or null when absent or malformed.
	 *
	 * @param mixed $claims The account's claims.
	 *
	 * @return string|null The customer, or null.
	 *
	 * @spec openspec/specs/portal-payment-initiation/spec.md (REQ-SPPI-002)
	 */
	private function customerMasterIdFromClaims(mixed $claims): string|null {
		$appClaims = null;
		if (is_array($claims) === true) {
			$appClaims = ($claims[self::CLAIM_APP_ID] ?? null);
		}

		$value = null;
		if (is_array($appClaims) === true) {
			$value = ($appClaims[self::CLAIM_NAME] ?? null);
		}

		if (is_string($value) === false || $value === '') {
			return null;
		}

		return $value;
	}//end customerMasterIdFromClaims()

	/**
	 * The customers registered under a company's KVK number: the ones an
	 * employer session for that company pays for (REQ-SPC-023). Empty for
	 * anything that is not eight digits, so a session without a company
	 * owns nothing.
	 *
	 * @param object $objectService OpenRegister's ObjectService.
	 * @param mixed  $kvk           The verified assertion's `kvk` claim.
	 *
	 * @return array<int, string> The customers' ids.
	 *
	 * @spec openspec/changes/archive/2026-11-29-portal-employer-invoices/tasks.md#task-3-the-employers-invoices-follow-the-session-company
	 */
	public function customerMasterIdsForCompany(object $objectService, mixed $kvk): array {
		if (is_string($kvk) === false || preg_match('/^\d{8}$/D', $kvk) !== 1) {
			return [];
		}

		$rows = $objectService
			->setRegister('shillinq')
			->setSchema('CustomerMaster')
			->findAll(
				config: ['filters' => ['kvkNumber' => $kvk], 'limit' => 50],
				_rbac: false,
				_multitenancy: false,
			);

		return $this->idsOfCompany(rows: $rows, kvk: $kvk);
	}//end customerMasterIdsForCompany()

	/**
	 * The ids of the rows that really carry the KVK number (the filter is re-checked per row).
	 *
	 * @param mixed  $rows The findAll() result.
	 * @param string $kvk  The company's KVK number.
	 *
	 * @return array<int, string>
	 */
	private function idsOfCompany(mixed $rows, string $kvk): array {
		$ids = [];
		if (is_array($rows) === false) {
			return $ids;
		}

		foreach ($rows as $found) {
			$row = ObjectIdentifier::recordWithId(candidate: $found);
			if ($row === null || (string)($row['kvkNumber'] ?? '') !== $kvk) {
				continue;
			}

			$id = (string)($row['id'] ?? ($row['uuid'] ?? ''));
			if ($id !== '') {
				$ids[] = $id;
			}
		}

		return $ids;
	}//end idsOfCompany()
}//end class
