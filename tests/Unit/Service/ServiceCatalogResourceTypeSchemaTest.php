<?php

/**
 * The Service schema carries the optional `resourceTypeRef` the way the
 * service catalogue spec describes: a string for a service that needs a
 * resource type, null or absent for one that needs none.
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
 * @spec openspec/specs/bookings-service-catalog/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\Shillinq\Tests\Unit\Service\Support\RegisterSchema;
use PHPUnit\Framework\TestCase;

/**
 * Validates Service objects against the merged register schema.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
final class ServiceCatalogResourceTypeSchemaTest extends TestCase {

	/**
	 * A valid haircut service with every required field.
	 *
	 * @param array<string,mixed> $extra Fields to add or override.
	 *
	 * @return array<string,mixed>
	 */
	private static function haircut(array $extra = []): array {
		return $extra + [
			'serviceId' => 'haircut',
			'administrationId' => 'adm-1',
			'name' => 'Haircut',
			'code' => 'haircut',
			'duration' => 30,
			'basePrice' => 25.00,
			'currency' => 'EUR',
			'serviceCategory' => 'Hair',
			'status' => 'active',
		];
	}//end haircut()

	/**
	 * A service linked to the `hairdresser` resource type is saved with that reference intact.
	 *
	 * @return void
	 */
	public function testAServiceCanNameItsResourceType(): void {
		self::assertSame([], RegisterSchema::errors('Service', self::haircut(['resourceTypeRef' => 'hairdresser'])));

		$property = RegisterSchema::schema('Service')['properties']['resourceTypeRef'];
		self::assertSame('string', $property['type']);
		self::assertSame(128, $property['maxLength']);
		self::assertNotSame([], RegisterSchema::errors('Service', self::haircut(['resourceTypeRef' => str_repeat('x', 129)])), 'A reference longer than the field allows is refused');
	}//end testAServiceCanNameItsResourceType()

	/**
	 * A subscription or product needs no resource: null, or no field at all, is valid.
	 *
	 * @return void
	 */
	public function testAServiceWithoutAResourceRequirementIsValid(): void {
		self::assertSame([], RegisterSchema::errors('Service', self::haircut(['resourceTypeRef' => null])));
		self::assertSame([], RegisterSchema::errors('Service', self::haircut()));
		self::assertNotContains('resourceTypeRef', RegisterSchema::schema('Service')['required'], 'The resource type is never required');
	}//end testAServiceWithoutAResourceRequirementIsValid()
}//end class
