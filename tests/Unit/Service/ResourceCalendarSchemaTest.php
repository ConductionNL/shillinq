<?php

/**
 * Resources and calendars are accepted by the register schema the way the
 * bookings spec describes: staff and room resources, and a calendar with a
 * time zone and Dutch working hours that is linked to its resource.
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
 * @spec openspec/specs/bookings/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\Shillinq\Tests\Unit\Service\Support\RegisterSchema;
use PHPUnit\Framework\TestCase;

/**
 * Validates Resource and Calendar objects against the merged register schema.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
final class ResourceCalendarSchemaTest extends TestCase {

	/**
	 * A resource with every required field.
	 *
	 * @param string $type The resource type.
	 * @param string $name The resource name.
	 *
	 * @return array<string,mixed>
	 */
	private static function resource(string $type, string $name): array {
		return [
			'administrationId' => 'adm-1',
			'resourceId' => 'res-001',
			'name' => $name,
			'status' => 'active',
			'type' => $type,
		];
	}//end resource()

	/**
	 * A staff resource is accepted, and a resource starts out active.
	 *
	 * @return void
	 */
	public function testAStaffResourceIsAccepted(): void {
		self::assertSame([], RegisterSchema::errors('Resource', self::resource('staff', 'Jan Peeters')));
		self::assertSame('active', RegisterSchema::schema('Resource')['properties']['status']['default']);
		self::assertNotSame([], RegisterSchema::errors('Resource', self::resource('spaceship', 'Jan Peeters')), 'A type outside the list is refused');
	}//end testAStaffResourceIsAccepted()

	/**
	 * A room resource is accepted.
	 *
	 * @return void
	 */
	public function testARoomResourceIsAccepted(): void {
		self::assertSame([], RegisterSchema::errors('Resource', self::resource('room', 'Vergaderruimte A')));
		self::assertContains('room', RegisterSchema::schema('Resource')['properties']['type']['enum']);
	}//end testARoomResourceIsAccepted()

	/**
	 * A calendar with Amsterdam time and weekday hours is accepted, and it must name its resource.
	 *
	 * @return void
	 */
	public function testACalendarWithDutchWorkingHoursIsLinkedToItsResource(): void {
		$calendar = [
			'administrationId' => 'adm-1',
			'calendarId' => 'cal-1',
			'resource' => 'res-001',
			'timeZone' => 'Europe/Amsterdam',
			'status' => 'active',
			'workingHours' => [
				'monday' => '09:00-17:00',
				'tuesday' => '09:00-17:00',
				'wednesday' => '09:00-17:00',
				'thursday' => '09:00-17:00',
				'friday' => '09:00-17:00',
			],
		];
		self::assertSame([], RegisterSchema::errors('Calendar', $calendar));

		unset($calendar['resource']);
		self::assertNotSame([], RegisterSchema::errors('Calendar', $calendar), 'A calendar without its resource is refused');
	}//end testACalendarWithDutchWorkingHoursIsLinkedToItsResource()
}//end class
