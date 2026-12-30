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
	 * A reassessment writes a generic `rou-asset` line; it posts to the lease's own
	 * right-of-use account, which the line must name in `rouSubtype`. There is no
	 * default: a vehicle lease's adjustment must not land on the other-assets account.
	 *
	 * @param array<string, mixed> $line             The journal line, with `leaseAccountSubtype` (or `subtype`).
	 * @param string               $administrationId The administration that posts; '' for the configured or default account.
	 *
	 * @return string
	 *
	 * @throws InvalidArgumentException  When the line's subtype is not a lease role.
	 * @throws ChartRoleMissingException When the administration's chart marks roles but not this one.
	 *
	 * @spec openspec/specs/bookkeeping-ifrs-rj-dual-gaap/spec.md
	 */
	public function accountForLine(array $line, string $administrationId): string {
		return $this->accountForSubtype(subtype: self::roleOf(line: $line), administrationId: $administrationId);
	}//end accountForLine()

	/**
	 * The account number of a lease subtype that is itself a role.
	 *
	 * @param string $subtype          The lease account subtype; not the generic `rou-asset`, which accountForLine() resolves.
	 * @param string $administrationId The administration that posts; '' for the configured or default account.
	 *
	 * @return string
	 *
	 * @throws InvalidArgumentException  When the subtype is not a lease role.
	 * @throws ChartRoleMissingException When the administration's chart marks roles but not this one.
	 *
	 * @spec openspec/specs/bookkeeping-ifrs-rj-dual-gaap/spec.md
	 */
	public function accountForSubtype(string $subtype, string $administrationId): string {
		if (in_array($subtype, self::SUBTYPE_ROLES, true) === false) {
			throw new InvalidArgumentException(sprintf('"%s" is not a lease account subtype.', $subtype));
		}

		return $this->roleAccounts->accountFor(role: $subtype, administrationId: $administrationId);
	}//end accountForSubtype()

	/**
	 * The role of a lease journal line: its subtype, or for a generic RoU line the lease's own RoU subtype.
	 *
	 * @param array<string, mixed> $line The journal line.
	 *
	 * @return string
	 *
	 * @throws InvalidArgumentException When a generic RoU line names no right-of-use subtype.
	 */
	private static function roleOf(array $line): string {
		$subtype = trim((string) ($line['leaseAccountSubtype'] ?? ($line['subtype'] ?? '')));
		if ($subtype !== self::GENERIC_ROU_SUBTYPE) {
			return $subtype;
		}

		$rouSubtype = trim((string) ($line['rouSubtype'] ?? ''));
		if (str_starts_with($rouSubtype, 'rou-') === false || $rouSubtype === self::GENERIC_ROU_SUBTYPE) {
			throw new InvalidArgumentException(sprintf('"%s" is not a right-of-use subtype.', $rouSubtype));
		}

		return $rouSubtype;
	}//end roleOf()
}//end class
