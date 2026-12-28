<?php

/**
 * Fluent object-service fake for the SEPA tests, in its own file so every test that uses it can load it.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/bookkeeping-sepa-direct-debit/specs/bookkeeping-sepa-direct-debit/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

/**
 * Fluent fake serving per-schema rows keyed by simple filter equality.
 */
final class FakeSepaObjectService {

	/**
	 * @var array<string, array<int, array<string,mixed>>>
	 */
	private array $rows;

	private string $schema = '';

	/**
	 * @param array<string, array<int, array<string,mixed>>> $rows Seed rows.
	 */
	public function __construct(array $rows) {
		$this->rows = $rows;

	}//end __construct()

	public function setRegister(string $r): self {
		return $this;
	}//end setRegister()

	public function setSchema(string $s): self {
		$this->schema = $s;
		return $this;
	}//end setSchema()

	/**
	 * @param array<string,mixed> $opts Find options — uses 'filters' nested map.
	 *
	 * @return array<int, array<string,mixed>>
	 */
	public function findAll(array $opts = []): array {
		$rows = ($this->rows[$this->schema] ?? []);
		$filters = ($opts['filters'] ?? []);

		return array_values(array_filter(
			$rows,
			static function (array $row) use ($filters): bool {
				foreach ($filters as $k => $v) {
					if (($row[$k] ?? null) !== $v) {
						return false;
					}
				}

				return true;
			}
		));

	}//end findAll()
}//end class
