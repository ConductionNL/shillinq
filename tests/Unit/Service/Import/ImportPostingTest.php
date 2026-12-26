<?php

/**
 * ImportPosting on its own: what a post refuses or warns about before it
 * writes, how it unwinds a refused post, how it links a customer that is
 * already there, and how a refused reversal is reported.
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
 * @spec openspec/changes/archive/2026-11-24-platform-administration-import/specs/administration-import-migration/spec.md
 * @spec openspec/specs/administration-import-migration/spec.md#requirement-req-aim-012--re-pulls-shall-be-idempotent-on-the-source-reference
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters

namespace OCA\Shillinq\Tests\Unit\Service\Import;

use OCA\Shillinq\Service\Import\ImportBookingEntries;
use OCA\Shillinq\Service\Import\ImportPosting;
use OCA\Shillinq\Service\Import\ImportPostingPayloads;
use OCA\Shillinq\Service\Lifecycle\ObjectTransitionRunner;
use OCA\Shillinq\Service\RegisterLocation;
use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\Shillinq\Tests\Unit\Service\Support\InMemoryObjectServiceStub;
use OCA\Shillinq\Tests\Unit\Service\Support\ObjectEntityStub;
use OCP\IUser;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Contract\ObjectDeletion as PublishedObjectDeletion;
use OCA\OpenRegister\Contract\ObjectSaveOptions as PublishedObjectSaveOptions;

/**
 * The refusals, warnings and unwinding of ImportPosting.
 *
 * @covers \OCA\Shillinq\Service\Import\ImportPosting
 * @covers \OCA\Shillinq\Service\Import\ImportBookingEntries
 * @covers \OCA\Shillinq\Service\Import\LedgerAccountIndex
 * @uses   \OCA\Shillinq\Service\Import\ImportPostingPayloads
 * @uses   \OCA\Shillinq\Service\Import\SourceRefLedger
 * @uses   \OCA\Shillinq\Service\Lifecycle\ObjectTransitionRunner
 * @uses   \OCA\Shillinq\Util\ObjectIdentifier
 * @uses   \OCA\Shillinq\Tests\Unit\Service\Support\InMemoryObjectServiceStub
 * @uses   \OCA\Shillinq\Tests\Unit\Service\Support\ObjectEntityStub
 * @uses   \OCA\Shillinq\Service\Ledger\Booking\BookingJournal
 * @uses   \OCA\Shillinq\Service\Ledger\Booking\BookingType
 * @uses   \OCA\Shillinq\Service\Ledger\Booking\JournalBalance
 * @uses   \OCA\Shillinq\Service\Ledger\Booking\StagedBookings
 * @uses   \OCA\Shillinq\Service\Ledger\Booking\VatCodeTable
 * @uses   \OCA\Shillinq\Service\Ledger\Booking\VatSplit
 */
#[UsesClass(\OCA\Shillinq\Service\Import\ImportBookingEntries::class)]
#[UsesClass(\OCA\Shillinq\Service\Import\LedgerAccountIndex::class)]
#[UsesClass(\OCA\Shillinq\Service\Ledger\Booking\BookingConfiguration::class)]
#[UsesClass(\OCA\Shillinq\Service\Ledger\Booking\BookingJournal::class)]
#[UsesClass(\OCA\Shillinq\Service\Ledger\Booking\BookingType::class)]
#[UsesClass(\OCA\Shillinq\Service\Ledger\Booking\JournalBalance::class)]
#[UsesClass(\OCA\Shillinq\Service\Ledger\Booking\StagedBookings::class)]
#[UsesClass(\OCA\Shillinq\Service\Ledger\Booking\VatCodeTable::class)]
#[UsesClass(\OCA\Shillinq\Service\Ledger\Booking\VatSplit::class)]
final class ImportPostingTest extends TestCase {

	/**
	 * The register.
	 *
	 * @var InMemoryObjectServiceStub
	 */
	private InMemoryObjectServiceStub $store;

	/**
	 * The transitions the engine was asked to run, as "id:action".
	 *
	 * @var list<string>
	 */
	private array $ran = [];

	/**
	 * Whether the engine refuses every transition.
	 *
	 * @var bool
	 */
	private bool $engineRefuses = false;

	/**
	 * Whether the posting books the staged bookings.
	 *
	 * @var bool
	 */
	private bool $books = false;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&\PHPUnit\Framework\MockObject\MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * An empty register and an engine that records or refuses.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->store  = new InMemoryObjectServiceStub(['JournalEntry' => [], 'CustomerMaster' => []]);
		$this->logger = $this->createMock(LoggerInterface::class);

	}//end setUp()

	/**
	 * The posting under test, over the given register.
	 *
	 * @param InMemoryObjectServiceStub|null $store The register, or the default one.
	 *
	 * @return ImportPosting
	 */
	private function posting(?InMemoryObjectServiceStub $store = null): ImportPosting {
		$test   = $this;
		$engine = new class($test) {
			/**
			 * Constructor.
			 *
			 * @param ImportPostingTest $test The test that records the transitions.
			 */
			public function __construct(private readonly ImportPostingTest $test) {
			}

			/**
			 * Run or refuse one transition.
			 *
			 * @param string $objectId The object.
			 * @param string $action   The transition.
			 *
			 * @return void
			 */
			public function transition(string $objectId, string $action): void {
				$this->test->recordTransition(objectId: $objectId, action: $action);
			}
		};
		$container = $this->createMock(ContainerInterface::class);
		$container->method('has')->willReturn(true);
		$container->method('get')->willReturn($engine);
		$location = $this->createMock(RegisterLocation::class);
		$location->method('getRegisterSlug')->willReturn('shillinq');

		$register = ($store ?? $this->store);
		$bookings = null;
		if ($this->books === true) {
			$bookings = new ImportBookingEntries(objectService: $register, registerLocation: $location);
		}

		return new ImportPosting(
			objectService: $register,
			transitions: new ObjectTransitionRunner(container: $container),
			payloads: new ImportPostingPayloads(),
			registerLocation: $location,
			logger: $this->logger,
			bookings: $bookings
		);

	}//end posting()

	/**
	 * Called by the engine double for each transition.
	 *
	 * @param string $objectId The object.
	 * @param string $action   The transition.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the engine refuses.
	 */
	public function recordTransition(string $objectId, string $action): void {
		if ($this->engineRefuses === true) {
			throw new RuntimeException('the period is closed');
		}

		$this->ran[] = $objectId . ':' . $action;

	}//end recordTransition()

	/**
	 * A batch with a balanced two-line opening journal and the given relations.
	 *
	 * @param list<array<string,mixed>> $relations The relations.
	 *
	 * @return array{0: array<string,mixed>, 1: array<string,mixed>} The batch and its dry run report.
	 */
	private function batch(array $relations = []): array {
		$batch  = ['id' => 'batch-1', 'administrationId' => 'adm-1', 'migrationDate' => '2026-01-01', 'stagingPayload' => ['relations' => $relations]];
		$report = [
			'openingJournal' => [
				'lines' => [
					['sourceAccount' => '1100', 'targetAccount' => '1100', 'debit' => 500.0, 'credit' => 0.0],
					['sourceAccount' => '0500', 'targetAccount' => '0500', 'debit' => 0.0, 'credit' => 500.0],
				],
			],
		];

		return [$batch, $report];

	}//end batch()

	/**
	 * The codes of a list of findings.
	 *
	 * @param list<array<string,mixed>> $findings The findings.
	 *
	 * @return list<string>
	 */
	private static function codes(array $findings): array {
		return array_column($findings, 'code');

	}//end codes()

	/**
	 * A line without a mapped account refuses the post before anything is written.
	 *
	 * @return void
	 */
	public function testAnUnmappedAccountRefusesThePostBeforeItWrites(): void {
		[$batch, $report] = $this->batch();
		$report['openingJournal']['lines'][1]['targetAccount'] = ' ';

		$result = $this->posting()->post($batch, $report);

		$this->assertTrue($result['failed']);
		$this->assertNull($result['postingRefs']);
		$this->assertSame(['posting-refused'], self::codes($result['findings']));
		$this->assertSame('The account 0500 has no mapping.', $result['findings'][0]['message']);
		$this->assertSame([], $this->store->setSchema('JournalEntry')->findAllRows());
		$this->assertSame([], $this->ran);

	}//end testAnUnmappedAccountRefusesThePostBeforeItWrites()

	/**
	 * A batch whose opening journal books nothing posts, and warns there was no opening balance.
	 *
	 * @return void
	 */
	public function testAnEmptyOpeningBalanceIsAWarningNotARefusal(): void {
		[$batch] = $this->batch();

		$result = $this->posting()->post($batch, ['openingJournal' => ['lines' => []]]);

		$this->assertFalse($result['failed']);
		$this->assertSame(['no-opening-balance'], self::codes($result['findings']));
		$this->assertSame('warning', $result['findings'][0]['severity']);
		$this->assertNull($result['postingRefs']['openingJournalId']);
		$this->assertSame([], $this->ran);

	}//end testAnEmptyOpeningBalanceIsAWarningNotARefusal()

	/**
	 * A customer without an email is left out with a warning; a supplier is counted out.
	 *
	 * @return void
	 */
	public function testACustomerWithoutAnEmailIsLeftOutWithAWarning(): void {
		[$batch, $report] = $this->batch(
			[
				['type' => 'C', 'name' => 'No Mail BV', 'email' => ''],
				['type' => 'S', 'name' => 'Supplier BV', 'email' => 'buy@example.org'],
				['type' => 'C', 'name' => 'Mail BV', 'email' => 'info@example.org', 'code' => 'C-1'],
			]
		);

		$result = $this->posting()->post($batch, $report);

		$this->assertFalse($result['failed']);
		$this->assertSame(['customer-without-email', 'supplier-not-imported'], self::codes($result['findings']));
		$this->assertSame('The customer No Mail BV has no email address and was not imported.', $result['findings'][0]['message']);
		$customers = $this->store->setSchema('CustomerMaster')->findAllRows();
		$this->assertCount(1, $customers);
		$this->assertCount(1, $result['postingRefs']['masterIds']);
		$this->assertSame([$result['postingRefs']['openingJournalId'] . ':postDirect'], $this->ran);

	}//end testACustomerWithoutAnEmailIsLeftOutWithAWarning()

	/**
	 * A customer already in the register by email is linked, not written again.
	 *
	 * @return void
	 */
	public function testACustomerAlreadyThereByEmailIsLinked(): void {
		$this->store = new InMemoryObjectServiceStub(
			[
				'JournalEntry'   => [],
				'CustomerMaster' => [['id' => 'cm-9', 'administrationId' => 'adm-1', 'email' => 'info@example.org', 'legalName' => 'Mail BV']],
			]
		);
		[$batch, $report] = $this->batch([['type' => 'C', 'name' => 'Mail BV', 'email' => 'info@example.org']]);

		$result = $this->posting()->post($batch, $report);

		$this->assertFalse($result['failed']);
		$this->assertSame(['cm-9'], $result['postingRefs']['linkedMasterIds']);
		$this->assertSame([], $result['postingRefs']['masterIds']);
		$this->assertCount(1, $this->store->setSchema('CustomerMaster')->findAllRows());

	}//end testACustomerAlreadyThereByEmailIsLinked()

	/**
	 * A post the engine refuses removes the journal entry and the customers it wrote.
	 *
	 * @return void
	 */
	public function testARefusedPostRemovesWhatItWrote(): void {
		$this->engineRefuses = true;
		[$batch, $report] = $this->batch([['type' => 'C', 'name' => 'Mail BV', 'email' => 'info@example.org']]);
		$this->logger->expects($this->once())->method('warning')->with('ImportPosting: post refused, removing what it wrote');

		$result = $this->posting()->post($batch, $report);

		$this->assertTrue($result['failed']);
		$this->assertSame('The import was not posted: the period is closed', $result['findings'][0]['message']);
		$this->assertSame([], $this->store->setSchema('JournalEntry')->findAllRows());
		$this->assertSame([], $this->store->setSchema('CustomerMaster')->findAllRows());

	}//end testARefusedPostRemovesWhatItWrote()

	/**
	 * A record that cannot be removed while unwinding is logged; the refusal still stands.
	 *
	 * @return void
	 */
	public function testARemovalThatFailsIsLoggedAndTheRefusalStands(): void {
		$this->engineRefuses = true;
		$store = new class(['JournalEntry' => [], 'CustomerMaster' => []]) extends InMemoryObjectServiceStub {
			/**
			 * Refuse every delete.
			 *
			 * @param string          $uuid            The object.
			 * @param string|int|null $register        The register.
			 * @param string|int|null $schema          The schema.
			 * @param bool            $_rbac           RBAC.
			 * @param bool            $_multitenancy   Multitenancy.
			 * @param bool            $_retentionSweep Retention sweep.
			 * @param IUser|null      $currentUser     The user.
			 * @param bool            $permanent       Permanent.
			 *
			 * @return bool
			 *
			 * @throws RuntimeException Always.
			 */
			public function deleteObject(
				ObjectDeletion|PublishedObjectDeletion $deletion,
				bool $_rbac = true,
				bool $_multitenancy = true,
				bool $_retentionSweep = false
			): bool {
				$uuid = $deletion->uuid;
				$register = $deletion->target->register;
				$schema = $deletion->target->schema;
				$currentUser = $deletion->currentUser;
				$permanent = $deletion->permanent ?? false;
				throw new RuntimeException('locked');
			}
		};
		[$batch, $report] = $this->batch();
		$this->logger->expects($this->once())->method('error')->with(
			'ImportPosting: could not remove a record of a refused post',
			$this->callback(static fn (array $context): bool => $context['schema'] === 'JournalEntry' && $context['exception'] === 'locked')
		);

		$result = $this->posting(store: $store)->post($batch, $report);

		$this->assertTrue($result['failed']);
		$this->assertSame(['posting-refused'], self::codes($result['findings']));

	}//end testARemovalThatFailsIsLoggedAndTheRefusalStands()

	/**
	 * A reversal whose reversing entry the engine refuses removes that entry and says why.
	 *
	 * @return void
	 */
	public function testARefusedReversalRemovesItsEntryAndSaysWhy(): void {
		[$batch, $report] = $this->batch();
		$posted = $this->posting()->post($batch, $report);
		$this->assertFalse($posted['failed']);
		$batch['postingRefs'] = $posted['postingRefs'];
		$this->engineRefuses  = true;

		$result = $this->posting()->reverse($batch);

		$this->assertNull($result['reversalRefs']['reversingJournalId']);
		$this->assertSame(['reversal-refused'], self::codes($result['findings']));
		$this->assertSame('The import was not reversed: the period is closed', $result['findings'][0]['message']);
		$this->assertCount(1, $this->store->setSchema('JournalEntry')->findAllRows(), 'only the opening entry remains');

	}//end testARefusedReversalRemovesItsEntryAndSaysWhy()

	/**
	 * A reversal whose opening entry is gone writes nothing and names the missing entry.
	 *
	 * @return void
	 */
	public function testAReversalWithoutItsOpeningEntryNamesIt(): void {
		[$batch] = $this->batch();
		$batch['postingRefs'] = ['openingJournalId' => 'je-gone', 'masterIds' => []];

		$result = $this->posting()->reverse($batch);

		$this->assertSame(['reversal-refused'], self::codes($result['findings']));
		$this->assertSame('The import was not reversed: its opening entry je-gone cannot be found.', $result['findings'][0]['message']);
		$this->assertSame([], $this->store->setSchema('JournalEntry')->findAllRows());
		$this->assertSame([], $this->ran);

	}//end testAReversalWithoutItsOpeningEntryNamesIt()

	/**
	 * An opening entry the register saves without an id refuses the post,
	 * naming the entry, and runs no transition.
	 *
	 * @return void
	 */
	public function testAnEntrySavedWithoutAnIdRefusesThePost(): void {
		$store = new class(['JournalEntry' => [], 'CustomerMaster' => []]) extends InMemoryObjectServiceStub {
			/**
			 * Saves nothing and answers an object without an id.
			 *
			 * @param array $object The object.
			 * @param mixed ...$rest The other arguments.
			 *
			 * @return ObjectEntityInterface
			 */
			public function saveObject(
				array $object,
				ObjectSaveOptions|PublishedObjectSaveOptions $options = new ObjectSaveOptions(),
				bool $_rbac = true,
				bool $_multitenancy = true
			): ObjectEntityInterface {
				$extend = $options->extend ?? [];
				$register = $options->target->register;
				$schema = $options->target->schema;
				$uuid = $options->uuid;
				$silent = $options->policy->silent ?? false;
				$_validation = $options->policy->validation ?? true;
				$uploadedFiles = $options->uploadedFiles;
				$currentUser = $options->actor->currentUser;
				$failIfExists = $options->policy->failIfExists ?? false;
				return new ObjectEntityStub(payload: ['journalNumber' => (string)($object['journalNumber'] ?? '')]);
			}
		};
		[$batch, $report] = $this->batch();

		$result = $this->posting(store: $store)->post($batch, $report);

		$this->assertTrue($result['failed']);
		$this->assertSame(['posting-refused'], self::codes($result['findings']));
		$this->assertMatchesRegularExpression('/^The import was not posted: the JournalEntry \S+ was not saved\.$/', $result['findings'][0]['message']);
		$this->assertSame([], $this->ran);

	}//end testAnEntrySavedWithoutAnIdRefusesThePost()

	/**
	 * An accounting-source batch for 2026-11 with one customer.
	 *
	 * @param float $amount The opening amount at the source.
	 *
	 * @return array{0: array<string,mixed>, 1: array<string,mixed>} The batch and its dry run report.
	 */
	private function pulledBatch(float $amount = 500.0): array {
		$relation = ['type' => 'C', 'name' => 'Mail BV', 'email' => 'info@example.org', 'code' => 'C-1', 'sourceRef' => 'eboekhouden:adm:relation:1042'];
		[$batch, $report] = $this->batch([$relation]);
		$batch = array_merge(
			$batch,
			['sourceKind' => 'accounting-source', 'sourceConnection' => 'eboekhouden', 'periodFrom' => '2026-11-01', 'periodTo' => '2026-11-30']
		);
		$report['openingJournal']['lines'][0]['debit']  = $amount;
		$report['openingJournal']['lines'][1]['credit'] = $amount;

		return [$batch, $report];

	}//end pulledBatch()

	/**
	 * A pulled batch stamps what it writes with the source reference and hash.
	 *
	 * @return void
	 */
	public function testAPulledBatchStampsItsRecordsWithTheSourceReference(): void {
		[$batch, $report] = $this->pulledBatch();

		$result = $this->posting()->post($batch, $report);

		$this->assertFalse($result['failed']);
		$customer = $this->store->setSchema('CustomerMaster')->findAllRows()[0];
		$entry    = $this->store->setSchema('JournalEntry')->findAllRows()[0];
		$this->assertSame('eboekhouden:adm:relation:1042', $customer['sourceRef']);
		$this->assertSame('eboekhouden:opening:2026-11-01', $entry['sourceRef']);
		$this->assertSame(64, strlen($customer['sourceHash']));
		$this->assertSame([], self::codes($result['findings']));

	}//end testAPulledBatchStampsItsRecordsWithTheSourceReference()

	/**
	 * REQ-AIM-012: a re-run with unchanged source data books nothing new and says so.
	 *
	 * @return void
	 */
	public function testARerunBooksNothingNew(): void {
		[$batch, $report] = $this->pulledBatch();
		$this->assertFalse($this->posting()->post($batch, $report)['failed']);
		$this->ran = [];

		$batch['id'] = 'batch-2';
		$result      = $this->posting()->post($batch, $report);

		$this->assertFalse($result['failed']);
		$this->assertCount(1, $this->store->setSchema('CustomerMaster')->findAllRows());
		$this->assertCount(1, $this->store->setSchema('JournalEntry')->findAllRows());
		$this->assertSame([], $this->ran);
		$this->assertSame([], $result['postingRefs']['masterIds']);
		$this->assertNull($result['postingRefs']['openingJournalId']);
		$this->assertCount(2, $result['postingRefs']['alreadyBooked']);
		$this->assertSame(['already-booked'], self::codes($result['findings']));
		$this->assertSame('Every record of this pull was already booked; nothing was written.', $result['findings'][0]['message']);

	}//end testARerunBooksNothingNew()

	/**
	 * REQ-AIM-012: a record whose amount changed at the source is reported, not overwritten.
	 *
	 * @return void
	 */
	public function testAnEditedSourceRecordIsReportedNotOverwritten(): void {
		[$batch, $report] = $this->pulledBatch();
		$this->assertFalse($this->posting()->post($batch, $report)['failed']);
		$booked = $this->store->setSchema('JournalEntry')->findAllRows()[0];

		[$batch, $report] = $this->pulledBatch(amount: 750.0);
		$batch['id'] = 'batch-2';
		$result      = $this->posting()->post($batch, $report);

		$this->assertFalse($result['failed']);
		$entries = $this->store->setSchema('JournalEntry')->findAllRows();
		$this->assertCount(1, $entries);
		$this->assertSame($booked, $entries[0]);
		$this->assertSame(
			[['schema' => 'JournalEntry', 'id' => $booked['id'], 'sourceRef' => 'eboekhouden:opening:2026-11-01']],
			$result['postingRefs']['changedAtSource']
		);
		$this->assertSame(['changed-at-source', 'already-booked'], self::codes($result['findings']));
		$this->assertSame(
			'eboekhouden:opening:2026-11-01 changed at the source after it was booked; the booked JournalEntry was not overwritten.',
			$result['findings'][0]['message']
		);
		$this->assertSame('One record was already booked from this source and was not written again.', $result['findings'][1]['message']);

	}//end testAnEditedSourceRecordIsReportedNotOverwritten()

	/**
	 * Several records already booked beside a changed one are counted in the finding.
	 *
	 * @return void
	 */
	public function testSeveralAlreadyBookedRecordsAreCounted(): void {
		$relations = [
			['type' => 'C', 'name' => 'Mail BV', 'email' => 'info@example.org', 'code' => 'C-1', 'sourceRef' => 'eboekhouden:adm:relation:1042'],
			['type' => 'C', 'name' => 'Post BV', 'email' => 'post@example.org', 'code' => 'C-2', 'sourceRef' => 'eboekhouden:adm:relation:1043'],
		];
		[$batch, $report] = $this->pulledBatch();
		$batch['stagingPayload']['relations'] = $relations;
		$this->assertFalse($this->posting()->post($batch, $report)['failed']);

		[$batch, $report] = $this->pulledBatch(amount: 750.0);
		$batch['stagingPayload']['relations'] = $relations;
		$batch['id'] = 'batch-2';
		$result      = $this->posting()->post($batch, $report);

		$this->assertFalse($result['failed']);
		$this->assertCount(2, $result['postingRefs']['alreadyBooked']);
		$this->assertSame(['changed-at-source', 'already-booked'], self::codes($result['findings']));
		$this->assertSame('2 records were already booked from this source and were not written again.', $result['findings'][1]['message']);

	}//end testSeveralAlreadyBookedRecordsAreCounted()

	/**
	 * A file import is never stamped, so a second post of it behaves as before.
	 *
	 * @return void
	 */
	public function testAFileImportIsNotStamped(): void {
		[$batch, $report] = $this->batch([['type' => 'C', 'name' => 'Mail BV', 'email' => 'info@example.org', 'code' => 'C-1']]);

		$this->posting()->post($batch, $report);

		$customer = $this->store->setSchema('CustomerMaster')->findAllRows()[0];
		$this->assertArrayNotHasKey('sourceRef', $customer);
		$this->assertArrayNotHasKey('sourceRef', $this->store->setSchema('JournalEntry')->findAllRows()[0]);

	}//end testAFileImportIsNotStamped()

	/**
	 * A pulled batch whose one transaction carries an invoice-sent booking, and a linked sales VAT code.
	 *
	 * @return array{0: array<string,mixed>, 1: array<string,mixed>} The batch and its dry run report.
	 */
	private function bookedBatch(): array {
		$this->books = true;
		$this->store = new InMemoryObjectServiceStub(
			[
				'JournalEntry'   => [],
				'CustomerMaster' => [],
				'VatCode'        => [
					['code' => 'high-sales', 'rate' => 21, 'direction' => 'output', 'ledgerId' => null],
					['code' => 'high-sales', 'rate' => 21, 'direction' => 'output', 'ledgerId' => 'src:ledger:1500', 'administrationId' => 'adm-1'],
				],
			]
		);
		[$batch, $report] = $this->pulledBatch();
		$batch['scope']   = ['openingBalance' => false, 'relations' => false];
		$batch['mappings'] = [
			['sourceCode' => '1300', 'targetAccount' => '1300'],
			['sourceCode' => '8000', 'targetAccount' => '8000'],
			['sourceCode' => '1500', 'targetAccount' => '1510'],
		];
		$batch['stagingPayload']['ledgerAccounts'] = [
			['code' => '1300', 'sourceRef' => 'src:ledger:1300'],
			['code' => '8000', 'sourceRef' => 'src:ledger:8000'],
			['code' => '1500', 'sourceRef' => 'src:ledger:1500'],
		];
		$batch['stagingPayload']['journals'] = [[
			'journalId'    => 'memo',
			'transactions' => [[
				'transactionId' => '42',
				'date'          => '2026-11-03',
				'description'   => 'Invoice 2026-001',
				'sourceRef'     => 'src:adm:mutation:42',
				'hash'          => str_repeat('a', 64),
				'booking'       => [
					'type'         => 2,
					'mainLedgerId' => 'src:ledger:1300',
					'inExVat'      => 'ex',
					'lines'        => [['ledgerId' => 'src:ledger:8000', 'amount' => 10000, 'vatCode' => 'high-sales']],
				],
			]],
		]];

		return [$batch, $report];

	}//end bookedBatch()

	/**
	 * REQ-LBT-007: a staged booking is posted as a balanced entry with its VAT line, stamped with its source reference.
	 *
	 * @return void
	 */
	public function testAStagedBookingIsPostedAsABalancedEntry(): void {
		[$batch, $report] = $this->bookedBatch();

		$result = $this->posting()->post($batch, $report);

		$this->assertFalse($result['failed']);
		$entries = $this->store->setSchema('JournalEntry')->findAllRows();
		$this->assertCount(1, $entries);
		$this->assertSame('src:adm:mutation:42', $entries[0]['sourceRef']);
		$this->assertSame(['8000', '1510', '1300'], array_column($entries[0]['lines'], 'accountNumber'));
		$this->assertSame([100.0, 21.0, 121.0], array_column($entries[0]['lines'], 'amount'));
		$this->assertCount(1, $result['postingRefs']['bookingJournalIds']);
		$this->assertSame([$result['postingRefs']['bookingJournalIds'][0] . ':postDirect'], $this->ran);

	}//end testAStagedBookingIsPostedAsABalancedEntry()

	/**
	 * REQ-LBT-007: posting the same source mutation again books nothing new.
	 *
	 * @return void
	 */
	public function testAStagedBookingIsIdempotentPerSourceRef(): void {
		[$batch, $report] = $this->bookedBatch();
		$this->assertFalse($this->posting()->post($batch, $report)['failed']);

		$batch['id'] = 'batch-2';
		$result      = $this->posting()->post($batch, $report);

		$this->assertCount(1, $this->store->setSchema('JournalEntry')->findAllRows());
		$this->assertSame([], $result['postingRefs']['bookingJournalIds']);
		$this->assertSame(['already-booked'], self::codes($result['findings']));

	}//end testAStagedBookingIsIdempotentPerSourceRef()

	/**
	 * Transactions out of scope book nothing, even with a booking builder.
	 *
	 * @return void
	 */
	public function testTransactionsOutOfScopeBookNothing(): void {
		[$batch, $report] = $this->bookedBatch();
		$batch['scope']['transactions'] = false;

		$result = $this->posting()->post($batch, $report);

		$this->assertSame([], $this->store->setSchema('JournalEntry')->findAllRows());
		$this->assertSame([], $result['postingRefs']['bookingJournalIds']);

	}//end testTransactionsOutOfScopeBookNothing()

	/**
	 * Reversing a batch also reverses its booking entries, each with its own reversing entry.
	 *
	 * @return void
	 */
	public function testAReversalAlsoReversesTheBookingEntries(): void {
		[$batch, $report] = $this->bookedBatch();
		$posted = $this->posting()->post($batch, $report);
		$batch['postingRefs'] = $posted['postingRefs'];

		$result = $this->posting()->reverse($batch);

		$this->assertSame([], $result['findings']);
		$this->assertCount(1, $result['reversalRefs']['reversingBookingIds']);
		$entries   = array_column($this->store->setSchema('JournalEntry')->findAllRows(), null, 'id');
		$reversing = $entries[$result['reversalRefs']['reversingBookingIds'][0]];
		$this->assertSame(['debit', 'debit', 'credit'], array_column($reversing['lines'], 'side'));
		$this->assertStringStartsWith('IMP-R-', $reversing['journalNumber']);
		$this->assertStringStartsWith('Reversal of IMP-', $reversing['lines'][0]['description']);

	}//end testAReversalAlsoReversesTheBookingEntries()

	/**
	 * A reversal whose booking entry is gone names the missing entry.
	 *
	 * @return void
	 */
	public function testAReversalWithoutItsBookingEntryNamesIt(): void {
		[$batch] = $this->batch();
		$batch['postingRefs'] = ['openingJournalId' => null, 'bookingJournalIds' => ['je-gone'], 'masterIds' => []];

		$result = $this->posting()->reverse($batch);

		$this->assertSame('The import was not reversed: its booking entry je-gone cannot be found.', $result['findings'][0]['message']);

	}//end testAReversalWithoutItsBookingEntryNamesIt()
}//end class
