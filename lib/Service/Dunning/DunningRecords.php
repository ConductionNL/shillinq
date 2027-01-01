<?php

/**
 * Shillinq dunning records
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Reads and saves the records the dunning ladder works on (invoices, runs,
 * pauses, ladders) in the configured register, through OpenRegister's
 * object service (ADR-083).
 *
 * @category Service
 * @package  OCA\Shillinq\Service\Dunning
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-06-14-bookkeeping-credit-control-dunning/tasks.md#task-12
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service\Dunning;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Shillinq\Support\RegisterSlug;
use OCA\Shillinq\Util\ObjectIdentifier;
use OCP\IAppConfig;
use Psr\Log\LoggerInterface;

/**
 * Register reads and writes for the dunning ladder.
 *
 * @spec openspec/changes/archive/2026-06-14-bookkeeping-credit-control-dunning/tasks.md#task-12
 */
class DunningRecords {
	/**
	 * Constructor.
	 *
	 * @param ObjectServiceInterface $objectService OpenRegister's object service, injected per ADR-083.
	 * @param IAppConfig             $appConfig     Names the register.
	 * @param LoggerInterface        $logger        Logs a failed read.
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
		private readonly IAppConfig $appConfig,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Find the first matching record (or null).
	 *
	 * @param string $schema Schema slug.
	 * @param array<string,mixed> $filters Filter map.
	 *
	 * @return array<string,mixed>|null
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookkeeping-credit-control-dunning/tasks.md#task-12
	 */
	public function fetchOne(string $schema, array $filters): ?array {
		$rows = $this->findAll(schema: $schema, filters: $filters);
		if ($rows === []) {
			return null;
		}

		return $rows[0];
	}//end fetchOne()

	/**
	 * Look one record up by its IDENTIFIER.
	 *
	 * ⚠️ NOT `fetchOne(schema: …, filters: ['id' => …])`. `filters` addresses
	 * the object's JSON properties; the ObjectEntity's `id` is its own column,
	 * merged into the serialised output only afterwards. That shape matches
	 * ZERO rows against real OpenRegister for every value, uuids included, and
	 * it does so silently — no exception, nothing logged, an empty result
	 * indistinguishable from a genuinely absent record. Every identifier
	 * lookup in this service used to be written that way, so each one took its
	 * not-found branch on every call in production while passing green under a
	 * double that matched `id` as a plain array key.
	 *
	 * `ObjectIdentifier::findOne()` uses `find()`, which resolves the entity by
	 * id/uuid/slug, and gives it its own try/catch because `find()` THROWS on a
	 * miss rather than returning null.
	 *
	 * @param string      $schema           Schema slug.
	 * @param string      $id               The record's uuid, id or slug.
	 * @param string|null $fallbackProperty JSON property to match when $id is
	 *                                      not an identifier the engine resolves.
	 *
	 * @return array<string,mixed>|null The record, or null when genuinely absent.
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookkeeping-credit-control-dunning/tasks.md#task-12
	 */
	public function fetchById(string $schema, string $id, ?string $fallbackProperty = null): ?array {
		try {
			$scoped = $this->objectService
				->setRegister($this->register())
				->setSchema($schema);
		} catch (\Throwable $e) {
			$this->logger->warning('Shillinq: dunning scope for ' . $schema . ' failed: ' . $e->getMessage());
			return null;
		}

		return ObjectIdentifier::findOne(
			scoped: $scoped,
			id: $id,
			fallbackProperty: $fallbackProperty
		);
	}//end fetchById()

	/**
	 * Find all matching records via the canonical OR ObjectService API.
	 *
	 * @param string $schema Schema slug.
	 * @param array<string,mixed> $filters Filter map.
	 *
	 * @return array<int,array<string,mixed>>
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookkeeping-credit-control-dunning/tasks.md#task-12
	 */
	public function findAll(string $schema, array $filters): array {
		try {
			$rows = $this->objectService
				->setRegister($this->register())
				->setSchema($schema)
				->findAll(['filters' => $filters]);
			// OpenRegister answers ObjectEntity records; every caller reads arrays.
			$records = [];
			foreach (array_values((array) $rows) as $row) {
				if ($row instanceof \JsonSerializable) {
					$records[] = (array) $row->jsonSerialize();
					continue;
				}

				$records[] = (array) $row;
			}

			return $records;
		} catch (\Throwable $e) {
			$this->logger->warning('Shillinq: dunning findAll(' . $schema . ') failed: ' . $e->getMessage());
			return [];
		}

	}//end findAll()

	/**
	 * Persist a record via the canonical OR ObjectService API.
	 *
	 * @param string $schema Schema slug.
	 * @param array<string,mixed> $data Record body.
	 *
	 * @return array<string,mixed> The saved record (with id).
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookkeeping-credit-control-dunning/tasks.md#task-12
	 */
	public function saveObject(string $schema, array $data): array {
		$saved = $this->objectService
			->setRegister($this->register())
			->setSchema($schema)
			->saveObject($data);

		return $saved->jsonSerialize();
	}//end saveObject()

	/**
	 * Resolve the configured OpenRegister register slug.
	 *
	 * @return string The register slug.
	 */
	private function register(): string {
		return RegisterSlug::fromConfig(config: $this->appConfig);
	}//end register()

}//end class
