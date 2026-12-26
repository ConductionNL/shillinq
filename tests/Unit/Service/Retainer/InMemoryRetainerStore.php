<?php

/**
 * In-memory RetainerPool / RetainerDrawdown store for the drawdown writer.
 *
 * @category Tests
 * @package  OCA\Shillinq\Tests\Unit\Service\Retainer
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service\Retainer;

/**
 * Duck-typed object service double: findAll on property filters, find by id, saveObject.
 */
final class InMemoryRetainerStore {
	/**
	 * Rows per schema, keyed by id.
	 *
	 * @var array<string, array<string, array<string, mixed>>>
	 */
	private array $rows = [];

	/**
	 * Ids of the pools saved, in order.
	 *
	 * @var array<int, string>
	 */
	public array $savedPools = [];

	/**
	 * Seed the pools.
	 *
	 * @param array<int, array<string, mixed>> $pools The pools.
	 */
	public function __construct(array $pools) {
		foreach ($pools as $pool) {
			$this->rows['RetainerPool'][(string) $pool['id']] = $pool;
		}
	}//end __construct()

	/**
	 * Rows of a schema, in insertion order.
	 *
	 * @param string $schema The schema.
	 *
	 * @return array<int, array<string, mixed>> The rows.
	 */
	public function rows(string $schema): array {
		return array_values($this->rows[$schema] ?? []);
	}//end rows()

	/**
	 * Rows whose properties equal every filter.
	 *
	 * @param array<string, mixed> $config The query.
	 * @param string               $schema The schema.
	 *
	 * @return array<int, array<string, mixed>> The rows.
	 */
	public function findAll(array $config=[], string $schema=''): array {
		$filters = (array) ($config['filters'] ?? []);
		return array_values(
			array_filter(
				$this->rows($schema),
				static fn (array $row): bool => array_intersect_assoc(array_map('strval', array_filter($row, 'is_scalar')), $filters) === $filters
			)
		);
	}//end findAll()

	/**
	 * A row by id.
	 *
	 * @param string|int $id     The id.
	 * @param string     $schema The schema.
	 *
	 * @return array<string, mixed>|null The row.
	 */
	public function find(string|int $id, string $schema=''): ?array {
		return ($this->rows[$schema][(string) $id] ?? null);
	}//end find()

	/**
	 * Create or update a row.
	 *
	 * @param array<string, mixed> $object The object.
	 * @param string               $schema The schema.
	 * @param string|null          $uuid   The id to update.
	 *
	 * @return array<string, mixed> The saved row.
	 */
	public function saveObject(array $object, string $schema='', ?string $uuid=null): array {
		$id = ($uuid ?? ($schema.'-'.(count($this->rows[$schema] ?? []) + 1)));
		$object['id'] = $id;
		$this->rows[$schema][$id] = $object;
		if ($schema === 'RetainerPool') {
			$this->savedPools[] = $id;
		}

		return $object;
	}//end saveObject()
}//end class
