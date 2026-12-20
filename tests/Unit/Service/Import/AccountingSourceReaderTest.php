<?php

/**
 * AccountingSourceReader and the pipeline's accounting-source stage: a batch
 * with sourceKind accounting-source is staged from integriq's pull command,
 * page by page, in the auditfile parser's shape, and a refused or absent
 * command stages empty with an error finding.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service\Import
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/administration-import-migration/spec.md#requirement-req-aim-011--an-import-batch-shall-take-its-staged-structure-from-an-integriq-accounting-source
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters
// phpcs:disable PSR1.Classes.ClassDeclaration.MultipleClasses

namespace OCA\Shillinq\Tests\Unit\Service\Import;

use OCA\Shillinq\Lifecycle\ImportBatchGuard;
use OCA\Shillinq\Service\Import\AccountingSourceReader;
use OCA\Shillinq\Service\Import\AuditfileParser;
use OCA\Shillinq\Service\Import\ImportPipelineService;
use OCA\Shillinq\Service\Import\ImportPosting;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventDispatcher;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * A stand-in for integriq's pull command, with the same constructor and answer slots.
 */
class FakeAccountingSourcePullEvent extends Event {

	/**
	 * The answer.
	 *
	 * @var array<string,mixed>|null
	 */
	public ?array $result = null;

	/**
	 * The refusal.
	 *
	 * @var array<string,string>|null
	 */
	public ?array $refusal = null;

	/**
	 * Whether it was answered.
	 *
	 * @var bool
	 */
	public bool $handled = false;

	/**
	 * Constructor.
	 *
	 * @param string $sourceApp     The app.
	 * @param string $connectionKey The connection.
	 * @param int    $cursor        The cursor.
	 * @param string $periodFrom    First day.
	 * @param string $periodTo      Last day.
	 * @param string $correlationId The batch id.
	 */
	public function __construct(
		public readonly string $sourceApp,
		public readonly string $connectionKey,
		public readonly int $cursor=0,
		public readonly string $periodFrom='',
		public readonly string $periodTo='',
		public readonly string $correlationId='',
	) {
		parent::__construct();
	}

	/**
	 * Whether it was answered.
	 *
	 * @return bool
	 */
	public function isHandled(): bool {
		return $this->handled;
	}

	/**
	 * The refusal.
	 *
	 * @return array<string,string>|null
	 */
	public function getRefusal(): ?array {
		return $this->refusal;
	}

	/**
	 * The answer.
	 *
	 * @return array<string,mixed>|null
	 */
	public function getResult(): ?array {
		return $this->result;
	}
}

/**
 * REQ-AIM-011 with a fake accounting source.
 *
 * @covers \OCA\Shillinq\Service\Import\AccountingSourceReader
 * @covers \OCA\Shillinq\Service\Import\ImportPipelineService
 * @uses \OCA\Shillinq\Service\Import\AuditfileParser
 * @uses \OCA\Shillinq\Service\Import\ImportProfile\XafGenericProfile
 */
final class AccountingSourceReaderTest extends TestCase {

	/**
	 * The commands the fake integriq received.
	 *
	 * @var list<FakeAccountingSourcePullEvent>
	 */
	private array $sent = [];

	/**
	 * A fake integriq that answers each pull with the next page, or refuses.
	 *
	 * @param list<array<string,mixed>> $pages   The pages, in order.
	 * @param array<string,string>|null $refusal A refusal instead of pages.
	 *
	 * @return IEventDispatcher
	 */
	private function integriq(array $pages, ?array $refusal=null): IEventDispatcher {
		$dispatcher = $this->createMock(IEventDispatcher::class);
		$dispatcher->method('dispatchTyped')->willReturnCallback(
			function (Event $event) use (&$pages, $refusal): void {
				$this->sent[]    = $event;
				$event->handled = true;
				if ($refusal !== null) {
					$event->refusal = $refusal;
					return;
				}

				$event->result = array_shift($pages);
			}
		);

		return $dispatcher;
	}//end integriq()

	/**
	 * The reader over a fake integriq.
	 *
	 * @param IEventDispatcher $dispatcher The dispatcher.
	 *
	 * @return AccountingSourceReader
	 */
	private function reader(IEventDispatcher $dispatcher): AccountingSourceReader {
		return new AccountingSourceReader(
			eventDispatcher: $dispatcher,
			logger: $this->createMock(LoggerInterface::class),
			commandEvent: FakeAccountingSourcePullEvent::class
		);
	}//end reader()

	/**
	 * A pipeline with the given reader.
	 *
	 * @param AccountingSourceReader|null $reader The reader.
	 *
	 * @return ImportPipelineService
	 */
	private function pipeline(?AccountingSourceReader $reader): ImportPipelineService {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('has')->willReturn(false);

		return new ImportPipelineService(
			$container,
			$this->createMock(LoggerInterface::class),
			new AuditfileParser(),
			new ImportBatchGuard(),
			$this->createMock(ImportPosting::class),
			$reader
		);
	}//end pipeline()

	/**
	 * An accounting-source batch for 2026-11 on the eboekhouden connection.
	 *
	 * @return array<string,mixed>
	 */
	private static function batch(): array {
		return [
			'id' => 'batch-11',
			'administrationId' => 'adm-1',
			'sourceKind' => 'accounting-source',
			'sourceConnection' => 'eboekhouden',
			'periodFrom' => '2026-11-01',
			'periodTo' => '2026-11-30',
		];
	}//end batch()

	/**
	 * A mutation on a date.
	 *
	 * @param int    $id   The remote id.
	 * @param string $date The date.
	 *
	 * @return array<string,mixed>
	 */
	private static function mutation(int $id, string $date): array {
		return [
			'transactionId' => (string)$id,
			'date' => $date,
			'lines' => [
				['accountId' => '1100', 'amount' => 10.0, 'amountType' => 'D'],
				['accountId' => '8000', 'amount' => 10.0, 'amountType' => 'C'],
			],
			'sourceRef' => 'e-boekhouden:adm:mutation:' . $id,
			'hash' => str_repeat('a', 64),
		];
	}//end mutation()

	/**
	 * REQ-AIM-011: the staged structure equals the fake source's output, over two pages, in period.
	 *
	 * @return void
	 */
	public function testALivePullStagesTheSourcesStructure(): void {
		$ledgers   = [['code' => '1100', 'name' => 'Bank', 'type' => 'B', 'sourceRef' => 'e-boekhouden:adm:ledger:1']];
		$relations = [['code' => 'C-1', 'name' => 'Mail BV', 'type' => 'C', 'email' => 'info@example.org', 'sourceRef' => 'e-boekhouden:adm:relation:1']];
		$page      = ['ledgerAccounts' => $ledgers, 'relations' => $relations, 'findings' => [], 'balances' => ['1100' => 10.0]];
		$dispatcher = $this->integriq(
			[
				array_merge($page, ['mutations' => [self::mutation(1, '2026-10-31'), self::mutation(2, '2026-11-03')], 'nextCursor' => 2, 'complete' => false]),
				array_merge($page, ['mutations' => [self::mutation(3, '2026-11-30'), self::mutation(4, '2026-12-01')], 'nextCursor' => 4, 'complete' => true]),
			]
		);

		$staged = $this->pipeline($this->reader($dispatcher))->stageBatch(self::batch());

		$this->assertSame($relations, $staged['stagingPayload']['relations']);
		$this->assertSame(1, $staged['stagedCounts']['ledgerAccounts']);
		$this->assertSame(
			[['journalId' => 'accounting-source', 'transactions' => [self::mutation(2, '2026-11-03'), self::mutation(3, '2026-11-30')]]],
			$staged['stagingPayload']['journals']
		);
		$this->assertSame([], $staged['findings']);
		$this->assertSame([0, 2], array_map(static fn (FakeAccountingSourcePullEvent $e): int => $e->cursor, $this->sent));
		$this->assertSame('shillinq', $this->sent[0]->sourceApp);
		$this->assertSame('eboekhouden', $this->sent[0]->connectionKey);
		$this->assertSame(['2026-11-01', '2026-11-30', 'batch-11'], [$this->sent[0]->periodFrom, $this->sent[0]->periodTo, $this->sent[0]->correlationId]);

	}//end testALivePullStagesTheSourcesStructure()

	/**
	 * A refused pull stages nothing and says why, as an error.
	 *
	 * @return void
	 */
	public function testARefusedPullIsAnErrorFinding(): void {
		$dispatcher = $this->integriq([], ['code' => 'source-disabled', 'reason' => 'The accounting source is disabled.']);

		$staged = $this->pipeline($this->reader($dispatcher))->stageBatch(self::batch());

		$this->assertSame(['accounting-source-refused'], array_column($staged['findings'], 'code'));
		$this->assertSame('The accounting source is disabled. (source-disabled)', $staged['findings'][0]['message']);
		$this->assertSame('error', $staged['findings'][0]['severity']);
		$this->assertSame(0, $staged['stagedCounts']['relations']);

	}//end testARefusedPullIsAnErrorFinding()

	/**
	 * Without integriq's command, or without a reader, the batch stages empty with an error.
	 *
	 * @return void
	 */
	public function testAnAbsentSourceIsAnErrorFinding(): void {
		$absent = new AccountingSourceReader(
			eventDispatcher: $this->createMock(IEventDispatcher::class),
			logger: $this->createMock(LoggerInterface::class),
			commandEvent: 'OCA\Integriq\Event\NoSuchCommand'
		);

		$this->assertSame(['accounting-source-absent'], array_column($absent->read(self::batch())['findings'], 'code'));
		$this->assertSame(['accounting-source-absent'], array_column($this->pipeline(null)->stageBatch(self::batch())['findings'], 'code'));

	}//end testAnAbsentSourceIsAnErrorFinding()

	/**
	 * A file batch still reads its auditfile, and never sends the pull.
	 *
	 * @return void
	 */
	public function testAFileBatchDoesNotPull(): void {
		$dispatcher = $this->integriq([]);

		$staged = $this->pipeline($this->reader($dispatcher))->stageBatch(['id' => 'batch-f', 'administrationId' => 'adm-1']);

		$this->assertSame(['source-not-loaded'], array_column($staged['findings'], 'code'));
		$this->assertSame([], $this->sent);

	}//end testAFileBatchDoesNotPull()

	/**
	 * Without integriq's command, the balances read is empty with the absent finding.
	 *
	 * @return void
	 */
	public function testAbsentSourceBalancesAreEmpty(): void {
		$absent = new AccountingSourceReader(
			eventDispatcher: $this->createMock(IEventDispatcher::class),
			logger: $this->createMock(LoggerInterface::class),
			commandEvent: 'OCA\Integriq\Event\NoSuchCommand'
		);

		$read = $absent->readBalances(self::batch());
		$this->assertSame([], $read['balances']);
		$this->assertSame(['accounting-source-absent'], array_column($read['findings'], 'code'));

	}//end testAbsentSourceBalancesAreEmpty()

	/**
	 * A pull that cannot be sent is a refusal, not an exception.
	 *
	 * @return void
	 */
	public function testAPullThatCannotBeSentIsRefused(): void {
		$dispatcher = $this->createMock(IEventDispatcher::class);
		$dispatcher->method('dispatchTyped')->willThrowException(new \RuntimeException('bus down'));

		$read = $this->reader($dispatcher)->readBalances(self::batch());

		$this->assertSame([], $read['balances']);
		$this->assertSame(['accounting-source-refused'], array_column($read['findings'], 'code'));
		$this->assertStringContainsString('bus down', $read['findings'][0]['message']);

	}//end testAPullThatCannotBeSentIsRefused()

	/**
	 * A pull nobody answers is a refusal.
	 *
	 * @return void
	 */
	public function testAnUnansweredPullIsRefused(): void {
		$read = $this->reader($this->createMock(IEventDispatcher::class))->readBalances(self::batch());

		$this->assertSame(['accounting-source-refused'], array_column($read['findings'], 'code'));
		$this->assertStringContainsString('did not answer', $read['findings'][0]['message']);

	}//end testAnUnansweredPullIsRefused()
}//end class
