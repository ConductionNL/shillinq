<?php

/**
 * Shillinq InventoryScannerSync
 *
 * One upload batch of InventoryMobileScannerService: the object service and
 * register it writes to, the submitter and their roles, the administration
 * and the server timestamp every record of the batch carries. Never leaves
 * the service.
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
 * The store, submitter, tenant and timestamp of one scanner upload batch.
 *
 * @spec openspec/specs/inventory-mobile-scanner/spec.md
 */
final class InventoryScannerSync {
	/**
	 * Hold the batch.
	 *
	 * @param object $objectService OpenRegister's object service.
	 * @param string $registerSlug Shillinq register slug.
	 * @param string $userId Authenticated user id.
	 * @param list<string> $roles Role strings the user holds.
	 * @param string $administrationId Tenant scope.
	 * @param string $serverTimestamp ISO 8601 server timestamp.
	 */
	public function __construct(
		public readonly object $objectService,
		public readonly string $registerSlug,
		public readonly string $userId,
		public readonly array $roles,
		public readonly string $administrationId,
		public readonly string $serverTimestamp,
	) {
	}//end __construct()
}//end class
