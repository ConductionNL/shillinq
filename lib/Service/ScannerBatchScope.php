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
	 * The Shillinq register slug.
	 *
	 * @var string
	 */
	public readonly string $registerSlug;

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
	 * The ISO 8601 server timestamp the batch is acknowledged with.
	 *
	 * @var string
	 */
	public readonly string $serverTimestamp;

	/**
	 * Build the scope of one batch.
	 *
	 * @param object                $objectService Lazy-resolved OR ObjectService.
	 * @param array<string, mixed> $batch         Register slug, tenant, user, roles and timestamp.
	 *
	 * @spec openspec/specs/inventory-mobile-scanner/spec.md
	 */
	public function __construct(
		public readonly object $objectService,
		array $batch,
	) {
		$this->registerSlug = (string)$batch['registerSlug'];
		$this->administrationId = (string)$batch['administrationId'];
		$this->userId = (string)$batch['userId'];
		$this->roles = array_values((array)$batch['roles']);
		$this->serverTimestamp = (string)$batch['serverTimestamp'];
	}//end __construct()
}//end class
