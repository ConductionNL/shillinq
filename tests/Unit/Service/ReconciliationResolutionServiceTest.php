<?php

/**
 * Unit tests for ReconciliationResolutionService.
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
 * @spec openspec/changes/bookkeeping-reconciliation-reports/specs/bookkeeping-reconciliation-reports/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\Shillinq\Service\AdministrationContextService;
use OCA\Shillinq\Service\ReconciliationResolutionService;
use OCP\IAppConfig;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectPatch;

/**
 * Behaviour holder behind the ObjectServiceInterface mock — a per-schema
 * find() / updateObject() map plus a recording of every update issued.
 *
 * It returns ObjectEntityInterface values, not arrays, because that is what
 * the real contract returns; the service normalises them through its own
 * toArray(). Before ADR-083 this fake was handed to the service through an
 * untyped `ContainerInterface::get()`, so nothing enforced the return shape
 * and the fake could answer with a plain array the real service never emits.
 *
 * @phpstan-type FindMap array<string, array<string, array<string,mixed>|\Throwable|null>>
 */
final class FakeObjectService {

	/**
	 * Map: schema => id => row or Throwable.
	 *
	 * @var array<string, array<string, array<string,mixed>|\Throwable|null>>
	 */
	private array $finds = [];

	/**
	 * Recorded updates.
	 *
	 * @var array<int, array{schema:string,id:string,payload:array<string,mixed>}>
	 */
	public array $updates = [];

	/**
	 * Current schema (mutated by setSchema()).
	 */
	private string $schema = '';

	/**
	 * @param array<string, array<string, array<string,mixed>|\Throwable|null>> $finds Find map.
	 */
	public function __construct(array $finds) {
		$this->finds = $finds;

	}//end __construct()

	public function setRegister(string $r): self {
		return $this;
	}//end setRegister()

	public function setSchema(string $s): self {
		$this->schema = $s;
		return $this;
	}//end setSchema()

	/**
	 * @return ObjectEntityInterface|null
	 */
	public function find(string $id): ?ObjectEntityInterface {
		$rec = $this->finds[$this->schema][$id] ?? null;
		if ($rec instanceof \Throwable) {
			throw $rec;
		}

		if (is_array($rec) === false) {
			return null;
		}

		return (new ObjectEntity())->setObject($rec);
	}//end find()

	/**
	 * @param array<string,mixed> $payload Update payload.
	 *
	 * @return ObjectEntityInterface
	 */
	public function updateObject(string $id, array $payload): ObjectEntityInterface {
		$this->updates[] = ['schema' => $this->schema, 'id' => $id, 'payload' => $payload];

		$existing = $this->finds[$this->schema][$id] ?? [];
		if (is_array($existing) === false) {
			$existing = [];
		}

		return (new ObjectEntity())->setObject(array_merge(['id' => $id], $existing, $payload));
	}//end updateObject()
}//end class

/**
 * Verifies REQ-REC-004 resolution lifecycle:
 * - parent lock guard (closed/cancelled rejected)
 * - 404 on missing parent or match
 * - IDOR guard (match must belong to parent)
 * - successful update + audit-log entry
 *
 * @spec openspec/changes/bookkeeping-reconciliation-reports/specs/bookkeeping-reconciliation-reports/spec.md (REQ-REC-004)
 */
final class ReconciliationResolutionServiceTest extends TestCase {

	/**
	 * Mock app config.
	 *
	 * @var IAppConfig&MockObject
	 */
	private IAppConfig&MockObject $appConfig;

	/**
	 * Mock logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * Set up shared mocks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->appConfig = $this->createMock(IAppConfig::class);
		$this->logger = $this->createMock(LoggerInterface::class);

		$this->appConfig->method('getValueString')->willReturn('shillinq');

	}//end setUp()

	/**
	 * Build the subject with an injected ObjectServiceInterface (ADR-083 rule 1)
	 * that delegates to the FakeObjectService behaviour holder.
	 *
	 * @param FakeObjectService $fake Stand-in behaviour for OR ObjectService.
	 *
	 * @return ReconciliationResolutionService
	 */
	private function svc(FakeObjectService $fake): ReconciliationResolutionService {
		$objectService = $this->createMock(ObjectServiceInterface::class);
		$objectService->method('setRegister')->willReturnSelf();
		$objectService->method('setSchema')->willReturnCallback(
			static function (string|int $schema) use ($fake, $objectService): ObjectServiceInterface {
				$fake->setSchema((string)$schema);
				return $objectService;
			}
		);
		$objectService->method('find')->willReturnCallback(
			static fn (int|string $id): ?ObjectEntityInterface => $fake->find((string)$id)
		);
		// patchObject merges; updateObject REPLACES the stored object wholesale
		// (ObjectServiceInterface::updateObject is PUT semantics), so a partial
		// payload sent to updateObject answers only what was sent.
		$objectService->method('patchObject')->willReturnCallback(
			static fn (ObjectPatch $patch): ObjectEntityInterface => $fake->updateObject(($patch->objectId), ($patch->data))
		);
		$objectService->method('updateObject')->willReturnCallback(
			static function (string $objectId, array $data) use ($fake): ObjectEntityInterface {
				$fake->updates[] = ['schema' => 'replace', 'id' => $objectId, 'payload' => $data];
				return (new ObjectEntity())->setObject(array_merge(['id' => $objectId], $data));
			}
		);

		$administrations = $this->createMock(AdministrationContextService::class);
		$administrations->method('canAccess')->willReturnCallback(static fn (string $administrationId): bool => $administrationId === 'adm-1');

		return new ReconciliationResolutionService($this->appConfig, $this->logger, $objectService, $administrations);
	}//end svc()

	/**
	 * Happy path: open recon + valid match → match updated with the
	 * resolution classification and an info log line is emitted.
	 *
	 * @return void
	 */
	public function testResolveMatchUpdatesAndLogs(): void {
		$fake = new FakeObjectService([
			'BankReconciliation' => [
				'recon-1' => ['reconciliationStatus' => 'open', 'administrationId' => 'adm-1'],
			],
			'ReconciliationMatch' => [
				'match-1' => ['reconId' => 'recon-1', 'resolutionStatus' => 'pending'],
			],
		]);

		$this->logger->expects(self::once())->method('info')
			->with(
				self::stringContains('REQ-REC-004 resolution applied'),
				self::callback(static function (array $ctx): bool {
					return $ctx['reconId'] === 'recon-1'
						&& $ctx['matchId'] === 'match-1'
						&& $ctx['resolutionStatus'] === 'matched'
						&& $ctx['actor'] === 'alice';
				})
			);

		$result = $this->svc($fake)->resolveMatch('recon-1', 'match-1', ['status' => 'matched', 'reason' => 'cleared on bank statement'], 'alice');

		self::assertSame('matched', $result['resolutionStatus']);
		self::assertSame('cleared on bank statement', $result['resolutionReason']);
		self::assertArrayHasKey('matchedAt', $result);
		self::assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/', $result['matchedAt']);

		// Exactly one update issued, against ReconciliationMatch.
		self::assertCount(1, $fake->updates);
		self::assertSame('ReconciliationMatch', $fake->updates[0]['schema']);
		self::assertSame('match-1', $fake->updates[0]['id']);
		self::assertSame('matched', $fake->updates[0]['payload']['resolutionStatus']);

	}//end testResolveMatchUpdatesAndLogs()

	/**
	 * Closed parent is rejected with DomainException (REQ-REC-003 lock).
	 *
	 * @return void
	 */
	public function testClosedParentReconciliationIsRejected(): void {
		$fake = new FakeObjectService([
			'BankReconciliation' => [
				'recon-closed' => ['reconciliationStatus' => 'closed', 'administrationId' => 'adm-1'],
			],
			'ReconciliationMatch' => [],
		]);

		$this->expectException(\DomainException::class);
		$this->expectExceptionMessage('closed');

		$this->svc($fake)->resolveMatch('recon-closed', 'm', ['status' => 'matched', 'reason' => 'r'], 'a');

	}//end testClosedParentReconciliationIsRejected()

	/**
	 * Cancelled parent is rejected with DomainException.
	 *
	 * @return void
	 */
	public function testCancelledParentReconciliationIsRejected(): void {
		$fake = new FakeObjectService([
			'BankReconciliation' => [
				'recon-cancelled' => ['reconciliationStatus' => 'cancelled', 'administrationId' => 'adm-1'],
			],
			'ReconciliationMatch' => [],
		]);

		$this->expectException(\DomainException::class);
		$this->expectExceptionMessage('cancelled');

		$this->svc($fake)->resolveMatch('recon-cancelled', 'm', ['status' => 'matched', 'reason' => 'r'], 'a');

	}//end testCancelledParentReconciliationIsRejected()

	/**
	 * Missing parent → OutOfBoundsException ("not found").
	 *
	 * @return void
	 */
	public function testMissingParentThrowsOutOfBounds(): void {
		$fake = new FakeObjectService([
			'BankReconciliation' => ['recon-1' => null],
			'ReconciliationMatch' => [],
		]);

		$this->expectException(\OutOfBoundsException::class);
		$this->expectExceptionMessage('reconciliation recon-1 not found');

		$this->svc($fake)->resolveMatch('recon-1', 'm', ['status' => 'matched', 'reason' => 'r'], 'a');

	}//end testMissingParentThrowsOutOfBounds()

	/**
	 * Missing match → OutOfBoundsException.
	 *
	 * @return void
	 */
	public function testMissingMatchThrowsOutOfBounds(): void {
		$fake = new FakeObjectService([
			'BankReconciliation' => ['recon-1' => ['reconciliationStatus' => 'open', 'administrationId' => 'adm-1']],
			'ReconciliationMatch' => ['match-missing' => null],
		]);

		$this->expectException(\OutOfBoundsException::class);
		$this->expectExceptionMessage('match match-missing not found');

		$this->svc($fake)->resolveMatch('recon-1', 'match-missing', ['status' => 'matched', 'reason' => 'r'], 'a');

	}//end testMissingMatchThrowsOutOfBounds()

	/**
	 * IDOR guard: match's reconId differs from URL recon id → reject.
	 *
	 * @return void
	 */
	public function testMatchBelongingToDifferentReconciliationIsRejected(): void {
		$fake = new FakeObjectService([
			'BankReconciliation' => [
				'recon-1' => ['reconciliationStatus' => 'open', 'administrationId' => 'adm-1'],
			],
			'ReconciliationMatch' => [
				'match-9' => ['reconId' => 'recon-99'],
			],
		]);

		$this->expectException(\OutOfBoundsException::class);
		$this->expectExceptionMessage('does not belong to reconciliation');

		$this->svc($fake)->resolveMatch('recon-1', 'match-9', ['status' => 'matched', 'reason' => 'r'], 'a');

	}//end testMatchBelongingToDifferentReconciliationIsRejected()

	/**
	 * F2-S4: a match without a reconciliation is refused, not re-parented to the caller's.
	 *
	 * @return void
	 */
	public function testMatchWithoutReconIdIsRefused(): void {
		$fake = new FakeObjectService([
			'BankReconciliation' => [
				'recon-1' => ['reconciliationStatus' => 'open', 'administrationId' => 'adm-1'],
			],
			'ReconciliationMatch' => [
				'match-orphan' => ['resolutionStatus' => 'pending'],
			],
		]);

		try {
			$this->svc($fake)->resolveMatch('recon-1', 'match-orphan', ['status' => 'timing', 'reason' => 'awaits clearing'], 'bob');
			self::fail('An orphan match must be refused.');
		} catch (\OutOfBoundsException $e) {
			self::assertStringContainsString('does not belong', $e->getMessage());
		}

		self::assertSame([], $fake->updates);

	}//end testMatchWithoutReconIdIsRefused()

	/**
	 * F2-S4: a reconciliation of another administration reads as not found.
	 *
	 * @return void
	 */
	public function testAnotherAdministrationsReconciliationIsNotFound(): void {
		$fake = new FakeObjectService([
			'BankReconciliation' => [
				'recon-2' => ['reconciliationStatus' => 'open', 'administrationId' => 'adm-2'],
			],
			'ReconciliationMatch' => [
				'match-2' => ['reconId' => 'recon-2'],
			],
		]);

		try {
			$this->svc($fake)->resolveMatch('recon-2', 'match-2', ['status' => 'timing', 'reason' => 'r'], 'bob');
			self::fail('Another administration must be refused.');
		} catch (\OutOfBoundsException $e) {
			self::assertSame('reconciliation recon-2 not found', $e->getMessage());
		}

		self::assertSame([], $fake->updates);

	}//end testAnotherAdministrationsReconciliationIsNotFound()

	/**
	 * F2-S4: the actor is stored on the match, not only logged.
	 *
	 * @return void
	 */
	public function testTheActorIsStoredOnTheMatch(): void {
		$fake = new FakeObjectService([
			'BankReconciliation' => ['recon-1' => ['reconciliationStatus' => 'open', 'administrationId' => 'adm-1']],
			'ReconciliationMatch' => ['match-1' => ['reconId' => 'recon-1']],
		]);

		$this->svc($fake)->resolveMatch('recon-1', 'match-1', ['status' => 'adjustment', 'reason' => 'Bank fee'], 'carla');

		self::assertSame('carla', $fake->updates[0]['payload']['resolvedBy']);

	}//end testTheActorIsStoredOnTheMatch()

	/**
	 * F2-S4: match ids alone resolve across reconciliations; orphans and other administrations fail.
	 *
	 * @return void
	 */
	public function testResolveMatchesReadsEachReconciliationOnTheServer(): void {
		$fake = new FakeObjectService([
			'BankReconciliation' => [
				'recon-1' => ['reconciliationStatus' => 'open', 'administrationId' => 'adm-1'],
				'recon-3' => ['reconciliationStatus' => 'open', 'administrationId' => 'adm-1'],
				'recon-2' => ['reconciliationStatus' => 'open', 'administrationId' => 'adm-2'],
			],
			'ReconciliationMatch' => [
				'a' => ['reconId' => 'recon-1'],
				'b' => ['reconId' => 'recon-3'],
				'orphan' => ['resolutionStatus' => 'pending'],
				'foreign' => ['reconId' => 'recon-2'],
			],
		]);

		$result = $this->svc($fake)->resolveMatches(['a', 'b', 'orphan', 'foreign'], 'timing', 'Betaling onderweg', 'bob');

		self::assertSame(2, $result['applied']);
		self::assertSame(['orphan', 'foreign'], array_keys($result['failed']));
		self::assertSame(['a', 'b'], array_column($fake->updates, 'id'));
		self::assertSame(['timing', 'timing'], array_column(array_column($fake->updates, 'payload'), 'resolutionStatus'));
		self::assertSame(['Betaling onderweg', 'Betaling onderweg'], array_column(array_column($fake->updates, 'payload'), 'resolutionReason'));

	}//end testResolveMatchesReadsEachReconciliationOnTheServer()

	/**
	 * A find() that throws is rethrown as OutOfBoundsException (chained).
	 *
	 * @return void
	 */
	public function testFindThrowableIsTranslatedToOutOfBounds(): void {
		$fake = new FakeObjectService([
			'BankReconciliation' => [
				'recon-1' => new \RuntimeException('OR down'),
			],
			'ReconciliationMatch' => [],
		]);

		$this->expectException(\OutOfBoundsException::class);
		$this->expectExceptionMessage('reconciliation recon-1 not found');

		$this->svc($fake)->resolveMatch('recon-1', 'm', ['status' => 'matched', 'reason' => 'r'], 'a');

	}//end testFindThrowableIsTranslatedToOutOfBounds()

	/**
	 * Classifying a match keeps its other fields: a partial payload goes
	 * through patchObject, never through updateObject's replace (REQ-BMM-004).
	 *
	 * @return void
	 */
	public function testResolveKeepsTheMatchFields(): void {
		$fake = new FakeObjectService([
			'BankReconciliation' => [
				'recon-1' => ['reconciliationStatus' => 'open', 'administrationId' => 'adm-1'],
			],
			'ReconciliationMatch' => [
				'match-1' => ['reconId' => 'recon-1', 'bankLineId' => 'L-7', 'matchedAmount' => 12.5],
			],
		]);

		$result = $this->svc($fake)->resolveMatch('recon-1', 'match-1', ['status' => 'timing', 'reason' => 'Betaling onderweg'], 'controller');

		self::assertSame('L-7', $result['bankLineId'] ?? null);
		self::assertSame(12.5, $result['matchedAmount'] ?? null);
		self::assertSame('timing', $result['resolutionStatus']);

	}//end testResolveKeepsTheMatchFields()
	/**
	 * A match lookup that throws is reported as a missing match, keeping the cause,
	 * both for a single resolution and in a batch.
	 *
	 * @return void
	 */
	public function testAThrowingMatchLookupIsReportedAsMissing(): void {
		$cause = new \RuntimeException('OR down');
		$fake = new FakeObjectService([
			'BankReconciliation' => [
				'recon-1' => ['reconciliationStatus' => 'open', 'administrationId' => 'adm-1'],
			],
			'ReconciliationMatch' => ['boom' => $cause],
		]);
		$service = $this->svc($fake);

		try {
			$service->resolveMatch('recon-1', 'boom', ['status' => 'matched', 'reason' => 'r'], 'a');
			self::fail('resolved a match that could not be read');
		} catch (\OutOfBoundsException $e) {
			self::assertSame('match boom not found', $e->getMessage());
			self::assertSame($cause, $e->getPrevious());
		}

		$result = $service->resolveMatches(['boom'], 'matched', 'r', 'a');
		self::assertSame(0, $result['applied']);
		self::assertSame('match boom not found', $result['failed']['boom']->getMessage());
		self::assertSame($cause, $result['failed']['boom']->getPrevious());
		self::assertSame([], $fake->updates);

	}//end testAThrowingMatchLookupIsReportedAsMissing()

	/**
	 * An entity whose payload does not serialise to an array counts as missing.
	 *
	 * @return void
	 */
	public function testAnUnreadableEntityCountsAsMissing(): void {
		$entity = $this->createMock(ObjectEntityInterface::class);
		$entity->method('jsonSerialize')->willReturn(null);
		$objectService = $this->createMock(ObjectServiceInterface::class);
		$objectService->method('setRegister')->willReturnSelf();
		$objectService->method('setSchema')->willReturnSelf();
		$objectService->method('find')->willReturn($entity);
		$objectService->expects(self::never())->method('patchObject');
		$service = new ReconciliationResolutionService($this->appConfig, $this->logger, $objectService, $this->createMock(AdministrationContextService::class));

		$this->expectException(\OutOfBoundsException::class);
		$this->expectExceptionMessage('reconciliation recon-1 not found');
		$service->resolveMatch('recon-1', 'match-1', ['status' => 'matched', 'reason' => 'r'], 'a');

	}//end testAnUnreadableEntityCountsAsMissing()
}//end class
