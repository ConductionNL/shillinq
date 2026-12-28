<?php

/**
 * Shillinq Lease Line Accounts
 *
 * Resolves the subtype on an IFRS 16 lease journal line to a ledger account
 * of the administration's chart.
 *
 * @category Service
 * @package  OCA\Shillinq\Service\Ledger
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bookkeeping-ifrs-rj-dual-gaap/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service\Ledger;

use InvalidArgumentException;

/**
 * Turns a lease journal line's subtype into the account it posts to.
 *
 * LeaseRecognitionService and LeaseReassessmentService write lines with a
 * `leaseAccountSubtype` and no account. Each subtype is a posting role of
 * ChartRoleAccounts, so the account comes from the administration's chart,
 * an installation-wide override, or the RGS 3.5 MKB default.
 *
 * @spec openspec/specs/bookkeeping-ifrs-rj-dual-gaap/spec.md
 */
class LeaseLineAccounts {

	/**
	 * The subtype a reassessment writes for the right-of-use asset, whatever the asset class.
	 */
	public const GENERIC_ROU_SUBTYPE = 'rou-asset';

	/**
	 * The role of the full retrospective transition's catch-up line.
	 */
	public const OPENING_RETAINED_EARNINGS = 'opening-retained-earnings';

	/**
	 * Every lease line subtype that is itself a posting role.
	 *
	 * @var list<string>
	 */
	public const SUBTYPE_ROLES = [
		'rou-vehicles',
		'rou-real-estate',
		'rou-IT',
		'rou-other',
		'lease-liability-current',
		'lease-liability-noncurrent',
		'lease-restoration-obligation',
		'lease-modification-gain-loss',
		self::OPENING_RETAINED_EARNINGS,
	];

	/**
	 * Constructor.
	 *
	 * @param ChartRoleAccounts $roleAccounts Resolves a role to the administration's account.
	 */
	public function __construct(
		private readonly ChartRoleAccounts $roleAccounts,
	) {
	}//end __construct()

	/**
	 * The account number a lease journal line posts to.
	 *
	 * @param array<string, mixed> $line             The journal line, with `leaseAccountSubtype` (or `subtype`).
	 * @param string               $administrationId The administration that posts; '' for the configured or default account.
	 * @param string               $rouSubtype       The lease's own right-of-use subtype, used for a generic `rou-asset` line.
	 *
	 * @return string
	 *
	 * @throws InvalidArgumentException  When the line's subtype is not a lease role.
	 * @throws ChartRoleMissingException When the administration's chart marks roles but not this one.
	 *
	 * @spec openspec/specs/bookkeeping-ifrs-rj-dual-gaap/spec.md
	 */
	public function accountForLine(array $line, string $administrationId, string $rouSubtype = 'rou-other'): string {
		$subtype = trim((string) ($line['leaseAccountSubtype'] ?? ($line['subtype'] ?? '')));

		return $this->accountForSubtype(subtype: $subtype, administrationId: $administrationId, rouSubtype: $rouSubtype);
	}//end accountForLine()

	/**
	 * The account number of a lease subtype.
	 *
	 * @param string $subtype          The lease account subtype.
	 * @param string $administrationId The administration that posts; '' for the configured or default account.
	 * @param string $rouSubtype       The lease's own right-of-use subtype, used for `rou-asset`.
	 *
	 * @return string
	 *
	 * @throws InvalidArgumentException  When the subtype is not a lease role.
	 * @throws ChartRoleMissingException When the administration's chart marks roles but not this one.
	 *
	 * @spec openspec/specs/bookkeeping-ifrs-rj-dual-gaap/spec.md
	 */
	public function accountForSubtype(string $subtype, string $administrationId, string $rouSubtype = 'rou-other'): string {
		$role = $subtype;
		if ($subtype === self::GENERIC_ROU_SUBTYPE) {
			if (str_starts_with($rouSubtype, 'rou-') === false) {
				throw new InvalidArgumentException(sprintf('"%s" is not a right-of-use subtype.', $rouSubtype));
			}

			$role = $rouSubtype;
		}

		if (in_array($role, self::SUBTYPE_ROLES, true) === false) {
			throw new InvalidArgumentException(sprintf('"%s" is not a lease account subtype.', $subtype));
		}

		return $this->roleAccounts->accountFor(role: $role, administrationId: $administrationId);
	}//end accountForSubtype()
}//end class
