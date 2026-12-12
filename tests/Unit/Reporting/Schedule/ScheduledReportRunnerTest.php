<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * reporting-data-delivery REQ-RDD-002: a due schedule produces its report as
 * its owner, delivers it and moves on; a failed run records why and tells the
 * owner; a schedule never runs for an owner who cannot reach the
 * administration. The schedule as written back is validated against the real
 * ReportSchedule fragment, and the owner check runs through the real
 * AdministrationContextService over AdministrationMembership rows.
 *
 * @spec openspec/changes/archive/2026-11-24-reporting-data-delivery/specs/report-delivery/spec.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Reporting\Schedule;

use DateTimeImmutable;
use OCA\Shillinq\Reporting\ReportGenerationService;
use OCA\Shillinq\Reporting\Schedule\ReportRecipientPolicy;
use OCA\Shillinq\Reporting\Schedule\ReportScheduleCalendar;
use OCA\Shillinq\Reporting\Schedule\ScheduledReportDelivery;
use OCA\Shillinq\Reporting\Schedule\ScheduledReportRunner;
use OCA\Shillinq\Service\AdministrationContextService;
use OCA\Shillinq\Service\RegisterLocation;
use OCA\Shillinq\Tests\Unit\Service\Support\InMemoryObjectServiceStub;
use OCA\Shillinq\Tests\Unit\Service\Support\RegisterSchema;
use OCP\IAppConfig;
use OCP\IGroup;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;


class ScheduledReportRunnerTest extends TestCase {

	private InMemoryObjectServiceStub $store;

	/** @var array<int, array<string, mixed>> */
	private array $saved = [];

	private ReportGenerationService&MockObject $reports;

	private ScheduledReportDelivery&MockObject $delivery;

	/**
	 * The monthly budget schedule of the design's seed, due on 2026-10-05.
	 *
	 * @param string $owner The schedule's owner.
	 *
	 * @return array<string, mixed> The schedule row.
	 */
	private static function schedule(string $owner = 'controller-anna'): array {
		return [
			'id' => 'sched-1',
			'owner' => $owner,
			'administrationId' => 'adm-voorbeeld',
			'name' => 'Maandrapportage budget versus realisatie',
			'reportType' => 'budget-vs-actual',
			'format' => 'pdf',
			'frequency' => 'monthly',
			'runDay' => 5,
			'periodRule' => 'previous-period',
			'recipients' => ['group:controllers'],
			'folderPath' => '/Rapportages/Maand',
			'nextRunAt' => '2026-10-05T00:00:00+00:00',
			'status' => 'active',
		];

	}//end schedule()

	/**
	 * Build the runner over a store holding the schedule and the owner's membership.
	 *
	 * @param array<string, mixed> $schedule The schedule row.
	 *
	 * @return ScheduledReportRunner The runner.
	 */
	private function runner(array $schedule, bool $entities = true, ?object $scheduleRow = null): ScheduledReportRunner {
		$data = [
			'ReportSchedule' => [$schedule],
			'AdministrationMembership' => [
				['id' => 'm-1', 'userId' => 'controller-anna', 'administrationId' => 'adm-voorbeeld', 'role' => 'controller'],
			],
		];
		if ($scheduleRow === null) {
			$this->store = new InMemoryObjectServiceStub($data, $this->saved, $entities);
		} else {
			$this->store = new class ($data, $this->saved, $entities, $scheduleRow) extends InMemoryObjectServiceStub {
				private string $current = '';

				public function __construct(array $data, array &$saved, bool $entities, private object $row) {
					parent::__construct($data, $saved, $entities);
				}

				public function setSchema(string|int $schema): static {
					$this->current = (string)$schema;
					return parent::setSchema($schema);
				}

				public function findAll(array $config = [], bool $_rbac = true, bool $_multitenancy = true): array {
					if ($this->current === 'ReportSchedule') {
						return [$this->row];
					}

					return parent::findAll($config, $_rbac, $_multitenancy);
				}
			};
		}

		$settings = $this->createMock(RegisterLocation::class);
		$settings->method('getRegisterSlug')->willReturn('shillinq');
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($this->store);
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn('shillinq');
		$administrations = new AdministrationContextService(
			$container,
			$this->createMock(IUserSession::class),
			$appConfig,
			$this->createMock(LoggerInterface::class),
			$this->createMock(\OCP\IConfig::class)
		);

		$this->reports  = $this->createMock(ReportGenerationService::class);
		$this->delivery = $this->createMock(ScheduledReportDelivery::class);

		return new ScheduledReportRunner(
			$this->store,
			$settings,
			$this->reports,
			$this->delivery,
			new ReportScheduleCalendar(),
			$administrations,
			$this->createMock(LoggerInterface::class),
			new ReportRecipientPolicy($administrations, $this->controllersGroup())
		);

	}//end runner()

	/**
	 * A group manager holding `controllers`, whose one member is the owner.
	 *
	 * @return IGroupManager
	 */
	private function controllersGroup(): IGroupManager {
		$anna = $this->createMock(IUser::class);
		$anna->method('getUID')->willReturn('controller-anna');
		$group = $this->createMock(IGroup::class);
		$group->method('getGID')->willReturn('controllers');
		$group->method('getUsers')->willReturn([$anna]);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('get')->willReturnCallback(fn (string $gid): ?IGroup => $gid === 'controllers' ? $group : null);
		$groups->method('isInGroup')->willReturnCallback(fn (string $uid, string $gid): bool => $uid === 'controller-anna' && $gid === 'controllers');
		return $groups;

	}//end controllersGroup()

	/**
	 * A recipient without access to the administration is left out of the delivery.
	 *
	 * @return void
	 */
	public function testARecipientWithoutAccessIsLeftOut(): void {
		$schedule = self::schedule();
		$schedule['recipients'] = ['group:controllers', 'user:outsider'];
		$runner = $this->runner($schedule);
		$this->reports->method('generate')->willReturn(['id' => 'gen-1', 'fileId' => 42, 'status' => 'ready']);
		$this->delivery->expects(self::once())->method('file')
			->with('controller-anna', 42, '/Rapportages/Maand', ['group:controllers'])
			->willReturn(['fileId' => 77, 'path' => '/Rapportages/Maand/x.pdf']);
		$this->delivery->expects(self::once())->method('notifyReady')
			->with(['group:controllers'], self::anything(), '2026-09', 77)
			->willReturn(1);

		self::assertSame(['ran' => 1, 'failed' => 0], $runner->runDue(new DateTimeImmutable('2026-10-05T01:00:00Z')));

	}//end testARecipientWithoutAccessIsLeftOut()

	/**
	 * The schedule as it is stored now.
	 *
	 * @return array<string, mixed> The stored schedule.
	 */
	private function stored(): array {
		$found = $this->store->find(id: 'sched-1', options: new ObjectFindOptions(schema: 'ReportSchedule'));
		self::assertNotNull($found);
		$row = $found->getObject();
		unset($row['id'], $row['owner']);

		return $row;

	}//end stored()

	/**
	 * Scenario "The 5th of October": the September report is produced, filed and announced.
	 *
	 * @return void
	 */
	public function testTheFifthOfOctober(): void {
		$runner = $this->runner(self::schedule());
		$this->reports->expects(self::once())->method('generate')
			->with('budget-vs-actual', '2026-09', 'adm-voorbeeld', 'pdf', 'controller-anna')
			->willReturn(['id' => 'gen-1', 'fileId' => 42, 'status' => 'ready']);
		$this->delivery->expects(self::once())->method('file')
			->with('controller-anna', 42, '/Rapportages/Maand', ['group:controllers'])
			->willReturn(['fileId' => 77, 'path' => '/Rapportages/Maand/budget-vs-actual-2026-09.pdf']);
		$this->delivery->expects(self::once())->method('notifyReady')
			->with(['group:controllers'], self::anything(), '2026-09', 77)
			->willReturn(3);
		$this->delivery->expects(self::never())->method('notifyFailed');

		$counts = $runner->runDue(new DateTimeImmutable('2026-10-05T01:00:00Z'));

		self::assertSame(['ran' => 1, 'failed' => 0], $counts);
		$stored = $this->stored();
		self::assertSame('2026-11-05T00:00:00+00:00', $stored['nextRunAt']);
		self::assertSame('2026-09', $stored['lastPeriod']);
		self::assertSame('/Rapportages/Maand/budget-vs-actual-2026-09.pdf', $stored['lastFilePath']);
		self::assertSame('', $stored['lastError']);
		self::assertSame([], RegisterSchema::errors('ReportSchedule', $stored));

	}//end testTheFifthOfOctober()

	/**
	 * A schedule whose next run has not come does not run.
	 *
	 * @return void
	 */
	public function testAScheduleThatIsNotDueWaits(): void {
		$runner = $this->runner(self::schedule());
		$this->reports->expects(self::never())->method('generate');

		self::assertSame(['ran' => 0, 'failed' => 0], $runner->runDue(new DateTimeImmutable('2026-10-04T23:00:00Z')));

	}//end testAScheduleThatIsNotDueWaits()

	/**
	 * Scenario "A run fails": the reason is kept, the owner is told, the next run moves on.
	 *
	 * @return void
	 */
	public function testARunFails(): void {
		$runner = $this->runner(self::schedule());
		$this->reports->method('generate')->willReturn(
			['error' => 'docudesk-unavailable', 'message' => 'Docudesk is not installed.']
		);
		$this->delivery->expects(self::never())->method('file');
		$this->delivery->expects(self::once())->method('notifyFailed')
			->with('controller-anna', self::anything(), 'Docudesk is not installed.');

		self::assertSame(['ran' => 0, 'failed' => 1], $runner->runDue(new DateTimeImmutable('2026-10-05T01:00:00Z')));
		$stored = $this->stored();
		self::assertSame('Docudesk is not installed.', $stored['lastError']);
		self::assertSame('2026-11-05T00:00:00+00:00', $stored['nextRunAt']);
		self::assertSame([], RegisterSchema::errors('ReportSchedule', $stored));

	}//end testARunFails()

	/**
	 * A schedule owned by someone without access to the administration produces nothing.
	 *
	 * @return void
	 */
	public function testAnOwnerWithoutAccessProducesNothing(): void {
		$runner = $this->runner(self::schedule('outsider'));
		$this->reports->expects(self::never())->method('generate');
		$this->delivery->expects(self::once())->method('notifyFailed')
			->with('outsider', self::anything(), 'The schedule owner has no access to this administration.');

		self::assertSame(['ran' => 0, 'failed' => 1], $runner->runDue(new DateTimeImmutable('2026-10-05T01:00:00Z')));

	}//end testAnOwnerWithoutAccessProducesNothing()
	/**
	 * A report produced without a stored file is a failed run, and nothing is filed.
	 *
	 * @return void
	 */
	public function testAReportWithoutAStoredFileFails(): void {
		$runner = $this->runner(self::schedule());
		$this->reports->method('generate')->willReturn(['fileId' => null, 'path' => null]);
		$this->delivery->expects(self::never())->method('file');
		$this->delivery->expects(self::never())->method('notifyReady');
		$this->delivery->expects(self::once())->method('notifyFailed')
			->with('controller-anna', self::anything(), 'The report was produced but its file could not be stored.');

		self::assertSame(['ran' => 0, 'failed' => 1], $runner->runDue(new DateTimeImmutable('2026-10-05T01:00:00Z')));
		self::assertSame('The report was produced but its file could not be stored.', $this->stored()['lastError']);

	}//end testAReportWithoutAStoredFileFails()

	/**
	 * A generator that throws is a failed run carrying its message; the
	 * schedule still moves on to its next run.
	 *
	 * @return void
	 */
	public function testAGeneratorThatThrowsFailsTheRunWithItsMessage(): void {
		$runner = $this->runner(self::schedule());
		$this->reports->method('generate')->willThrowException(new \RuntimeException('Ledger is locked.'));
		$this->delivery->expects(self::once())->method('notifyFailed')
			->with('controller-anna', self::anything(), 'Ledger is locked.');

		self::assertSame(['ran' => 0, 'failed' => 1], $runner->runDue(new DateTimeImmutable('2026-10-05T01:00:00Z')));
		$stored = $this->stored();
		self::assertSame('Ledger is locked.', $stored['lastError']);
		self::assertSame('2026-11-05T00:00:00+00:00', $stored['nextRunAt']);
		self::assertArrayNotHasKey('lastFilePath', $stored);

	}//end testAGeneratorThatThrowsFailsTheRunWithItsMessage()

	/**
	 * Filing that fails is a failed run, and no recipient is told the report is ready.
	 *
	 * @return void
	 */
	public function testFilingThatFailsTellsNoRecipient(): void {
		$runner = $this->runner(self::schedule());
		$this->reports->method('generate')->willReturn(['fileId' => 42]);
		$this->delivery->method('file')->willThrowException(new \RuntimeException('The report folder path runs into a file: Rapportages'));
		$this->delivery->expects(self::never())->method('notifyReady');
		$this->delivery->expects(self::once())->method('notifyFailed')
			->with('controller-anna', self::anything(), 'The report folder path runs into a file: Rapportages');

		self::assertSame(['ran' => 0, 'failed' => 1], $runner->runDue(new DateTimeImmutable('2026-10-05T01:00:00Z')));

	}//end testFilingThatFailsTellsNoRecipient()
	/**
	 * A plain-array row names its owner under `@self`, and the run happens as that owner.
	 *
	 * @return void
	 */
	public function testAnArrayRowTakesItsOwnerFromSelf(): void {
		$schedule = self::schedule();
		unset($schedule['owner']);
		$schedule['@self'] = ['owner' => 'controller-anna'];
		$runner = $this->runner($schedule, false);
		$this->reports->expects(self::once())->method('generate')
			->with('budget-vs-actual', '2026-09', 'adm-voorbeeld', 'pdf', 'controller-anna')
			->willReturn(['id' => 'gen-1', 'fileId' => 42, 'status' => 'ready']);
		$this->delivery->method('file')->willReturn(['fileId' => 77, 'path' => '/x.pdf']);
		$this->delivery->method('notifyReady')->willReturn(1);

		self::assertSame(['ran' => 1, 'failed' => 0], $runner->runDue(new DateTimeImmutable('2026-10-05T01:00:00Z')));

	}//end testAnArrayRowTakesItsOwnerFromSelf()

	/**
	 * A plain-array row without `@self` has no owner, so it produces nothing.
	 *
	 * @return void
	 */
	public function testAnArrayRowWithoutSelfHasNoOwner(): void {
		$runner = $this->runner(self::schedule(), false);
		$this->reports->expects(self::never())->method('generate');
		$this->delivery->expects(self::once())->method('notifyFailed')
			->with('', self::anything(), 'The schedule owner has no access to this administration.');

		self::assertSame(['ran' => 0, 'failed' => 1], $runner->runDue(new DateTimeImmutable('2026-10-05T01:00:00Z')));

	}//end testAnArrayRowWithoutSelfHasNoOwner()

	/**
	 * A row whose owner accessor throws is treated as ownerless rather than aborting the pass.
	 *
	 * @return void
	 */
	public function testAnOwnerAccessorThatThrowsMeansNoOwner(): void {
		$schedule = self::schedule();
		unset($schedule['id'], $schedule['owner']);
		$row = new class ($schedule) {
			public function __construct(private array $payload) {
			}

			public function getObject(): array {
				return $this->payload;
			}

			public function jsonSerialize(): array {
				return ['id' => 'sched-1'] + $this->payload;
			}

			public function getOwner(): string {
				throw new \RuntimeException('no owner');
			}
		};
		$runner = $this->runner(self::schedule(), true, $row);
		$this->reports->expects(self::never())->method('generate');
		$this->delivery->expects(self::once())->method('notifyFailed')
			->with('', self::anything(), 'The schedule owner has no access to this administration.');

		self::assertSame(['ran' => 0, 'failed' => 1], $runner->runDue(new DateTimeImmutable('2026-10-05T01:00:00Z')));

	}//end testAnOwnerAccessorThatThrowsMeansNoOwner()
}//end class
