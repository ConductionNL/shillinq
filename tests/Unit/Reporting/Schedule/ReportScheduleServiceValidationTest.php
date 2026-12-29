<?php

/**
 * ReportScheduleServiceValidationTest — a new schedule's fields are refused when out of range.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Reporting\Schedule
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Reporting\Schedule;

use DateTimeImmutable;
use InvalidArgumentException;
use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Shillinq\Kernel\Contracts\RegisterLocationInterface;
use OCA\Shillinq\Reporting\ReportCatalogue;
use OCA\Shillinq\Reporting\Schedule\ReportRecipientPolicy;
use OCA\Shillinq\Reporting\Schedule\ReportScheduleCalendar;
use OCA\Shillinq\Reporting\Schedule\ReportScheduleService;
use OCA\Shillinq\Service\AdministrationContextService;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Covers the field checks of OCA\Shillinq\Reporting\Schedule\ReportScheduleService::create().
 */
#[CoversClass(ReportScheduleService::class)]
#[UsesClass(ReportCatalogue::class)]
#[UsesClass(\OCA\Shillinq\Kernel\Exception\ReportScheduleRefusedException::class)]
final class ReportScheduleServiceValidationTest extends TestCase {

	/**
	 * Refused inputs and the refusal each one gets.
	 *
	 * @return array<string,array{0:array<string,mixed>,1:string}>
	 */
	public static function refusedInputs(): array {
		return [
			'format the report lacks' => [['format' => 'csv'], 'This report is not available in that format'],
			'unknown frequency'       => [['frequency' => 'daily'], 'Choose weekly, monthly or quarterly'],
			'run day 0'               => [['runDay' => 0], 'The run day is out of range'],
			'run day 8 when weekly'   => [['frequency' => 'weekly', 'runDay' => 8], 'The run day is out of range'],
			'run day 29 when monthly' => [['runDay' => 29], 'The run day is out of range'],
			'unknown period rule'     => [['periodRule' => 'last-week'], 'Choose the previous period or the year to date'],
			'refused recipient'       => [['recipients' => ['eve']], 'These recipients cannot receive this report: %s'],
			'folder climbing up'      => [['folderPath' => '/a/../b'], 'Choose a folder'],
		];
	}//end refusedInputs()

	/**
	 * Each out-of-range field is refused with its own message.
	 *
	 * @param array<string,mixed> $override The field that is wrong.
	 * @param string              $message  The expected refusal.
	 *
	 * @return void
	 */
	#[DataProvider('refusedInputs')]
	public function testAnOutOfRangeFieldIsRefused(array $override, string $message): void {
		$this->expectException(exception: InvalidArgumentException::class);
		$this->expectExceptionMessage(message: $message);

		$this->service()->create(
			ownerId: 'alice',
			input: array_merge($this->validInput(), $override),
			now: new DateTimeImmutable('2026-12-22T10:00:00Z')
		);
	}//end testAnOutOfRangeFieldIsRefused()

	/**
	 * Run day 7 is the last day a weekly schedule takes.
	 *
	 * @return void
	 */
	public function testRunDaySevenIsAcceptedWhenWeekly(): void {
		$saved = $this->createMock(originalClassName: ObjectEntityInterface::class);
		$saved->method('getObject')->willReturn(['id' => 's-1']);
		$objectService = $this->createMock(originalClassName: ObjectServiceInterface::class);
		$objectService->expects($this->once())->method('saveObject')->willReturn($saved);

		$result = $this->service(objectService: $objectService)->create(
			ownerId: 'alice',
			input: array_merge($this->validInput(), ['frequency' => 'weekly', 'runDay' => 7]),
			now: new DateTimeImmutable('2026-12-22T10:00:00Z')
		);

		self::assertSame(expected: ['id' => 's-1'], actual: $result);
	}//end testRunDaySevenIsAcceptedWhenWeekly()

	/**
	 * A valid create input for the VAT return.
	 *
	 * @return array<string,mixed>
	 */
	private function validInput(): array {
		return [
			'administrationId' => 'adm-1',
			'reportType'       => 'vat-return',
			'format'           => 'pdf',
			'frequency'        => 'monthly',
			'runDay'           => 5,
			'periodRule'       => 'previous-period',
			'recipients'       => ['bob'],
			'folderPath'       => '/Shillinq/Reports',
		];
	}//end validInput()

	/**
	 * The service with an accessible administration and only 'eve' refused as recipient.
	 *
	 * @param ObjectServiceInterface|null $objectService The object service, a plain mock when null.
	 *
	 * @return ReportScheduleService
	 */
	private function service(?ObjectServiceInterface $objectService=null): ReportScheduleService {
		$administrations = $this->createMock(originalClassName: AdministrationContextService::class);
		$administrations->method('canUserAccess')->willReturn(true);
		$recipients = $this->createMock(originalClassName: ReportRecipientPolicy::class);
		$recipients->method('refused')->willReturnCallback(
			static fn (string $ownerId, string $administrationId, array $recipients): array => array_values(
				array_intersect($recipients, ['eve'])
			)
		);
		$calendar = $this->createMock(originalClassName: ReportScheduleCalendar::class);
		$calendar->method('nextRunAfter')->willReturn(new DateTimeImmutable('2027-01-05T00:00:00Z'));
		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnArgument(0);

		return new ReportScheduleService(
			objectService: $objectService ?? $this->createMock(originalClassName: ObjectServiceInterface::class),
			settings: $this->createMock(originalClassName: RegisterLocationInterface::class),
			administrations: $administrations,
			recipients: $recipients,
			calendar: $calendar,
			l10n: $l10n,
		);
	}//end service()
}//end class
