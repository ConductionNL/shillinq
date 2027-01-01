<?php

/**
 * Administration Membership Service
 *
 * Writes AdministrationMembership rows on behalf of someone who manages the
 * administration. The schema is writable by Nextcloud admins only, so this is
 * the path an owner adds members through.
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
 * @spec openspec/changes/archive/2026-06-14-bookkeeping-multi-administratie/tasks.md#task-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service;

use DomainException;
use InvalidArgumentException;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Shillinq\Kernel\AppIdentity;
use OCA\Shillinq\Kernel\Contracts\AdministrationMembershipServiceInterface;
use OCP\IAppConfig;

/**
 * Adds a member to an administration.
 *
 * @spec openspec/changes/archive/2026-06-14-bookkeeping-multi-administratie/tasks.md#task-12
 */
class AdministrationMembershipService implements AdministrationMembershipServiceInterface {

	/**
	 * The membership roles, as the AdministrationMembership schema declares them.
	 *
	 * @var array<int,string>
	 */
	public const ROLES = [
		'eigenaar',
		'controller',
		'boekhouder',
		'inkijker',
		'accountant_extern',
		'salarisadministrateur',
		'debiteurenadmin',
		'crediteurenadmin',
	];

	/**
	 * Constructor.
	 *
	 * @param ObjectServiceInterface $objectService OpenRegister's object service, injected per ADR-083.
	 * @param IAppConfig $appConfig App config for the register slug.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
		private readonly IAppConfig $appConfig,
	) {
	}//end __construct()

	/**
	 * Add a member to an administration.
	 *
	 * @param string $administrationId The administration.
	 * @param string $userId The Nextcloud user to add.
	 * @param array<string,mixed> $grant `role` (one of {@see self::ROLES}) and `grantedBy` (the user who adds
	 *                                   the member), plus the optional `validFrom`, `validUntil` (Y-m-d),
	 *                                   `mayPostJournalEntries`, `mayCloseFiscalYear` (bool).
	 *
	 * @return array<string,mixed> The saved membership.
	 *
	 * @throws InvalidArgumentException When the role or an option is invalid.
	 * @throws DomainException When the user already holds a membership of the administration.
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookkeeping-multi-administratie/tasks.md#task-12
	 */
	public function addMember(string $administrationId, string $userId, array $grant): array {
		$role      = (string)($grant['role'] ?? '');
		$grantedBy = (string)($grant['grantedBy'] ?? '');
		$options   = $grant;
		if (in_array($role, self::ROLES, true) === false) {
			throw new InvalidArgumentException('Unknown role.');
		}

		$membership = [
			'userId' => $userId,
			'administrationId' => $administrationId,
			'role' => $role,
			'grantedBy' => $grantedBy,
		];
		$membership = $this->withMembershipDates(membership: $membership, options: $options);
		$membership = $this->withMembershipFlags(membership: $membership, options: $options);

		$existing = $this->objectService
			->setRegister($this->register())
			->setSchema('AdministrationMembership')
			->findAll(['filters' => ['userId' => $userId, 'administrationId' => $administrationId], 'limit' => 1]);
		if (empty($existing) === false) {
			throw new DomainException('The user is already a member of this administration.');
		}

		$saved = $this->objectService->saveObject(
			object: $membership,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $this->register(), schema: 'AdministrationMembership')),
			_rbac: false,
			_multitenancy: false
		);

		$serialised = $saved->jsonSerialize();
		if (is_array($serialised) === false) {
			return $membership;
		}

		return $serialised;
	}//end addMember()

	/**
	 * Copy the optional `validFrom` / `validUntil` dates onto the membership.
	 *
	 * @param array<string,mixed> $membership The membership.
	 * @param array<string,mixed> $options The addMember() options.
	 *
	 * @return array<string,mixed> The membership with its dates.
	 *
	 * @throws InvalidArgumentException When a date is not YYYY-MM-DD.
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookkeeping-multi-administratie/tasks.md#task-12
	 */
	private function withMembershipDates(array $membership, array $options): array {
		foreach (['validFrom', 'validUntil'] as $dateKey) {
			$value = trim((string)($options[$dateKey] ?? ''));
			if ($value === '') {
				continue;
			}

			if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
				throw new InvalidArgumentException('Dates are written as YYYY-MM-DD.');
			}

			$membership[$dateKey] = $value;
		}

		return $membership;
	}//end withMembershipDates()

	/**
	 * Copy the optional permission flags onto the membership.
	 *
	 * @param array<string,mixed> $membership The membership.
	 * @param array<string,mixed> $options The addMember() options.
	 *
	 * @return array<string,mixed> The membership with its flags.
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookkeeping-multi-administratie/tasks.md#task-12
	 */
	private function withMembershipFlags(array $membership, array $options): array {
		foreach (['mayPostJournalEntries', 'mayCloseFiscalYear'] as $flagKey) {
			if (array_key_exists($flagKey, $options) === true && $options[$flagKey] !== null) {
				$membership[$flagKey] = ($options[$flagKey] === true);
			}
		}

		return $membership;
	}//end withMembershipFlags()

	/**
	 * The configured register slug.
	 *
	 * @return string
	 */
	private function register(): string {
		$register = $this->appConfig->getValueString(AppIdentity::APP_ID, 'register', 'shillinq');

		if ($register === '') {
			return 'shillinq';
		}

		return $register;
	}//end register()
}//end class
