<?php

/**
 * ReadsFoundRows (shared register row reader).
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

/**
 * The rows of a schema as arrays and the register slug, for a service that holds
 * `$this->objectService` (ObjectServiceInterface) and `$this->appConfig` (IAppConfig).
 */
trait ReadsFoundRows {

	/**
	 * Rows of a schema as arrays.
	 *
	 * @param string              $schema  The schema slug.
	 * @param array<string,mixed> $filters The filters.
	 *
	 * @return list<array<string,mixed>>
	 */
	private function rows(string $schema, array $filters): array {
		$found = $this->objectService->setRegister($this->register())->setSchema($schema)->findAll(['filters' => $filters]);
		$rows = [];
		foreach ($found as $row) {
			if (is_array($row) === false) {
				$row = $row->jsonSerialize();
			}

			$rows[] = $row;
		}

		return $rows;
	}//end rows()

	/**
	 * The configured register slug.
	 *
	 * @return string
	 */
	private function register(): string {
		return RegisterSlug::fromConfig(config: $this->appConfig);
	}//end register()
}//end trait
