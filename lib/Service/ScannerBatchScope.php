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
	 * Lazy-resolved OR ObjectService.
	 *
	 * @var object
	 */
	public readonly object $objectService;

	/**
	 * Shillinq register slug.
	 *
	 * @var string
	 */
	public readonly string $registerSlug;

	/**
	 * Tenant scope.
	 *
	 * @var string
	 */
	public readonly string $administrationId;

	/**
	 * Authenticated user id.
	 *
	 * @var string
	 */
	public readonly string $userId;

	/**
	 * Roles the user holds.
	 *
	 * @var list<string>
	 */
	public readonly array $roles;

	/**
	 * ISO 8601 server timestamp.
	 *
	 * @var string
	 */
	public readonly string $serverTimestamp;

	/**
	 * Build the scope of one batch.
	 *
	 * @param array<string,mixed> $scope The batch scope.
	 */
	public function __construct(array $scope) {
		$this->objectService    = $scope['objectService'];
		$this->registerSlug     = $scope['registerSlug'];
		$this->administrationId = $scope['administrationId'];
		$this->userId           = $scope['userId'];
		$this->roles            = $scope['roles'];
		$this->serverTimestamp  = $scope['serverTimestamp'];
	}//end __construct()
}//end class
