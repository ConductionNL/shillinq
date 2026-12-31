<?php

/**
 * HourBooking register fragment.
 *
 * @category Tests
 * @package  OCA\Shillinq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://shillinq.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/hours-to-humaniq/tasks.md#task-4.4
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Settings;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * A humaniq hour can carry its WBSO tags, rate and posting in shillinq.
 *
 * Decision 8 Dec 2026 (hours-to-humaniq 4.4, option (b)): the hour itself
 * lives in humaniq as a TimeEntry; shillinq keeps one HourBooking per hour
 * with the WBSO tags, the recognised rate and the ledger posting, so the WBSO
 * export can read humaniq hours once the side-by-side proof holds.
 */
#[CoversNothing]
class HourBookingSchemaTest extends TestCase {

	/**
	 * The fields the decision names for the booking.
	 */
	private const DECIDED_FIELDS = [
		'timeEntryId',
		'wbsoTagId',
		'activityCodeId',
		'tagSource',
		'wbsoTaggedAt',
		'recognisedRate',
		'glTransactionId',
	];

	/**
	 * The HourBooking schema as the fragment declares it.
	 *
	 * @return array<string, mixed> The schema.
	 */
	private function schema(): array {
		$path = __DIR__ . '/../../../lib/Settings/register.d/hours-to-humaniq-hour-booking.json';
		$doc  = json_decode((string) file_get_contents($path), associative: true);
		self::assertIsArray(actual: $doc, message: 'The HourBooking fragment must be valid JSON.');

		$schema = ($doc['components']['schemas']['HourBooking'] ?? null);
		self::assertIsArray(actual: $schema, message: 'The fragment must declare the HourBooking schema.');

		return $schema;
	}

	/**
	 * Every decided field is declared, so MagicMapper does not discard it.
	 *
	 * @return void
	 */
	public function testEveryDecidedFieldIsDeclared(): void {
		$properties = $this->schema()['properties'];

		foreach (self::DECIDED_FIELDS as $field) {
			self::assertArrayHasKey(key: $field, array: $properties, message: 'HourBooking does not declare ' . $field . '.');
		}
	}

	/**
	 * Only the hour and the administration are required; an untagged hour is a
	 * valid booking.
	 *
	 * @return void
	 */
	public function testOnlyTheHourAndTheAdministrationAreRequired(): void {
		$schema = $this->schema();

		self::assertSame(expected: ['timeEntryId', 'administrationId'], actual: $schema['required']);

		foreach (['wbsoTagId', 'activityCodeId', 'tagSource', 'wbsoTaggedAt', 'recognisedRate', 'glTransactionId'] as $field) {
			self::assertTrue(
				condition: ($schema['properties'][$field]['nullable'] ?? false),
				message: $field . ' must be nullable: an hour outside WBSO, or not yet posted, is still a booking.'
			);
		}
	}

	/**
	 * The hour reference is weak: the TimeEntry lives in humaniq's register.
	 *
	 * @return void
	 */
	public function testTheTimeEntryReferenceIsWeak(): void {
		$timeEntry = $this->schema()['properties']['timeEntryId'];

		self::assertSame(expected: 'string', actual: $timeEntry['type']);
		foreach (['relatedSchema', '$ref'] as $relationKey) {
			self::assertArrayNotHasKey(
				key: $relationKey,
				array: $timeEntry,
				message: 'timeEntryId must not declare ' . $relationKey . ': shillinq cannot resolve or cascade a humaniq TimeEntry.'
			);
		}
	}

	/**
	 * The tag source keeps UrenRegistratie's vocabulary, so the export guard
	 * reads both sides the same way during the side-by-side run.
	 *
	 * @return void
	 */
	public function testTheTagSourceMatchesUrenRegistratie(): void {
		$settings = __DIR__ . '/../../../lib/Settings';
		$register = json_decode((string) file_get_contents($settings . '/shillinq_register.json'), associative: true);
		$uren     = $register['components']['schemas']['UrenRegistratie']['properties']['tagSource']['enum'];

		self::assertSame(expected: $uren, actual: $this->schema()['properties']['tagSource']['enum']);
		self::assertSame(expected: $uren, actual: array_keys($this->schema()['properties']['tagSource']['x-enum-labels']));
	}

	/**
	 * The register declares the schema, so a clean install creates it.
	 *
	 * @return void
	 */
	public function testTheRegisterDeclaresTheSchema(): void {
		$path = __DIR__ . '/../../../lib/Settings/register.d/000-register-declaration.json';
		$doc  = json_decode((string) file_get_contents($path), associative: true);

		self::assertContains(needle: 'HourBooking', haystack: $doc['components']['registers']['shillinq']['schemas']);
	}
}
