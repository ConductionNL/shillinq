<?php

/**
 * Scoped Lease Rows
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Reads an administration's objects of one schema and scopes the object
 * service to the register, for the services that book exempt-lease journals.
 * The using class holds `$objectService` and `$settings`.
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
 * @spec openspec/specs/bookkeeping-lease-exemptions/spec.md#req-le-006-exempt-lease-gl-postings-shall-use-dedicated-account-subtypes
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Shillinq\Util\ObjectRows;

/**
 * Scoped reads of an administration's objects.
 *
 * @spec openspec/specs/bookkeeping-lease-exemptions/spec.md#req-le-006-exempt-lease-gl-postings-shall-use-dedicated-account-subtypes
 */
trait ScopedLeaseRows {

	/**
	 * The administration's objects of a schema.
	 *
	 * @param string $schema           The schema.
	 * @param string $administrationId The administration.
	 *
	 * @return list<array<string,mixed>>
	 *
	 * @spec openspec/specs/bookkeeping-lease-exemptions/spec.md#req-le-006-exempt-lease-gl-postings-shall-use-dedicated-account-subtypes
	 */
	private function rows(string $schema, string $administrationId): array {
		$rows = ObjectRows::all(rows: $this->scoped(schema: $schema)->findAll(['filters' => ['administrationId' => $administrationId]]));

		return array_values(array_filter($rows, 'is_array'));
	}//end rows()

	/**
	 * The object service scoped to the register and a schema.
	 *
	 * @param string $schema The schema.
	 *
	 * @return ObjectServiceInterface
	 *
	 * @spec openspec/specs/bookkeeping-lease-exemptions/spec.md#req-le-006-exempt-lease-gl-postings-shall-use-dedicated-account-subtypes
	 */
	private function scoped(string $schema): ObjectServiceInterface {
		return $this->objectService->setRegister($this->settings->getRegisterSlug())->setSchema($schema);
	}//end scoped()
}//end trait
