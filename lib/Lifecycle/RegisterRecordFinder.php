<?php

/**
 * Register Record Finder
 *
 * Runs exact-match lookups in the configured shillinq register through
 * OpenRegister's ObjectService, resolved lazily from the container. Uses the
 * real fluent API (ADR-022): setRegister/setSchema/findAll.
 *
 * @category Guard
 * @package  OCA\Shillinq\Lifecycle
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-06-14-bookkeeping-verplichtingenadministratie/tasks.md#task-1.4
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Lifecycle;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Shillinq\Support\RegisterSlug;
use OCA\Shillinq\Util\ObjectRows;
use OCP\IAppConfig;

/**
 * The register lookups the commitment guards share. A failure propagates;
 * the guard decides how to treat it.
 *
 * @spec openspec/changes/archive/2026-06-14-bookkeeping-verplichtingenadministratie/tasks.md#task-1.4
 */
final class RegisterRecordFinder {

	/**
	 * Hold the container and the app config.
	 *
	 * @param ObjectServiceInterface $objectService OpenRegister's object service, injected per ADR-083.
	 * @param IAppConfig         $appConfig App config for register slug resolution.
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
		private readonly IAppConfig $appConfig,
	) {
	}//end __construct()

	/**
	 * The records matching the query, as plain arrays.
	 *
	 * @param string      $schema Schema name.
	 * @param RecordQuery $query  Filters and limit.
	 *
	 * @return array<int, array<string, mixed>> Matching records (possibly empty).
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookkeeping-verplichtingenadministratie/tasks.md#task-1.4
	 */
	public function records(string $schema, RecordQuery $query): array {
		$config = $query->toConfig();

		$result = $this->objectService
			->setRegister(register: $this->registerSlug())
			->setSchema(schema: $schema)
			->findAll($config);

		// OpenRegister returns ObjectEntity rows; every caller reads plain arrays.
		return ObjectRows::all(rows: $result);
	}//end records()

	/**
	 * The first of a set of records, or null when there are none.
	 *
	 * @param array<int, array<string, mixed>> $records The records.
	 *
	 * @return array<string, mixed>|null The first record, or null.
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookkeeping-verplichtingenadministratie/tasks.md#task-1.4
	 */
	public function first(array $records): array|null {
		if (count($records) === 0) {
			return null;
		}

		return reset($records);
	}//end first()

	/**
	 * Return the configured register slug, falling back to 'shillinq'.
	 *
	 * @return string
	 */
	private function registerSlug(): string {
		return RegisterSlug::fromConfig(config: $this->appConfig);
	}//end registerSlug()
}//end class
