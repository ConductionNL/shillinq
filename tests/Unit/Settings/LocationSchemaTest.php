<?php

/**
 * Unit tests for the Location schema of the warehouse hierarchy as the register declares it: which objects
 * validate, which are refused, and that a location code is declared unique per administration (REQ-LOC-002).
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters

namespace OCA\Shillinq\Tests\Unit\Settings;

use OCA\Shillinq\Tests\Unit\Service\Support\RegisterSchema;
use PHPUnit\Framework\TestCase;

/**
 * Validates Location objects against the merged register schema.
 */
class LocationSchemaTest extends TestCase {

	/**
	 * A minimal warehouse with the schema's required fields.
	 *
	 * @param array<string,mixed> $overrides Fields to replace or add.
	 *
	 * @return array<string,mixed>
	 */
	private static function warehouse(array $overrides = []): array {
		return array_merge(
			['name' => 'Main Warehouse', 'locationCode' => 'W-01', 'locationType' => 'warehouse', 'administrationId' => 'adm-1'],
			$overrides
		);

	}//end warehouse()

	/**
	 * A warehouse with only its required fields validates.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/inventory-multi-warehouse/spec.md#scenario-schema-validator-accepts-minimal-warehouse-location
	 */
	public function testAMinimalWarehouseValidates(): void {
		$this->assertSame([], RegisterSchema::errors('Location', self::warehouse()));

	}//end testAMinimalWarehouseValidates()

	/**
	 * A location missing a required field, with a type outside the hierarchy or with a malformed code is refused.
	 *
	 * @return void
	 */
	public function testAnIncompleteOrMalformedLocationIsRefused(): void {
		$noType = self::warehouse();
		unset($noType['locationType']);

		$this->assertNotSame([], RegisterSchema::errors('Location', $noType), 'The location type is required.');
		$this->assertNotSame([], RegisterSchema::errors('Location', self::warehouse(['locationType' => 'aisle'])), 'Only warehouse, zone, bin and in-transit exist.');
		$this->assertNotSame([], RegisterSchema::errors('Location', self::warehouse(['locationCode' => 'w 01'])), 'A code is capitals, digits, hyphen or underscore.');

	}//end testAnIncompleteOrMalformedLocationIsRefused()

	/**
	 * A zone and a bin carry their parent; the hierarchy fields are optional strings.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/inventory-multi-warehouse/spec.md#scenario-location-hierarchy-supports-parent-child-references
	 */
	public function testAZoneUnderAWarehouseValidates(): void {
		$zone = self::warehouse(['locationCode' => 'Z-01', 'locationType' => 'zone', 'parentLocationId' => 'loc-w01']);

		$this->assertSame([], RegisterSchema::errors('Location', $zone));

	}//end testAZoneUnderAWarehouseValidates()

	/**
	 * The register declares a location code unique per administration.
	 *
	 * @return void
	 */
	public function testALocationCodeIsDeclaredUniquePerAdministration(): void {
		$this->assertSame([['administrationId', 'locationCode']], RegisterSchema::schema('Location')['x-openregister-unique']);

	}//end testALocationCodeIsDeclaredUniquePerAdministration()
}//end class
