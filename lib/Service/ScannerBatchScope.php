<?php

/**
 * Scanner batch scope
 *
 * What every step of one mobile-scanner upload batch shares: the object
 * service and register it writes to, the tenant, the submitting user and
 * their roles, and the server timestamp the batch is acknowledged with.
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
 * @spec openspec/specs/inventory-mobile-scanner/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service;

/**
 * The shared context of one scanner upload batch.
 *
 * @spec openspec/specs/inventory-mobile-scanner/spec.md
 */
final class ScannerBatchScope {
	/**
	 * The tenant the batch is scoped to.
	 *
	 * @var string
	 */
	public readonly string $administrationId;

	/**
	 * The authenticated user id.
	 *
	 * @var string
	 */
	public readonly string $userId;

	/**
	 * The roles the user holds.
	 *
	 * @var list<string>
	 */
	public readonly array $roles;

	/**
	 * Build the scope of one batch.
	 *
	 * @param object                                                               $objectService   Lazy-resolved OR ObjectService.
	 * @param string                                                               $registerSlug    Shillinq register slug.
	 * @param array{administrationId: string, userId: string, roles: list<string>} $caller          Tenant, user and roles.
	 * @param string                                                               $serverTimestamp ISO 8601 server timestamp.
	 *
	 * @spec openspec/specs/inventory-mobile-scanner/spec.md
	 */
	public function __construct(
		public readonly object $objectService,
		public readonly string $registerSlug,
		array $caller,
		public readonly string $serverTimestamp,
	) {
		$this->administrationId = $caller['administrationId'];
		$this->userId = $caller['userId'];
		$this->roles = $caller['roles'];
	}//end __construct()
}//end class
