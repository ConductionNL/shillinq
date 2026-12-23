<?php

/**
 * SavesRegisterRows (shared register reads and writes).
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Standards
 * @package  OCA\Shillinq\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec exclude infrastructure utility with no feature requirement of its own; it is
 *   exercised through the features that call it
 */

declare(strict_types=1);

namespace OCA\Shillinq\Support;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;

/**
 * Rows of a schema, one save and the register slug, for a service that holds
 * `$this->objectService` (ObjectServiceInterface) and `$this->appConfig` (IAppConfig).
 */
trait SavesRegisterRows {

	/**
	 * Rows of a schema matching filters, as arrays.
	 *
	 * @param string               $schema  The schema slug.
	 * @param array<string, mixed> $filters The filters.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function rows(string $schema, array $filters): array {
		$found = $this->objectService->setRegister($this->register())->setSchema($schema)->findAll(['filters' => $filters]);
		$rows = [];
		foreach ((array)($found['results'] ?? $found) as $row) {
			if (is_object($row) === true && method_exists($row, 'jsonSerialize') === true) {
				$row = $row->jsonSerialize();
			}

			if (is_array($row) === true) {
				$rows[] = $row;
			}
		}

		return $rows;
	}//end rows()

	/**
	 * Save one object and return it as an array.
	 *
	 * @param string               $schema The schema slug.
	 * @param array<string, mixed> $data   The object.
	 *
	 * @return array<string, mixed>
	 */
	private function save(string $schema, array $data): array {
		$id = (string)($data['id'] ?? ($data['@self']['id'] ?? ''));
		$uuid = null;
		if ($id !== '') {
			$uuid = $id;
		}

		$saved = $this->objectService->setRegister($this->register())->setSchema($schema)->saveObject(
			object: $data,
			options: new ObjectSaveOptions(uuid: $uuid)
		);
		$out = $saved->jsonSerialize();
		if (is_array($out) === false) {
			return [];
		}

		return $out;
	}//end save()

	/**
	 * The register slug.
	 *
	 * @return string
	 */
	private function register(): string {
		return RegisterSlug::fromConfig(config: $this->appConfig);
	}//end register()
}//end trait
