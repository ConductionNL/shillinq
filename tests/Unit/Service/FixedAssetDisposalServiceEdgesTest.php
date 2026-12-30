<?php

/**
 * Unit tests for FixedAssetDisposalService's edges: an unbalanced or empty
 * journal, missing dates and schedules, and OpenRegister failures.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/revive-gl-tax-capabilities/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectSaveOptions as PublishedObjectSaveOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Shillinq\Service\AdministrationContextService;
use OCA\Shillinq\Service\DisposalJournalEmitter;
use OCA\Shillinq\Service\FixedAssetDisposalService;
use OCA\Shillinq\Tests\Unit\Service\Support\InMemoryObjectServiceStub;
use OCA\Shillinq\Tests\Unit\Service\Support\NonArrayPayloadEntity;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Edges of the disposal posting.
 */
#[CoversClass(\OCA\Shillinq\Service\FixedAssetDisposalService::class)]
#[UsesClass(\OCA\Shillinq\Service\AssetDisposalRun::class)]
#[UsesClass(\OCA\Shillinq\Support\RegisterSlug::class)]
#[UsesClass(\OCA\Shillinq\Util\ObjectRows::class)]
#[UsesClass(\OCA\Shillinq\Support\Cents::class)]
final class FixedAssetDisposalServiceEdgesTest extends TestCase {

	/**
	 * The store of the last service built.
	 *
	 * @var FailingDisposalStore
	 */
	private FailingDisposalStore $store;

	/**
	 * The emitter mock of the last service built.
	 *
	 * @var DisposalJournalEmitter&MockObject
	 */
	private DisposalJournalEmitter $emitter;

	/**
	 * The logger mock of the last service built.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * The service over a mocked emitter and the given schedule rows.
	 *
	 * @param array<int, array<string, mixed>> $schedule DepreciationSchedule rows.
	 *
	 * @return FixedAssetDisposalService
	 */
	private function service(array $schedule = []): FixedAssetDisposalService {
		$appConfig = $this->createStub(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => $default
		);

		$context = $this->createStub(AdministrationContextService::class);
		$context->method('canAccess')->willReturn(true);

		$this->store   = new FailingDisposalStore(['DepreciationSchedule' => $schedule]);
		$this->emitter = $this->createMock(DisposalJournalEmitter::class);
		$this->logger  = $this->createMock(LoggerInterface::class);

		return new FixedAssetDisposalService($appConfig, $this->emitter, $context, $this->logger, $this->store);
	}//end service()

	/**
	 * A journal of the given lines and posting date.
	 *
	 * @param array<int, array<string, mixed>> $lines       The lines.
	 * @param string                           $postingDate The header's posting date.
	 *
	 * @return array<string, mixed>
	 */
	private static function journal(array $lines, string $postingDate = '2026-06-30'): array {
		return [
			'header' => ['postingDate' => $postingDate, 'currency' => 'EUR'],
			'lines' => $lines,
			'bookValue' => 500.0,
			'gain' => 0.0,
			'loss' => 0.0,
		];
	}//end journal()

	/**
	 * An unbalanced journal is refused before anything is written.
	 *
	 * @return void
	 */
	public function testAnUnbalancedJournalIsRefused(): void {
		$service = $this->service();
		$this->emitter->method('emit')->willReturn(self::journal([['accountNumber' => '0200', 'side' => 'credit', 'amount' => 1.0]]));
		$this->emitter->method('linesBalance')->willReturn(false);

		try {
			$service->postDisposalJournal('adm-1', ['id' => 'fa-1', 'purchaseCost' => 1000, 'retirementDate' => '2026-06-30']);
			self::fail('an unbalanced journal was posted');
		} catch (RuntimeException $e) {
			self::assertStringContainsString('GL balance invariant failed', $e->getMessage());
		}

		self::assertSame([], $this->store->saved);
	}//end testAnUnbalancedJournalIsRefused()

	/**
	 * A journal without lines is skipped; an asset without a disposal date is
	 * disposed today, and one without any schedule rows passes no book value.
	 *
	 * @return void
	 */
	public function testAJournalWithoutLinesIsSkippedAndTheDateDefaultsToToday(): void {
		$service = $this->service();
		$this->emitter->expects(self::once())->method('emit')->with(
			self::callback(static fn (array $asset): bool => $asset['assetNumber'] === '' && $asset['currency'] === 'EUR'),
			self::callback(static fn (array $disposal): bool => $disposal['disposalDate'] === date('Y-m-d')),
			self::anything(),
			null
		)->willReturn(self::journal([]));
		$this->emitter->method('linesBalance')->willReturn(true);

		$result = $service->postDisposalJournal('adm-1', ['purchaseCost' => 1000]);

		self::assertSame(['posted' => false, 'message' => 'Disposal produced no GL lines; nothing to post'], $result);
		self::assertSame([], $this->store->saved);
	}//end testAJournalWithoutLinesIsSkippedAndTheDateDefaultsToToday()

	/**
	 * Schedule rows that all end after the disposal pass no book value, and a
	 * posting date the emitter cannot date files the journal in this month.
	 *
	 * @return void
	 */
	public function testOnlyLaterScheduleRowsPassNoBookValueAndAnUndatedHeaderTakesThisMonth(): void {
		$service = $this->service(
			[['assetRef' => 'fa-1', 'administrationId' => 'adm-1', 'status' => 'posted', 'periodEndDate' => '2026-12-31', 'accumulatedDepreciation' => 900]]
		);
		$this->emitter->expects(self::once())->method('emit')->with(self::anything(), self::anything(), self::anything(), null)
			->willReturn(self::journal([['accountNumber' => '0200', 'side' => 'credit', 'amount' => 1000.0]], 'someday'));
		$this->emitter->method('linesBalance')->willReturn(true);

		$result = $service->postDisposalJournal('adm-1', ['id' => 'fa-1', 'purchaseCost' => 1000, 'disposalDate' => '2026-06-30']);

		self::assertTrue($result['posted']);
		self::assertSame('GLTransaction', $this->store->saved[0]['schema']);
		self::assertSame(date('Y-m'), $this->store->saved[0]['object']['periodId']);
	}//end testOnlyLaterScheduleRowsPassNoBookValueAndAnUndatedHeaderTakesThisMonth()

	/**
	 * A saved row whose entity does not serialise to an array is read from
	 * the entity's payload instead.
	 *
	 * @return void
	 */
	public function testASavedEntityThatDoesNotSerialiseIsReadFromItsPayload(): void {
		$service = $this->service();
		$this->store->serializeToNull = true;
		$this->emitter->method('emit')->willReturn(
			self::journal([['accountNumber' => '0200', 'side' => 'credit', 'amount' => 1000.0], ['accountNumber' => '0210', 'side' => 'debit', 'amount' => 1000.0]])
		);
		$this->emitter->method('linesBalance')->willReturn(true);

		$result = $service->postDisposalJournal('adm-1', ['id' => 'fa-1', 'purchaseCost' => 1000, 'disposalDate' => '2026-06-30']);

		self::assertTrue($result['posted']);
		self::assertTrue($result['transaction']['fromGetObject']);
		self::assertSame('2026-06', $result['transaction']['periodId']);
		self::assertCount(2, $result['lines']);
		self::assertSame([true, true], array_column($result['lines'], 'fromGetObject'));
	}//end testASavedEntityThatDoesNotSerialiseIsReadFromItsPayload()

	/**
	 * A failing save is logged and refused; a failing schedule lookup is
	 * logged and read as no schedule.
	 *
	 * @return void
	 */
	public function testOpenRegisterFailuresAreLogged(): void {
		$service = $this->service();
		$this->store->failFind = true;
		$this->store->failSave = true;
		$this->emitter->method('emit')->with(self::anything(), self::anything(), self::anything(), null)
			->willReturn(self::journal([['accountNumber' => '0200', 'side' => 'credit', 'amount' => 1000.0]]));
		$this->emitter->method('linesBalance')->willReturn(true);

		$errors = [];
		$this->logger->method('error')->willReturnCallback(
			static function (string $message, array $context) use (&$errors): void {
				$errors[] = [$message, $context['exception'] ?? null];
			}
		);

		try {
			$service->postDisposalJournal('adm-1', ['id' => 'fa-1', 'assetNumber' => 'FA-1', 'purchaseCost' => 1000, 'disposalDate' => '2026-06-30']);
			self::fail('a failed save was reported as posted');
		} catch (RuntimeException $e) {
			self::assertSame('Failed to persist the fixed-asset disposal journal', $e->getMessage());
		}

		self::assertSame(
			[
				['FixedAssetDisposalService: failed to query OpenRegister', 'find refused'],
				['FixedAssetDisposalService: failed to query OpenRegister', 'find refused'],
				['FixedAssetDisposalService: failed to persist the disposal journal', 'save refused'],
			],
			$errors
		);
	}//end testOpenRegisterFailuresAreLogged()
}//end class

/**
 * In-memory store that can refuse finds and saves.
 */
class FailingDisposalStore extends InMemoryObjectServiceStub {

	/**
	 * Whether findAll() throws.
	 *
	 * @var bool
	 */
	public bool $failFind = false;

	/**
	 * Whether saveObject() throws.
	 *
	 * @var bool
	 */
	public bool $failSave = false;

	/**
	 * Whether a saved entity serialises to null instead of its row.
	 *
	 * @var bool
	 */
	public bool $serializeToNull = false;

	/**
	 * Find rows, or refuse.
	 *
	 * @param array<string, mixed> $config        The query.
	 * @param bool                 $_rbac         Unused.
	 * @param bool                 $_multitenancy Unused.
	 *
	 * @return array<int, mixed>
	 *
	 * @throws RuntimeException When configured to fail.
	 */
	public function findAll(array $config = [], bool $_rbac = true, bool $_multitenancy = true): array {
		if ($this->failFind === true) {
			throw new RuntimeException('find refused');
		}

		return parent::findAll($config, $_rbac, $_multitenancy);
	}//end findAll()

	/**
	 * Save a row, or refuse.
	 *
	 * @param array<string, mixed>                          $object        The row.
	 * @param ObjectSaveOptions|PublishedObjectSaveOptions $options       The options.
	 * @param bool                                          $_rbac         Unused.
	 * @param bool                                          $_multitenancy Unused.
	 *
	 * @return ObjectEntityInterface
	 *
	 * @throws RuntimeException When configured to fail.
	 */
	public function saveObject(
		array $object,
		ObjectSaveOptions|PublishedObjectSaveOptions $options = new ObjectSaveOptions(),
		bool $_rbac = true,
		bool $_multitenancy = true
	): ObjectEntityInterface {
		if ($this->failSave === true) {
			throw new RuntimeException('save refused');
		}

		$saved = parent::saveObject($object, $options, $_rbac, $_multitenancy);
		if ($this->serializeToNull === true) {
			return new NonArrayPayloadEntity(serialized: null, object: $saved->getObject() + ['fromGetObject' => true]);
		}

		return $saved;
	}//end saveObject()
}//end class
