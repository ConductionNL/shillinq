<?php

/**
 * Unit tests for BookingTimelineFields.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-06-14-bookings-pipelinq-customer-bridge-07-timeline-publish-core/tasks.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Listener;

use OCA\Shillinq\Listener\BookingTimelineFields;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Tests the Appointment schema match and the fixed timeline fields.
 */
#[CoversClass(BookingTimelineFields::class)]
class BookingTimelineFieldsTest extends TestCase {

	/**
	 * Schema strings that identify the Appointment schema, or not.
	 *
	 * @return array<string, array{0: string, 1: bool}>
	 */
	public static function schemaProvider(): array {
		return [
			'plain slug' => ['appointment', true],
			'mixed case with spaces' => ['  Appointment ', true],
			'register/schema pair' => ['bookings/Appointment', true],
			'other schema' => ['service', false],
			'suffix without slash' => ['myappointment', false],
			'empty string' => ['', false],
		];
	}//end schemaProvider()

	/**
	 * The schema match is permissive about case, spaces and a register prefix.
	 *
	 * @param string $schema   The schema identifier.
	 * @param bool   $expected Whether it is the Appointment schema.
	 *
	 * @return void
	 */
	#[DataProvider('schemaProvider')]
	public function testIsAppointmentSchema(string $schema, bool $expected): void {
		self::assertSame(expected: $expected, actual: (new BookingTimelineFields())->isAppointmentSchema(schema: $schema));
	}//end testIsAppointmentSchema()

	/**
	 * The contact and booking ids are trimmed and empty when missing.
	 *
	 * @return void
	 */
	public function testContactAndExternalIdAreTrimmedAndEmptyWhenMissing(): void {
		$fields = new BookingTimelineFields();

		self::assertSame(expected: 'c-1', actual: $fields->contactId(appointment: ['pipelinqContactId' => ' c-1 ']));
		self::assertSame(expected: '', actual: $fields->contactId(appointment: []));
		self::assertSame(expected: '', actual: $fields->contactId(appointment: ['pipelinqContactId' => null]));
		self::assertSame(expected: 'b-9', actual: $fields->externalId(appointment: ['appointmentId' => "b-9\n"]));
		self::assertSame(expected: '', actual: $fields->externalId(appointment: ['other' => 'x']));
	}//end testContactAndExternalIdAreTrimmedAndEmptyWhenMissing()

	/**
	 * The metadata holds the six fixed keys, absent fields as empty strings.
	 *
	 * @return void
	 */
	public function testMetadataHasSixFixedKeysWithEmptyStringsForAbsentFields(): void {
		$fields = new BookingTimelineFields();

		self::assertSame(
			expected: [
				'bookingNumber' => 'b-9',
				'service' => 's-1',
				'startTime' => '2027-01-05T09:00:00+00:00',
				'endTime' => '',
				'resourceId' => '',
				'status' => 'confirmed',
			],
			actual: $fields->metadata(
				appointment: [
					'appointmentId' => 'b-9',
					'serviceId' => 's-1',
					'startTime' => '2027-01-05T09:00:00+00:00',
					'status' => 'confirmed',
					'note' => 'dropped',
				]
			)
		);
		self::assertSame(
			expected: ['bookingNumber', 'service', 'startTime', 'endTime', 'resourceId', 'status'],
			actual: array_keys($fields->metadata(appointment: []))
		);
		self::assertSame(expected: '', actual: $fields->metadata(appointment: [])['bookingNumber']);
	}//end testMetadataHasSixFixedKeysWithEmptyStringsForAbsentFields()
}//end class
