<?php

/**
 * Unit tests for ComplianceExportService's read of the OpenRegister audit trail.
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
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use JsonSerializable;
use OCA\OpenRegister\Db\AuditTrail\RegisterAuditEvent;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\ListQuery;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\Shillinq\Service\ComplianceExportService;
use OCP\IAppConfig;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The export reads the register's hash-chained audit trail through the typed
 * OpenRegister mappers and keeps only the entries inside the requested window.
 */
final class ComplianceExportServiceTest extends TestCase {

	/**
	 * The export lists the audit-trail entries of the app's register inside
	 * [from, to], with before/after split from the stored changes and PII removed.
	 *
	 * @return void
	 */
	public function testExportReadsTheRegisterAuditTrailInsideTheWindow(): void {
		$registerMapper = $this->createMock(RegisterMapper::class);
		$register = new Register();
		$register->setId(7);
		$registerMapper->expects(self::once())->method('find')->with('shillinq')->willReturn($register);

		$auditTrailMapper = $this->createMock(AuditTrailMapper::class);
		$auditTrailMapper->expects(self::once())->method('findEvery')->with(
			self::callback(static fn (ListQuery $query): bool => $query->filters === ['register' => 7])
		)->willReturn(
			[
				$this->entry(created: '2025-12-31T23:00:00+00:00', objectUuid: 'before-window'),
				$this->entry(created: '2026-02-10T10:00:00+00:00', objectUuid: 'inv-1'),
				$this->entry(created: '2026-04-01T00:00:00+00:00', objectUuid: 'after-window'),
			]
		);

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnMap(
			[
				[RegisterMapper::class, $registerMapper],
				[AuditTrailMapper::class, $auditTrailMapper],
			]
		);

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn('shillinq');

		$service = new ComplianceExportService(
			container: $container,
			appConfig: $appConfig,
			userSession: $this->createMock(IUserSession::class),
			logger: $this->createMock(LoggerInterface::class),
		);

		$envelope = $service->generateExport(from: '2026-01-01', to: '2026-03-31', options: ['format' => 'json']);

		self::assertSame(1, $envelope['eventCount']);
		$row = $envelope['rows'][0];
		self::assertSame('inv-1', $row['objectId']);
		self::assertSame('update', $row['action']);
		self::assertSame('alice', $row['actor']);
		self::assertSame(['amount'], $row['fields_changed']);
		self::assertSame(['amount' => 100], $row['beforeValue']);
		self::assertSame(['amount' => 120], $row['afterValue']);

	}//end testExportReadsTheRegisterAuditTrailInsideTheWindow()

	/**
	 * An unknown scope or format is refused before the audit trail is read.
	 *
	 * @return void
	 */
	public function testAnUnknownScopeOrFormatIsRefused(): void {
		$service = $this->service(entries: [], uid: 'alice', expectRead: false);

		try {
			$service->generateExport(from: '2026-01-01', to: '2026-03-31', options: ['scope' => 'everyone']);
			self::fail('An unknown scope was accepted.');
		} catch (RuntimeException $e) {
			self::assertSame('Invalid scope (must be all or subject)', $e->getMessage());
		}

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Invalid format (must be csv or json)');
		$service->generateExport(from: '2026-01-01', to: '2026-03-31', options: ['format' => 'xml']);

	}//end testAnUnknownScopeOrFormatIsRefused()

	/**
	 * A subject export without an actor keeps the session user's own events,
	 * matched on user or else actor, and names that user as filter and author.
	 *
	 * @return void
	 */
	public function testASubjectExportDefaultsToTheSessionUser(): void {
		$service = $this->service(
			entries: [
				$this->entry(created: '2026-02-10T10:00:00+00:00', objectUuid: 'inv-1', user: 'alice'),
				$this->entry(created: '2026-02-11T10:00:00+00:00', objectUuid: 'inv-2', user: 'bob'),
				$this->entry(created: '2026-02-12T10:00:00+00:00', objectUuid: 'inv-3', user: null, actor: 'alice'),
			],
			uid: 'alice',
		);

		$envelope = $service->generateExport(from: '2026-01-01', to: '2026-03-31', options: ['scope' => 'subject']);

		self::assertSame('subject', $envelope['scope']);
		self::assertSame('csv', $envelope['format']);
		self::assertSame('alice', $envelope['actorFilter']);
		self::assertSame('alice', $envelope['generatedBy']);
		self::assertSame(2, $envelope['eventCount']);
		self::assertSame(['inv-1', 'inv-3'], array_column($envelope['rows'], 'objectId'));
		self::assertSame(
			['timestamp', 'objectType', 'objectId', 'action', 'actor', 'fields_changed', 'beforeValue', 'afterValue'],
			$envelope['headers']
		);

	}//end testASubjectExportDefaultsToTheSessionUser()

	/**
	 * An explicit actor narrows a subject export; an all export ignores the actor;
	 * without a session the author is system.
	 *
	 * @return void
	 */
	public function testAnExplicitActorOnlyNarrowsASubjectExport(): void {
		$entries = [
			$this->entry(created: '2026-02-10T10:00:00+00:00', objectUuid: 'inv-1', user: 'alice'),
			$this->entry(created: '2026-02-11T10:00:00+00:00', objectUuid: 'inv-2', user: 'bob'),
		];

		$subject = $this->service(entries: $entries, uid: null)
			->generateExport(from: '2026-01-01', to: '2026-03-31', options: ['scope' => 'subject', 'actorFilter' => 'bob']);
		self::assertSame(['inv-2'], array_column($subject['rows'], 'objectId'));
		self::assertSame('bob', $subject['actorFilter']);
		self::assertSame('system', $subject['generatedBy']);

		$all = $this->service(entries: $entries, uid: null)
			->generateExport(from: '2026-01-01', to: '2026-03-31', options: ['scope' => 'all', 'actorFilter' => 'bob']);
		self::assertSame(['inv-1', 'inv-2'], array_column($all['rows'], 'objectId'));
		self::assertSame('bob', $all['actorFilter']);

		$none = $this->service(entries: $entries, uid: null)
			->generateExport(from: '2026-01-01', to: '2026-03-31');
		self::assertNull($none['actorFilter']);
		self::assertSame(2, $none['eventCount']);

	}//end testAnExplicitActorOnlyNarrowsASubjectExport()

	/**
	 * The service over a register 7 audit trail holding the given entries.
	 *
	 * @param list<JsonSerializable> $entries    The audit-trail entries.
	 * @param string|null            $uid        The session user, or null for none.
	 * @param bool                   $expectRead Whether the audit trail may be read.
	 *
	 * @return ComplianceExportService
	 */
	private function service(array $entries, ?string $uid, bool $expectRead = true): ComplianceExportService {
		$register = new Register();
		$register->setId(7);
		$registerMapper = $this->createMock(RegisterMapper::class);
		$registerMapper->method('find')->willReturn($register);

		$auditTrailMapper = $this->createMock(AuditTrailMapper::class);
		$auditTrailMapper->expects($expectRead === true ? self::atLeastOnce() : self::never())
			->method('findEvery')->willReturn($entries);

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnMap(
			[
				[RegisterMapper::class, $registerMapper],
				[AuditTrailMapper::class, $auditTrailMapper],
			]
		);

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn('shillinq');

		$userSession = $this->createMock(IUserSession::class);
		$user = null;
		if ($uid !== null) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($uid);
		}

		$userSession->method('getUser')->willReturn($user);

		return new ComplianceExportService(
			container: $container,
			appConfig: $appConfig,
			userSession: $userSession,
			logger: $this->createMock(LoggerInterface::class),
		);

	}//end service()

	/**
	 * One serialisable audit-trail entry as OpenRegister returns it.
	 *
	 * @param string $created    ISO creation instant.
	 * @param string $objectUuid The object the entry is about.
	 * @param string|null $user  The user field, or null to leave it out.
	 * @param string|null $actor The actor field, or null to leave it out.
	 *
	 * @return JsonSerializable
	 */
	private function entry(string $created, string $objectUuid, ?string $user = 'alice', ?string $actor = null): JsonSerializable {
		return new class($created, $objectUuid, $user, $actor) implements JsonSerializable {
			/**
			 * Constructor.
			 *
			 * @param string $created    ISO creation instant.
			 * @param string $objectUuid The object uuid.
			 * @param string|null $user  The user field.
			 * @param string|null $actor The actor field.
			 */
			public function __construct(
				private readonly string $created,
				private readonly string $objectUuid,
				private readonly ?string $user,
				private readonly ?string $actor,
			) {
			}//end __construct()

			/**
			 * The entry's serialised form.
			 *
			 * @return array<string, mixed>
			 */
			public function jsonSerialize(): array {
				return array_filter(
					[
						'user' => $this->user,
						'actor' => $this->actor,
					],
					static fn (?string $value): bool => $value !== null
				) + [
					'id' => 1,
					'objectUuid' => $this->objectUuid,
					'schema' => 3,
					'register' => 7,
					'action' => 'update',
					'created' => $this->created,
					'changed' => [
						'amount' => ['old' => 100, 'new' => 120],
						'email' => ['old' => 'a@example.org', 'new' => 'b@example.org'],
					],
				];
			}//end jsonSerialize()
		};

	}//end entry()

	/**
	 * An export request is recorded on the register's hash-chained trail as a
	 * register event naming the caller, the scope and the format
	 * (REQ-RAP-005 scenario 3).
	 *
	 * @return void
	 */
	public function testAnExportRequestIsRecordedAsARegisterEvent(): void {
		$registerMapper = $this->createMock(originalClassName: RegisterMapper::class);
		$register = new Register();
		$register->setId(7);
		$registerMapper->expects(self::once())->method('find')->with('shillinq')->willReturn($register);

		$recorded = null;
		$auditTrailMapper = $this->createMock(originalClassName: AuditTrailMapper::class);
		$auditTrailMapper->expects(self::once())->method('recordRegisterEvent')->willReturnCallback(
			static function (RegisterAuditEvent $event) use (&$recorded): object {
				$recorded = $event;
				return new \stdClass();
			}
		);

		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willReturnMap(
			[
				[RegisterMapper::class, $registerMapper],
				[AuditTrailMapper::class, $auditTrailMapper],
			]
		);

		$appConfig = $this->createMock(originalClassName: IAppConfig::class);
		$appConfig->method('getValueString')->willReturn('shillinq');

		$service = new ComplianceExportService(
			container: $container,
			appConfig: $appConfig,
			userSession: $this->createMock(originalClassName: IUserSession::class),
			logger: $this->createMock(originalClassName: LoggerInterface::class),
		);

		$service->recordExportRequest(scope: 'all', format: 'csv', uid: 'auditor-alice');

		self::assertInstanceOf(expected: RegisterAuditEvent::class, actual: $recorded);
		self::assertSame(expected: 7, actual: $recorded->register);
		self::assertSame(expected: 'compliance.export_requested', actual: $recorded->action);
		self::assertSame(expected: ['scope' => 'all', 'format' => 'csv'], actual: $recorded->details);
		self::assertSame(expected: 'auditor-alice', actual: $recorded->actor->id);

	}//end testAnExportRequestIsRecordedAsARegisterEvent()

	/**
	 * The CSV rendering writes the headers, then one line per row, with
	 * array values JSON-encoded and absent values empty.
	 *
	 * @return void
	 */
	public function testRenderCsvEncodesArraysAndBlanksMissingValues(): void {
		$service = $this->service(entries: [], uid: 'alice', expectRead: false);

		$csv = $service->renderCsv(
			envelope: [
				'headers' => ['action', 'fields_changed', 'actor'],
				'rows' => [
					['action' => 'update', 'fields_changed' => ['amount', 'naam/é']],
				],
			]
		);

		self::assertSame("action,fields_changed,actor\nupdate,\"[\"\"amount\"\",\"\"naam/é\"\"]\",\n", $csv);

	}//end testRenderCsvEncodesArraysAndBlanksMissingValues()

	/**
	 * When OpenRegister cannot be reached the export is empty and the reason logged.
	 *
	 * @return void
	 */
	public function testAnUnreachableAuditTrailYieldsAnEmptyExport(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willThrowException(new RuntimeException('OpenRegister missing'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::once())->method('error')->with(
			'ComplianceExportService: failed to query OR audit-trail',
			['exception' => 'OpenRegister missing']
		);
		$service = new ComplianceExportService(
			container: $container,
			appConfig: $this->createMock(IAppConfig::class),
			userSession: $this->createMock(IUserSession::class),
			logger: $logger,
		);

		$envelope = $service->generateExport(from: '2026-01-01', to: '2026-03-31');

		self::assertSame(0, $envelope['eventCount']);
		self::assertSame([], $envelope['rows']);
		self::assertSame('system', $envelope['generatedBy']);

	}//end testAnUnreachableAuditTrailYieldsAnEmptyExport()

	/**
	 * A stored change without a new value is left out of before/after.
	 *
	 * @return void
	 */
	public function testAChangeWithoutANewValueIsSkipped(): void {
		$entry = new class implements JsonSerializable {
			/**
			 * The entry's serialised form.
			 *
			 * @return array<string, mixed>
			 */
			public function jsonSerialize(): array {
				return [
					'object' => 'obj-9',
					'action' => 'update',
					'created' => '2026-02-10T10:00:00+00:00',
					'changed' => [
						'status' => ['old' => 'draft'],
						'note' => 'scalar',
						'total' => ['old' => 1, 'new' => 2],
					],
				];
			}//end jsonSerialize()
		};
		$service = $this->service(entries: [$entry], uid: 'alice');

		$row = $service->generateExport(from: '2026-01-01', to: '2026-03-31', options: ['format' => 'json'])['rows'][0];

		self::assertSame('obj-9', $row['objectId']);
		self::assertSame(['total' => 1], $row['beforeValue']);
		self::assertSame(['total' => 2], $row['afterValue']);
		self::assertSame(['total'], $row['fields_changed']);

	}//end testAChangeWithoutANewValueIsSkipped()

	/**
	 * A missing, malformed or inverted window is refused.
	 *
	 * @return void
	 */
	public function testAnInvalidWindowIsRefused(): void {
		$service = $this->service(entries: [], uid: 'alice', expectRead: false);
		$cases = [
			['', '2026-03-31', 'from and to are required (YYYY-MM-DD)'],
			['2026-01-01', '', 'from and to are required (YYYY-MM-DD)'],
			['2026-1-1', '2026-03-31', 'from and to MUST be ISO dates (YYYY-MM-DD)'],
			['2026-01-01', '31-03-2026', 'from and to MUST be ISO dates (YYYY-MM-DD)'],
			['2026-04-01', '2026-03-31', 'from MUST be <= to'],
		];

		foreach ($cases as [$from, $to, $message]) {
			try {
				$service->generateExport(from: $from, to: $to);
				self::fail('Accepted ' . $from . '..' . $to);
			} catch (RuntimeException $e) {
				self::assertSame($message, $e->getMessage());
			}
		}

	}//end testAnInvalidWindowIsRefused()

}//end class
