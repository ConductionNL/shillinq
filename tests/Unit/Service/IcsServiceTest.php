<?php

/**
 * Unit tests for IcsService.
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
 * @spec openspec/changes/archive/2026-06-14-bookings-confirm-flow/tasks.md#task-20
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\Shillinq\Service\Booking\TimezoneResolver;
use OCA\Shillinq\Service\IcsService;
use OCP\IConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Behavioural tests for the RFC 5545 ICS composer (REQ-BCF-003/009).
 */
final class IcsServiceTest extends TestCase {

	/**
	 * Construct an IcsService with a stub TimezoneResolver pinned to a
	 * specific IANA timezone for deterministic output.
	 *
	 * @param string $tz IANA timezone id.
	 *
	 * @return IcsService
	 */
	private function buildService(string $tz = 'Europe/Amsterdam'): IcsService {
		$config = $this->createStub(IConfig::class);
		$config->method('getUserValue')->willReturn($tz);

		$resolver = new TimezoneResolver(config: $config, logger: new NullLogger());
		return new IcsService(timezoneResolver: $resolver, logger: new NullLogger());
	}//end buildService()

	/**
	 * The generated ICS contains the canonical RFC 5545 envelope.
	 */
	public function testEmitsCanonicalEnvelope(): void {
		$ics = $this->buildService()->generateIcs(
			appointment: [
				'appointmentId' => 'apt-001',
				'startTime' => '2026-05-22T12:30:00Z',
				'endTime' => '2026-05-22T13:00:00Z',
			],
			customer: ['id' => 'cust-1', 'userId' => 'jan', 'email' => 'jan@example.nl', 'name' => 'Jan'],
			confirmUrl: 'https://example.nl/index.php/apps/shillinq/confirm/apt-001?token=xyz',
			context: ['serviceName' => 'Intake consultation'],
		);

		self::assertStringContainsString('BEGIN:VCALENDAR', $ics);
		self::assertStringContainsString('END:VCALENDAR', $ics);
		self::assertStringContainsString('METHOD:REQUEST', $ics);
		self::assertStringContainsString('PRODID:', $ics);
		self::assertStringContainsString('BEGIN:VEVENT', $ics);
		self::assertStringContainsString('END:VEVENT', $ics);

	}//end testEmitsCanonicalEnvelope()

	/**
	 * Lines are CRLF-terminated per RFC 5545 §3.1.
	 */
	public function testLinesAreCrlfTerminated(): void {
		$ics = $this->buildService()->generateIcs(
			appointment: [
				'appointmentId' => 'apt-001',
				'startTime' => '2026-05-22T12:30:00Z',
				'endTime' => '2026-05-22T13:00:00Z',
			],
			customer: ['email' => 'jan@example.nl'],
			confirmUrl: 'https://example.nl/confirm/apt-001?token=xyz',
		);

		self::assertStringContainsString("\r\n", $ics);

	}//end testLinesAreCrlfTerminated()

	/**
	 * DTSTART/DTEND include the resolved TZID.
	 */
	public function testEmitsTzidOnDtstartAndDtend(): void {
		$ics = $this->buildService('Europe/Amsterdam')->generateIcs(
			appointment: [
				'appointmentId' => 'apt-001',
				'startTime' => '2026-05-22T12:30:00Z',
				'endTime' => '2026-05-22T13:00:00Z',
			],
			customer: ['userId' => 'jan', 'email' => 'jan@example.nl'],
			confirmUrl: 'https://example.nl/confirm/apt-001?token=xyz',
			context: ['serviceName' => 'Service A'],
		);

		self::assertStringContainsString('DTSTART;TZID=Europe/Amsterdam:', $ics);
		self::assertStringContainsString('DTEND;TZID=Europe/Amsterdam:', $ics);

	}//end testEmitsTzidOnDtstartAndDtend()

	/**
	 * VTIMEZONE block is emitted with the resolved TZID.
	 */
	public function testEmitsVtimezoneBlock(): void {
		$ics = $this->buildService('Europe/Amsterdam')->generateIcs(
			appointment: [
				'appointmentId' => 'apt-001',
				'startTime' => '2026-05-22T12:30:00Z',
				'endTime' => '2026-05-22T13:00:00Z',
			],
			customer: ['userId' => 'jan', 'email' => 'jan@example.nl'],
			confirmUrl: 'https://example.nl/confirm/apt-001?token=xyz',
		);

		self::assertStringContainsString('BEGIN:VTIMEZONE', $ics);
		self::assertStringContainsString('TZID:Europe/Amsterdam', $ics);
		self::assertStringContainsString('END:VTIMEZONE', $ics);

	}//end testEmitsVtimezoneBlock()

	/**
	 * SUMMARY, ATTACH and URL properties reference the supplied context.
	 */
	public function testEmbedsContextProperties(): void {
		$ics = $this->buildService()->generateIcs(
			appointment: [
				'appointmentId' => 'apt-001',
				'startTime' => '2026-05-22T12:30:00Z',
				'endTime' => '2026-05-22T13:00:00Z',
				'notes' => 'Wheelchair access required.',
			],
			customer: ['userId' => 'jan', 'email' => 'jan@example.nl', 'name' => 'Jan'],
			confirmUrl: 'https://example.nl/confirm/apt-001?token=xyz',
			context: ['serviceName' => 'Intake consultation', 'location' => 'Room A', 'organizerEmail' => 'ops@example.nl'],
		);

		self::assertStringContainsString('SUMMARY:Intake consultation', $ics);
		self::assertStringContainsString('LOCATION:Room A', $ics);
		self::assertStringContainsString('DESCRIPTION:Wheelchair access required.', $ics);
		self::assertStringContainsString('ATTACH;FMTTYPE=text/calendar:https://example.nl/confirm/apt-001?token=xyz', $ics);
		self::assertStringContainsString('URL:https://example.nl/confirm/apt-001?token=xyz', $ics);
		self::assertStringContainsString('ATTENDEE', $ics);
		self::assertStringContainsString('ORGANIZER:mailto:ops@example.nl', $ics);

	}//end testEmbedsContextProperties()

	/**
	 * Scenario "ICS attachment is RFC 5545 compliant with TZID": one document
	 * carries the Amsterdam wall-clock start and end, the full VTIMEZONE rules,
	 * the METHOD and the event properties.
	 *
	 * @return void
	 */
	public function testTheIcsOfAnAmsterdamAppointmentIsRfc5545Compliant(): void {
		$ics = $this->buildService(tz: 'Europe/Amsterdam')->generateIcs(
			appointment: [
				'appointmentId' => 'apt-001',
				'startTime' => '2026-05-22T12:30:00Z',
				'endTime' => '2026-05-22T13:00:00Z',
				'notes' => 'Bring the previous report.',
			],
			customer: ['userId' => 'jan', 'email' => 'jan@example.nl'],
			confirmUrl: 'https://example.nl/confirm/apt-001?token=xyz',
			context: ['serviceName' => 'Intake consultation', 'location' => 'Room A'],
		);

		self::assertStringContainsString(needle: "DTSTART;TZID=Europe/Amsterdam:20260522T143000\r\n", haystack: $ics);
		self::assertStringContainsString(needle: "DTEND;TZID=Europe/Amsterdam:20260522T150000\r\n", haystack: $ics);
		self::assertStringContainsString(needle: 'BEGIN:VTIMEZONE', haystack: $ics);
		self::assertStringContainsString(needle: 'BEGIN:DAYLIGHT', haystack: $ics);
		self::assertStringContainsString(needle: 'BEGIN:STANDARD', haystack: $ics);
		self::assertStringContainsString(needle: 'METHOD:REQUEST', haystack: $ics);
		self::assertStringContainsString(needle: 'SUMMARY:Intake consultation', haystack: $ics);
		self::assertStringContainsString(needle: 'LOCATION:Room A', haystack: $ics);
		self::assertStringContainsString(needle: 'DESCRIPTION:Bring the previous report.', haystack: $ics);
		self::assertStringContainsString(needle: 'ATTACH;FMTTYPE=text/calendar:', haystack: $ics);

	}//end testTheIcsOfAnAmsterdamAppointmentIsRfc5545Compliant()

	/**
	 * Special characters (comma, semicolon, newline) in text fields are
	 * escaped per RFC 5545 §3.3.11.
	 */
	public function testEscapesSpecialCharacters(): void {
		$ics = $this->buildService()->generateIcs(
			appointment: [
				'appointmentId' => 'apt-001',
				'startTime' => '2026-05-22T12:30:00Z',
				'endTime' => '2026-05-22T13:00:00Z',
				'notes' => "Please, bring;\nyour ID.",
			],
			customer: ['email' => 'jan@example.nl'],
			confirmUrl: 'https://example.nl/confirm/apt-001?token=xyz',
			context: ['serviceName' => 'Intake; consultation, plus'],
		);

		self::assertStringContainsString('SUMMARY:Intake\\; consultation\\, plus', $ics);
		self::assertStringContainsString('DESCRIPTION:Please\\, bring\\;\\nyour ID.', $ics);

	}//end testEscapesSpecialCharacters()

	/**
	 * Unparseable startTime / endTime returns an empty ICS — the caller
	 * decides whether to dispatch.
	 */
	public function testReturnsEmptyOnUnparseableTimes(): void {
		$ics = $this->buildService()->generateIcs(
			appointment: ['appointmentId' => 'apt-001', 'startTime' => 'not a date', 'endTime' => 'also not'],
			customer: ['email' => 'jan@example.nl'],
			confirmUrl: 'https://example.nl/confirm/apt-001?token=xyz',
		);
		self::assertSame('', $ics);

	}//end testReturnsEmptyOnUnparseableTimes()

	/**
	 * A fixed-offset zone has no transitions, so one STANDARD block carries its offset.
	 */
	public function testFixedOffsetZoneEmitsOneStandardBlock(): void {
		$ics = $this->buildService(tz: '+02:00')->generateIcs(
			appointment: [
				'appointmentId' => 'apt-off',
				'startTime' => '2026-05-22T12:30:00Z',
				'endTime' => '2026-05-22T13:00:00Z',
			],
			customer: ['id' => 'cust-1', 'userId' => 'jan', 'email' => 'jan@example.nl', 'name' => 'Jan'],
			confirmUrl: 'https://example.nl/confirm',
		);

		self::assertStringContainsString(
			"BEGIN:VTIMEZONE\r\nTZID:+02:00\r\nBEGIN:STANDARD\r\nTZNAME:+02:00\r\nDTSTART:19700101T000000\r\n"
			. "TZOFFSETFROM:+0200\r\nTZOFFSETTO:+0200\r\nEND:STANDARD\r\nEND:VTIMEZONE",
			$ics
		);
		self::assertStringContainsString('DTSTART;TZID=+02:00:20260522T143000', $ics);

	}//end testFixedOffsetZoneEmitsOneStandardBlock()

	/**
	 * Scenario: the VTIMEZONE of a summer Amsterdam appointment carries the DAYLIGHT and STANDARD rules with their offsets and transition dates.
	 *
	 * @return void
	 */
	public function testTheAmsterdamVtimezoneCarriesBothRulesWithOffsetsAndTransitions(): void {
		$ics = $this->buildService(tz: 'Europe/Amsterdam')->generateIcs(
			appointment: [
				'appointmentId' => 'apt-001',
				'startTime' => '2026-05-22T12:30:00Z',
				'endTime' => '2026-05-22T13:00:00Z',
			],
			customer: ['userId' => 'jan', 'email' => 'jan@example.nl'],
			confirmUrl: 'https://example.nl/confirm/apt-001?token=xyz',
		);

		self::assertStringContainsString(needle: "TZID:Europe/Amsterdam\r\n", haystack: $ics);
		self::assertStringContainsString(needle: "BEGIN:DAYLIGHT\r\nTZNAME:CEST\r\nDTSTART:20260329T020000\r\nTZOFFSETFROM:+0100\r\nTZOFFSETTO:+0200\r\n", haystack: $ics);
		self::assertStringContainsString(needle: "BEGIN:STANDARD\r\nTZNAME:CET\r\nDTSTART:20261025T030000\r\nTZOFFSETFROM:+0200\r\nTZOFFSETTO:+0100\r\n", haystack: $ics);
		self::assertStringContainsString(needle: "DTSTART;TZID=Europe/Amsterdam:20260522T143000\r\n", haystack: $ics);

	}//end testTheAmsterdamVtimezoneCarriesBothRulesWithOffsetsAndTransitions()
}//end class
