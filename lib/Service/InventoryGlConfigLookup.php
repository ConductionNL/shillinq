<?php

/**
 * Inventory GL configuration lookup
 *
 * Reads the active InventoryGLConfig of an administration, the one place that
 * says which accounts the inventory postings (sale dispatch, goods receipt,
 * count variance) hit. A posting service asks it first and falls back to the
 * app configuration only when the administration has no active record.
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
 * @spec openspec/specs/inventory-cogs-posting/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCP\IAppConfig;
use Psr\Log\LoggerInterface;

/**
 * Reads the active InventoryGLConfig of one administration.
 *
 * @spec openspec/specs/inventory-cogs-posting/spec.md
 */
final class InventoryGlConfigLookup {
	private const SCHEMA = 'InventoryGLConfig';

	/**
	 * Construct the lookup.
	 *
	 * @param ObjectServiceInterface $objectService OpenRegister's object service.
	 * @param IAppConfig $appConfig App config for the register slug.
	 * @param LoggerInterface $logger Logger for diagnostics.
	 * @param string $source The asking service, for the log.
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
		private readonly IAppConfig $appConfig,
		private readonly LoggerInterface $logger,
		private readonly string $source,
	) {
	}//end __construct()

	/**
	 * The active configuration of the administration, or null.
	 *
	 * @param string $administrationId The administration.
	 *
	 * @return array<string,mixed>|null The config row, or null when none is active.
	 *
	 * @spec openspec/specs/inventory-cogs-posting/spec.md
	 */
	public function active(string $administrationId): ?array {
		if ($administrationId === '') {
			return null;
		}

		$store = new SchemaRecordStore(
			binding: new RegisterBinding(objectService: $this->objectService, appConfig: $this->appConfig),
			log: new RecordStoreLog(logger: $this->logger, source: $this->source)
		);

		return $store->findOne(
			schema: self::SCHEMA,
			filters: ['administrationId' => $administrationId, 'isActive' => true]
		);
	}//end active()

	/**
	 * One account number of the active configuration, '' when there is none.
	 *
	 * @param string $administrationId The administration.
	 * @param string $field The config property, for example inventoryAssetAccountNumber.
	 *
	 * @return string The trimmed account number, or ''.
	 *
	 * @spec openspec/specs/inventory-cogs-posting/spec.md
	 */
	public function account(string $administrationId, string $field): string {
		$config = $this->active(administrationId: $administrationId);
		if ($config === null) {
			return '';
		}

		return trim((string)($config[$field] ?? ''));
	}//end account()
}//end class
