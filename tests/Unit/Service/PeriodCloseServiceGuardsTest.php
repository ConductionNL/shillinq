<?php

/**
 * Unit tests for PeriodCloseService guards, lookups and row normalisation.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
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
 * @spec openspec/changes/archive/2026-06-14-bookkeeping-period-close/tasks.md#task-7
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Shillinq\Kernel\Exception\PeriodCloseException;
use OCA\Shillinq\Service\PeriodCloseService;
use OCA\Shillinq\Service\SuspenseAgeingService;
use OCA\Shillinq\Tests\Unit\Service\Support\ObjectEntityStub;
use OCP\IAppConfig;
use OCP\IGroupManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Fail-closed suspense check, checklist edge cases, record-id fallback and row shapes.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
#[CoversClass(\OCA\Shillinq\Service\PeriodCloseService::class)]
#[UsesClass(\OCA\Shillinq\Kernel\Exception\PeriodCloseException::class)]
#[UsesClass(\OCA\Shillinq\Util\ObjectIdentifier::class)]
#[UsesClass(\OCA\Shillinq\Support\RegisterSlug::class)]
final class PeriodCloseServiceGuardsTest extends TestCase {

	/**
	 * Object service double.
	 *
	 * @var ObjectServiceInterface&MockObject
	 */
	private ObjectServiceInterface&MockObject $objectService;

	/**
	 * Suspense ageing double.
	 *
	 * @var SuspenseAgeingService&MockObject
	 */
	private SuspenseAgeingService&MockObject $suspense;

	/**
	 * Logger double.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * Group manager double.
	 *
	 * @var IGroupManager&MockObject
	 */
	private IGroupManager&MockObject $groups;

	/**
	 * Set up fixtures.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->objectService = $this->createMock(ObjectServiceInterface::class);
		$this->objectService->method('setRegister')->willReturnSelf();
		$this->objectService->method('setSchema')->willReturnSelf();
		$this->suspense = $this->createMock(SuspenseAgeingService::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->groups = $this->createMock(IGroupManager::class);
		$this->groups->method('isAdmin')->willReturn(true);

	}//end setUp()

	/**
	 * Build the service.
	 *
	 * @return PeriodCloseService
	 */
	private function service(): PeriodCloseService {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn('shillinq');

		return new PeriodCloseService(
			appConfig: $appConfig,
			groupManager: $this->groups,
			suspenseAgeing: $this->suspense,
			logger: $this->logger,
			objectService: $this->objectService,
		);

	}//end service()

	/**
	 * An unreadable suspense worklist blocks the close (fail-closed) and logs.
	 *
	 * @return void
	 */
	public function testUnverifiableSuspenseWorklistBlocksClose(): void {
		$this->objectService->method('findAll')->willReturn([['periodId' => '2026-12', 'state' => 'closing', 'administrationId' => 'adm-1']]);
		$this->suspense->method('hasUnresolvedItems')->willThrowException(new RuntimeException('bank feed down'));
		$this->logger->expects($this->once())->method('error')->with(
			'PeriodCloseService: suspense worklist could not be verified — blocking close (fail-closed)',
			['administrationId' => 'adm-1', 'exception' => 'bank feed down']
		);
		$this->objectService->expects($this->never())->method('saveObject');

		try {
			$this->service()->closePeriod('2026-12', 'adm-1', 'boss');
			self::fail('Expected a PeriodCloseException');
		} catch (PeriodCloseException $e) {
			self::assertStringContainsString('could not be verified (fail-closed)', $e->getMessage());
			self::assertSame(PeriodCloseService::ERR_VALIDATION, $e->getStatus());
		}

	}//end testUnverifiableSuspenseWorklistBlocksClose()

	/**
	 * A malformed reopen history is replaced by a fresh one-entry history.
	 *
	 * @return void
	 */
	public function testReopenWithMalformedHistoryStartsAFreshHistory(): void {
		$this->objectService->method('findAll')->willReturn([['periodId' => '2026-12', 'state' => 'closed', 'reopenedHistory' => 'corrupt']]);

		$record = $this->service()->reopenPeriod('2026-12', 'adm-1', 'Late invoice', 'boss');

		self::assertSame('open', $record['state']);
		self::assertCount(1, $record['reopenedHistory']);
		self::assertSame('Late invoice', $record['reopenedHistory'][0]['closeReason']);
		self::assertSame('boss', $record['reopenedHistory'][0]['reopenedBy']);

	}//end testReopenWithMalformedHistoryStartsAFreshHistory()

	/**
	 * Only AP/AR array items count towards the mandatory checklist.
	 *
	 * @return void
	 */
	public function testMandatoryChecklistEdgeCases(): void {
		$service = $this->service();

		self::assertTrue($service->mandatoryChecklistResolved(['taskChecklistItems' => 'n/a']));
		self::assertTrue($service->mandatoryChecklistResolved(['taskChecklistItems' => ['loose', ['category' => 'gl', 'resolved' => false]]]));
		self::assertFalse($service->mandatoryChecklistResolved(['taskChecklistItems' => ['loose', ['category' => 'ap', 'resolved' => false]]]));

	}//end testMandatoryChecklistEdgeCases()

	/**
	 * An anonymous user never holds a role, and the group manager is not asked.
	 *
	 * @return void
	 */
	public function testEmptyUserHasNoRole(): void {
		$this->groups->expects($this->never())->method('isAdmin');

		self::assertFalse($this->service()->hasRole('', 'period-closer'));

	}//end testEmptyUserHasNoRole()

	/**
	 * A record id lookup returns the record of the caller's administration
	 * and masks another administration's record as absent.
	 *
	 * @return void
	 */
	public function testRecordIdFallbackIsScopedToTheAdministration(): void {
		$this->objectService->method('findAll')->willReturn([]);
		$this->objectService->method('find')->willReturn(
			new ObjectEntityStub(payload: ['id' => 'uuid-1', 'periodId' => '2026-12', 'administrationId' => 'adm-1'])
		);
		$service = $this->service();

		self::assertSame('2026-12', $service->getPeriodForClose('uuid-1', 'adm-1')['periodId']);
		self::assertSame('2026-12', $service->getPeriodForClose('uuid-1', '')['periodId']);
		self::assertNull($service->getPeriodForClose('uuid-1', 'adm-2'));

	}//end testRecordIdFallbackIsScopedToTheAdministration()

	/**
	 * Rows exposing only getObject() are read through it; unreadable rows become empty.
	 *
	 * @return void
	 */
	public function testRowNormalisationShapes(): void {
		$legacy = new class {
			/**
			 * Legacy payload.
			 *
			 * @return array<string,mixed>
			 */
			public function getObject(): array {
				return ['periodId' => '2026-11', 'state' => 'open'];
			}//end getObject()
		};
		$opaque = new class {
			/**
			 * Non-array payload.
			 *
			 * @return string
			 */
			public function jsonSerialize(): string {
				return 'x';
			}//end jsonSerialize()
		};
		$this->objectService->method('findAll')->willReturnOnConsecutiveCalls([$legacy], [$opaque]);
		$service = $this->service();

		self::assertSame(['periodId' => '2026-11', 'state' => 'open'], $service->getPeriodForClose('2026-11', 'adm-1'));
		self::assertSame([], $service->getPeriodForClose('2026-10', 'adm-1'));

	}//end testRowNormalisationShapes()
}//end class
