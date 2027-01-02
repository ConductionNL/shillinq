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
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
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
	 * @param int    $pageLimit     The page size; 0 for the source's own.
	 * @param string $reads         What the page reads: all, or mutations.
	 */
	public function __construct(
		public readonly string $sourceApp,
		public readonly string $connectionKey,
		public readonly int $cursor=0,
		public readonly string $periodFrom='',
		public readonly string $periodTo='',
		public readonly string $correlationId='',
		public readonly int $pageLimit=0,
		public readonly string $reads='all',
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
 */
#[CoversClass(\OCA\Shillinq\Service\Import\AccountingSourceReader::class)]
#[CoversClass(\OCA\Shillinq\Service\Import\ImportPipelineService::class)]
#[UsesClass(\OCA\Shillinq\Service\Import\AuditfileParser::class)]
#[UsesClass(\OCA\Shillinq\Service\Import\ImportProfile\XafGenericProfile::class)]
#[UsesClass(\OCA\Shillinq\Service\Ledger\Booking\LedgerCodeCollisions::class)]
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
	 * The staged outcome lands on the batch: the findings and the cursor the read reached (REQ-AIM-015).
	 *
	 * @return void
	 */
	public function testTheStagedOutcomeIsKeptOnTheBatch(): void {
		$page       = ['ledgerAccounts' => [], 'relations' => [], 'findings' => [], 'balances' => []];
		$dispatcher = $this->integriq(
			[array_merge($page, ['mutations' => [self::mutation(501, '2026-11-03')], 'nextCursor' => 525, 'complete' => false])]
		);
		$pipeline   = $this->pipeline($this->reader($dispatcher));
		$batch      = array_merge(self::batch(), ['sourceCursor' => 500, 'pageLimit' => 25]);

		$kept = $pipeline->withStagedOutcome($batch, $pipeline->stageBatch($batch));

		$this->assertSame(525, $kept['sourceCursorReached']);
		$this->assertSame(500, $kept['sourceCursor']);
		$this->assertSame(['accounting-source-incomplete'], array_column($kept['findings'], 'code'));
		$this->assertSame(1, count($kept['stagingPayload']['journals'][0]['transactions']));

	}//end testTheStagedOutcomeIsKeptOnTheBatch()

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
		$this->assertSame([], $read['items']);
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

	/**
	 * The period's balances come back by code and as items, the items with the ledger they name.
	 *
	 * @return void
	 */
	public function testTheBalancesComeBackAsItemsToo(): void {
		$items = [
			['ledgerRef' => 'e-boekhouden:adm:ledger:11', 'code' => '1600', 'balance' => -121.0],
			['ledgerRef' => 'e-boekhouden:adm:ledger:12', 'code' => '1600', 'balance' => 21.0],
		];
		$page  = ['balances' => ['1600' => 21.0], 'balanceItems' => $items, 'findings' => []];
		$read  = $this->reader($this->integriq([$page]))->readBalances(self::batch());

		$this->assertSame(['1600' => 21.0], $read['balances']);
		$this->assertSame($items, $read['items']);
		$this->assertSame([], $read['findings']);
	}//end testTheBalancesComeBackAsItemsToo()
	/**
	 * A ledger or relation record on a page.
	 *
	 * @param string $kind The record kind in the reference.
	 * @param string $code The code.
	 *
	 * @return array<string,mixed>
	 */
	private static function record(string $kind, string $code): array {
		return ['code' => $code, 'name' => $kind . ' ' . $code, 'type' => 'B', 'sourceRef' => 'e-boekhouden:adm:' . $kind . ':' . $code];
	}//end record()

	/**
	 * Three pages until complete: the ledgers and relations of every page are kept, once each.
	 *
	 * @return void
	 */
	public function testAThreePagePullKeepsTheRecordsOfEveryPage(): void {
		$dispatcher = $this->integriq(
			[
				['ledgerAccounts' => [self::record('ledger', '1100')], 'relations' => [self::record('relation', 'C-1')], 'mutations' => [self::mutation(1, '2026-11-02')], 'findings' => [], 'balances' => ['1100' => 10.0], 'nextCursor' => 1, 'complete' => false],
				['ledgerAccounts' => [self::record('ledger', '8000'), self::record('ledger', '1100')], 'relations' => [self::record('relation', 'C-2')], 'mutations' => [self::mutation(2, '2026-11-03')], 'findings' => [], 'balances' => ['1100' => 20.0], 'nextCursor' => 2, 'complete' => false],
				['ledgerAccounts' => [], 'relations' => [], 'mutations' => [self::mutation(3, '2026-11-04')], 'findings' => [], 'balances' => [], 'nextCursor' => 3, 'complete' => true],
			]
		);

		$read = $this->reader($dispatcher)->read(self::batch());

		$this->assertSame([0, 1, 2], array_map(static fn (FakeAccountingSourcePullEvent $e): int => $e->cursor, $this->sent));
		$reads = array_map(static fn (FakeAccountingSourcePullEvent $e): string => $e->reads, $this->sent);
		$this->assertSame(['all', 'mutations', 'mutations'], $reads, 'only the first page reads the ledgers and relations');
		$this->assertSame(['1100', '8000'], array_column($read['ledgerAccounts'], 'code'));
		$this->assertSame(['C-1', 'C-2'], array_column($read['relations'], 'code'));
		$this->assertSame(['1', '2', '3'], array_column($read['journals'][0]['transactions'], 'transactionId'));
		$this->assertSame(['1100' => 20.0], $read['balances'], 'an empty last page does not wipe the balances');
		$this->assertSame(3, $read['nextCursor']);
		$this->assertSame([], $read['findings']);

	}//end testAThreePagePullKeepsTheRecordsOfEveryPage()

	/**
	 * The source's own findings reach the staged batch unchanged, from every page.
	 *
	 * @return void
	 */
	public function testTheSourcesFindingsAreKept(): void {
		$signRule   = ['severity' => 'warning', 'code' => 'sign-rule-unverified', 'message' => 'Review the side.', 'context' => ['mutation' => '1', 'type' => '2']];
		$unbalanced = ['severity' => 'error', 'code' => 'unbalanced-mutation', 'message' => 'The rows do not balance.', 'context' => ['mutation' => '2', 'difference' => 0.5]];
		$dispatcher = $this->integriq(
			[
				['mutations' => [self::mutation(1, '2026-11-02')], 'findings' => [$signRule], 'nextCursor' => 1, 'complete' => false],
				['mutations' => [self::mutation(2, '2026-11-03')], 'findings' => [$unbalanced], 'nextCursor' => 2, 'complete' => true],
			]
		);

		$staged = $this->pipeline($this->reader($dispatcher))->stageBatch(self::batch());

		$this->assertContains($signRule, $staged['findings']);
		$this->assertContains($unbalanced, $staged['findings']);

	}//end testTheSourcesFindingsAreKept()

	/**
	 * Two ledgers sharing a code are both kept, and the shared code is a warning (REQ-LBT-005).
	 *
	 * @return void
	 */
	public function testTwoLedgersSharingACodeAreKeptWithAWarning(): void {
		$payable = ['code' => '1600', 'name' => 'Crediteuren', 'type' => 'B', 'sourceRef' => 'src:ledger:11'];
		$vat     = ['code' => '1600', 'name' => 'Voorbelasting', 'type' => 'B', 'sourceRef' => 'src:ledger:12'];
		$page    = ['ledgerAccounts' => [$payable, $vat], 'mutations' => [], 'findings' => [], 'nextCursor' => 1, 'complete' => true];
		$read    = $this->reader($this->integriq([$page]))->read(self::batch());

		$this->assertSame(['src:ledger:11', 'src:ledger:12'], array_column($read['ledgerAccounts'], 'sourceRef'));
		$this->assertSame(['ledger-code-not-unique'], array_column($read['findings'], 'code'));
		$this->assertSame(['src:ledger:11', 'src:ledger:12'], $read['findings'][0]['context']['ledgers']);

	}//end testTwoLedgersSharingACodeAreKeptWithAWarning()

	/**
	 * A source still not complete at the page limit is an error, never a silent cut.
	 *
	 * @return void
	 */
	public function testAPullThatHitsThePageLimitIsAnErrorFinding(): void {
		$pages = [];
		for ($page = 1; $page <= AccountingSourceReader::MAX_PAGES; $page++) {
			$pages[] = ['mutations' => [], 'findings' => [], 'nextCursor' => $page, 'complete' => false];
		}

		$read = $this->reader($this->integriq($pages))->read(self::batch());

		$this->assertCount(AccountingSourceReader::MAX_PAGES, $this->sent);
		$this->assertSame(['accounting-source-incomplete'], array_column($read['findings'], 'code'));
		$this->assertSame(ImportPipelineService::SEVERITY_ERROR, $read['findings'][0]['severity']);
		$this->assertSame(['nextCursor' => AccountingSourceReader::MAX_PAGES], $read['findings'][0]['context']);

	}//end testAPullThatHitsThePageLimitIsAnErrorFinding()

	/**
	 * REQ-AIM-014: a batch with a cursor and a page limit starts at the cursor and reads one bounded page.
	 *
	 * @return void
	 */
	public function testABoundedBatchStartsAtItsCursorAndReadsOnePage(): void {
		$dispatcher = $this->integriq(
			[
				['mutations' => [self::mutation(501, '2026-11-02')], 'findings' => [], 'nextCursor' => 501, 'complete' => false],
				['mutations' => [self::mutation(502, '2026-11-03')], 'findings' => [], 'nextCursor' => 502, 'complete' => true],
			]
		);

		$read = $this->reader($dispatcher)->read(array_merge(self::batch(), ['sourceCursor' => 500, 'pageLimit' => 25]));

		$this->assertCount(1, $this->sent, 'a bounded batch reads one page');
		$this->assertSame(500, $this->sent[0]->cursor);
		$this->assertSame(25, $this->sent[0]->pageLimit);
		$this->assertSame(['501'], array_column($read['journals'][0]['transactions'], 'transactionId'));
		$this->assertSame(501, $read['nextCursor']);
		$this->assertSame(['accounting-source-incomplete'], array_column($read['findings'], 'code'));
		$this->assertSame(['nextCursor' => 501], $read['findings'][0]['context']);

	}//end testABoundedBatchStartsAtItsCursorAndReadsOnePage()

	/**
	 * A bounded batch whose one page completes the source has no incomplete finding.
	 *
	 * @return void
	 */
	public function testABoundedBatchThatReachesTheEndIsComplete(): void {
		$page       = ['mutations' => [self::mutation(7, '2026-11-02')], 'findings' => [], 'nextCursor' => 7, 'complete' => true];
		$dispatcher = $this->integriq([$page]);

		$read = $this->reader($dispatcher)->read(array_merge(self::batch(), ['pageLimit' => 25]));

		$this->assertCount(1, $this->sent);
		$this->assertSame(0, $this->sent[0]->cursor);
		$this->assertSame([], $read['findings']);

	}//end testABoundedBatchThatReachesTheEndIsComplete()

	/**
	 * A batch without a page limit asks the source for its own page size.
	 *
	 * @return void
	 */
	public function testAnUnboundedBatchSendsNoPageLimit(): void {
		$dispatcher = $this->integriq([['mutations' => [], 'findings' => [], 'nextCursor' => 0, 'complete' => true]]);

		$this->reader($dispatcher)->read(array_merge(self::batch(), ['pageLimit' => null]));

		$this->assertSame(0, $this->sent[0]->pageLimit);

	}//end testAnUnboundedBatchSendsNoPageLimit()

	/**
	 * The dry run of a pulled batch counts what it would book and writes nothing.
	 *
	 * @return void
	 */
	public function testADryRunOfAPulledBatchWritesNothing(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('has')->willReturn(false);
		$container->expects($this->never())->method('get');
		$posting = $this->createMock(ImportPosting::class);
		$posting->expects($this->never())->method($this->anything());
		$pipeline = new ImportPipelineService(
			$container,
			$this->createMock(LoggerInterface::class),
			new AuditfileParser(),
			new ImportBatchGuard(),
			$posting,
			$this->reader($this->integriq([['ledgerAccounts' => [self::record('ledger', '1100')], 'mutations' => [self::mutation(1, '2026-11-02')], 'findings' => [], 'nextCursor' => 1, 'complete' => true]]))
		);

		$batch  = $pipeline->stageBatch(self::batch());
		$report = $pipeline->dryRun(array_merge(self::batch(), $batch));

		$this->assertSame(1, $batch['stagedCounts']['ledgerAccounts']);
		$this->assertSame(['openingJournal', 'arOpenItems', 'apOpenItems', 'contacts', 'warnings', 'stagedHash'], array_keys($report));
		$this->assertCount(1, $this->sent, 'the dry run sends no second pull');

	}//end testADryRunOfAPulledBatchWritesNothing()
}//end class
