<?php

/**
 * Import Posting
 *
 * The writes of a posted import and of its reversal: the customers first, then
 * the opening entry, saved as a draft and posted through the JournalEntry
 * lifecycle so the booking guards and the materialised GLTransaction apply.
 * A write the register or the books refuse stops the post, removes what this
 * post wrote, and comes back as an error finding: a post never reads `posted`
 * with nothing written.
 *
 * @category Service
 * @package  OCA\Shillinq\Service\Import
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-24-platform-administration-import/specs/administration-import-migration/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service\Import;

use DomainException;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCA\Shillinq\Service\Lifecycle\ObjectTransitionRunner;
use OCA\Shillinq\Service\RegisterLocation;
use OCA\Shillinq\Util\ObjectIdentifier;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Writes and unwinds the opening entry and customers of an import.
 *
 * @spec openspec/changes/archive/2026-11-24-platform-administration-import/specs/administration-import-migration/spec.md
 */
class ImportPosting {

	/**
	 * The posting refs before anything is written.
	 */
	private const EMPTY_REFS = [
		'openingJournalId'  => null,
		'bookingJournalIds' => [],
		'masterIds'         => [],
		'linkedMasterIds'   => [],
		'alreadyBooked'     => [],
		'changedAtSource'   => [],
	];

	/**
	 * Constructor.
	 *
	 * @param ObjectServiceInterface $objectService The register.
	 * @param ObjectTransitionRunner $transitions   Posts journal entries through their lifecycle.
	 * @param ImportPostingPayloads  $payloads      Builds the records.
	 * @param RegisterLocation        $registerLocation Where the register lives (slug + OpenRegister availability).
	 * @param LoggerInterface        $logger        Refusal diagnostics.
	 * @param SourceRefLedger|null   $sourceRefs    What an accounting-source pull already booked.
	 * @param ImportBookingEntries|null $bookings   The entries of the staged bookings; null books none.
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
		private readonly ObjectTransitionRunner $transitions,
		private readonly ImportPostingPayloads $payloads,
		private readonly RegisterLocation $registerLocation,
		private readonly LoggerInterface $logger,
		?SourceRefLedger $sourceRefs = null,
		private readonly ?ImportBookingEntries $bookings = null,
	) {
		$this->sourceRefs = ($sourceRefs ?? new SourceRefLedger());
	}//end __construct()

	/**
	 * What an accounting-source pull already booked.
	 *
	 * @var SourceRefLedger
	 */
	private readonly SourceRefLedger $sourceRefs;

	/**
	 * Write the customers and post the opening entry.
	 *
	 * @param array<string,mixed> $batch  The batch (stagingPayload with relations).
	 * @param array<string,mixed> $report The dry-run report of the batch.
	 *
	 * @return array{failed:bool,postingRefs:array<string,mixed>|null,findings:array<int,array<string,mixed>>}
	 *
	 * @spec openspec/changes/archive/2026-11-24-platform-administration-import/specs/administration-import-migration/spec.md
	 */
	public function post(array $batch, array $report): array {
		$findings = [];
		$openItems = count(($report['arOpenItems'] ?? [])) + count(($report['apOpenItems'] ?? []));
		if ($openItems > 0) {
			return $this->failed(
				code: 'open-items-not-supported',
				message: 'The import holds open items, and the import cannot write open items yet. Remove them from the batch and run the dry-run again.',
				findings: $findings
			);
		}

		$entry     = null;
		$customers = [];
		try {
			if ($this->inScope(batch: $batch, part: 'openingBalance') === true) {
				$entry = $this->stampedOpeningEntry(batch: $batch, journal: (array)($report['openingJournal'] ?? []));
			}

			if ($this->inScope(batch: $batch, part: 'relations') === true) {
				$customers = $this->customers(batch: $batch, findings: $findings);
			}
		} catch (DomainException $e) {
			return $this->failed(code: 'posting-refused', message: $e->getMessage(), findings: $findings);
		}

		$posting = $this->withBookings(posting: ['customers' => $customers, 'entry' => $entry, 'findings' => $findings], batch: $batch);

		return $this->writePosting(posting: $posting, findings: $posting['findings']);

	}//end post()

	/**
	 * Add the no-opening-balance warning when the opening balance is in scope but absent.
	 *
	 * @param array<int,array<string,mixed>> $findings The findings so far.
	 * @param array<string,mixed>|null $entry The opening entry, or null.
	 * @param array<string,mixed> $batch The batch.
	 *
	 * @return array<int,array<string,mixed>> The findings.
	 *
	 * @spec openspec/changes/archive/2026-11-24-platform-administration-import/specs/administration-import-migration/spec.md
	 */
	private function withMissingOpeningBalance(array $findings, array|null $entry, array $batch): array {
		if ($entry === null && $this->inScope(batch: $batch, part: 'openingBalance') === true) {
			$findings[] = $this->finding(
				severity: ImportPipelineService::SEVERITY_WARNING,
				code: 'no-opening-balance',
				message: 'The auditfile holds no opening balance to book.'
			);
		}

		return $findings;
	}//end withMissingOpeningBalance()

	/**
	 * Write the customers and post the opening entry, removing what was written when that is refused.
	 *
	 * @param array<string,mixed>            $posting  The customers, the opening entry (or null) and the booking entries.
	 * @param array<int,array<string,mixed>> $findings The findings.
	 *
	 * @return array{failed:bool,postingRefs:array<string,mixed>|null,findings:array<int,array<string,mixed>>}
	 *
	 * @spec openspec/changes/archive/2026-11-24-platform-administration-import/specs/administration-import-migration/spec.md
	 */
	private function writePosting(array $posting, array $findings): array {
		$refs = self::EMPTY_REFS;
		try {
			$this->writeCustomers(customers: $posting['customers'], refs: $refs);
			$this->writeOpening(entry: $posting['entry'], refs: $refs);
			$this->writeBookings(entries: $posting['bookings'], refs: $refs);
		} catch (Throwable $e) {
			$this->logger->warning('ImportPosting: post refused, removing what it wrote', ['exception' => $e->getMessage()]);
			$this->remove(schema: 'JournalEntry', ids: array_filter(array_merge([$refs['openingJournalId']], $refs['bookingJournalIds'])));
			$this->remove(schema: 'CustomerMaster', ids: $refs['masterIds']);
			return $this->failed(code: 'posting-refused', message: sprintf('The import was not posted: %s', $e->getMessage()), findings: $findings);
		}

		return ['failed' => false, 'postingRefs' => $refs, 'findings' => array_merge($findings, $this->sourceFindings(refs: $refs))];
	}//end writePosting()

	/**
	 * The posting with the missing-opening-balance warning and the staged bookings' entries and findings added.
	 *
	 * @param array<string,mixed> $posting The customers, the opening entry (or null) and the findings so far.
	 * @param array<string,mixed> $batch   The batch.
	 *
	 * @return array<string,mixed> The posting with `bookings` set and `findings` extended.
	 *
	 * @spec openspec/changes/ledger-booking-types/tasks.md#task-5
	 */
	private function withBookings(array $posting, array $batch): array {
		$findings = $this->withMissingOpeningBalance(findings: $posting['findings'], entry: $posting['entry'], batch: $batch);
		$booked   = $this->bookingEntries(batch: $batch);

		$posting['bookings'] = $booked['entries'];
		$posting['findings'] = array_merge($findings, $booked['findings']);
		return $posting;
	}//end withBookings()

	/**
	 * Save and post the opening entry unless there is none or it is already booked.
	 *
	 * @param array<string,mixed>|null $entry The opening entry, or null.
	 * @param array<string,mixed>      $refs  The posting refs (by reference).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-24-platform-administration-import/specs/administration-import-migration/spec.md
	 */
	private function writeOpening(array|null $entry, array &$refs): void {
		if ($entry === null || $this->isBooked(subject: ['schema' => 'JournalEntry', 'record' => $entry], refs: $refs) === true) {
			return;
		}

		$refs['openingJournalId'] = $this->save(schema: 'JournalEntry', record: $entry, name: (string)$entry['journalNumber']);
		$this->transitions->run(objectId: $refs['openingJournalId'], action: 'postDirect');
	}//end writeOpening()

	/**
	 * The entries of the staged bookings and their findings; none when no booking builder is wired or transactions are out of scope.
	 *
	 * @param array<string,mixed> $batch The batch.
	 *
	 * @return array{entries:list<array<string,mixed>>,findings:list<array<string,mixed>>}
	 *
	 * @spec openspec/changes/ledger-booking-types/tasks.md#task-5
	 */
	private function bookingEntries(array $batch): array {
		if ($this->bookings === null || $this->inScope(batch: $batch, part: 'transactions') === false) {
			return ['entries' => [], 'findings' => []];
		}

		return $this->bookings->entries(batch: $batch);
	}//end bookingEntries()

	/**
	 * Save and post each booking entry that is not already booked from the same source reference.
	 *
	 * @param list<array<string,mixed>> $entries The booking entries.
	 * @param array<string,mixed>       $refs    The posting refs (by reference).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/ledger-booking-types/tasks.md#task-5
	 */
	private function writeBookings(array $entries, array &$refs): void {
		foreach ($entries as $entry) {
			if ($this->isBooked(subject: ['schema' => 'JournalEntry', 'record' => $entry], refs: $refs) === false) {
				$id = $this->save(schema: 'JournalEntry', record: $entry, name: (string)$entry['journalNumber']);
				$refs['bookingJournalIds'][] = $id;
				$this->transitions->run(objectId: $id, action: 'postDirect');
			}
		}
	}//end writeBookings()

	/**
	 * Post the reversing entries of the opening and booking entries, and remove the customers the import wrote.
	 *
	 * @param array<string,mixed> $batch The posted batch with its postingRefs.
	 *
	 * @return array{reversalRefs:array<string,mixed>,findings:array<int,array<string,mixed>>}
	 *
	 * @spec openspec/changes/archive/2026-11-24-platform-administration-import/specs/administration-import-migration/spec.md
	 */
	public function reverse(array $batch): array {
		$refs      = (array)($batch['postingRefs'] ?? []);
		$reversal  = ['reversingJournalId' => null, 'reversingBookingIds' => [], 'deletedMasterIds' => []];
		try {
			$reversal = $this->withReversedEntries(batch: $batch, reversal: $reversal);
			foreach ((array)($refs['masterIds'] ?? []) as $masterId) {
				$this->scoped(schema: 'CustomerMaster')->deleteObject(new ObjectDeletion(uuid: (string)$masterId));
				$reversal['deletedMasterIds'][] = (string)$masterId;
			}
		} catch (Throwable $e) {
			$this->logger->warning('ImportPosting: reversal refused', ['exception' => $e->getMessage()]);
			return [
				'reversalRefs' => $reversal,
				'findings' => [
					$this->finding(
						severity: ImportPipelineService::SEVERITY_ERROR,
						code: 'reversal-refused',
						message: sprintf('The import was not reversed: %s', $e->getMessage())
					),
				],
			];
		}//end try

		return ['reversalRefs' => $reversal, 'findings' => []];

	}//end reverse()

	/**
	 * The reversal with the opening entry and every booking entry reversed.
	 *
	 * @param array<string,mixed> $batch    The posted batch with its postingRefs.
	 * @param array<string,mixed> $reversal The reversal refs so far.
	 *
	 * @return array<string,mixed>
	 *
	 * @throws DomainException When an entry to reverse is gone.
	 *
	 * @spec openspec/changes/ledger-booking-types/tasks.md#task-5
	 */
	private function withReversedEntries(array $batch, array $reversal): array {
		$refs      = (array)($batch['postingRefs'] ?? []);
		$openingId = (string)($refs['openingJournalId'] ?? '');
		if ($openingId !== '') {
			$reversal['reversingJournalId'] = $this->postReversal(batch: $batch, openingId: $openingId);
		}

		foreach ((array)($refs['bookingJournalIds'] ?? []) as $bookingId) {
			$reversal['reversingBookingIds'][] = $this->postBookingReversal(batch: $batch, bookingId: (string)$bookingId);
		}

		return $reversal;
	}//end withReversedEntries()

	/**
	 * Save and post the reversing entry of the opening entry.
	 *
	 * @param array<string,mixed> $batch     The batch.
	 * @param string              $openingId The opening entry id.
	 *
	 * @return string The reversing entry id.
	 *
	 * @throws DomainException When the opening entry is gone.
	 */
	private function postReversal(array $batch, string $openingId): string {
		$opening = $this->journalEntry(id: $openingId, role: 'opening entry');

		return $this->postReversing(reversing: $this->payloads->reversingEntry(batch: $batch, opening: $opening));

	}//end postReversal()

	/**
	 * Save and post the reversing entry of one booking entry the import posted.
	 *
	 * @param array<string,mixed> $batch     The batch.
	 * @param string              $bookingId The booking entry id.
	 *
	 * @return string The reversing entry id.
	 *
	 * @throws DomainException When the booking entry is gone.
	 *
	 * @spec openspec/changes/ledger-booking-types/tasks.md#task-5
	 */
	private function postBookingReversal(array $batch, string $bookingId): string {
		$booking   = $this->journalEntry(id: $bookingId, role: 'booking entry');
		$number    = (string)($booking['journalNumber'] ?? $bookingId);
		$reversing = $this->payloads->reversingEntry(batch: $batch, opening: $booking);
		$reversing['journalNumber'] = 'IMP-R-' . substr(hash('sha256', $number), 0, 12);
		foreach (array_keys($reversing['lines']) as $index) {
			$reversing['lines'][$index]['description'] = sprintf('Reversal of %s', $number);
		}

		return $this->postReversing(reversing: $reversing);

	}//end postBookingReversal()

	/**
	 * A journal entry the import posted, by id.
	 *
	 * @param string $id   The entry id.
	 * @param string $role What the entry is, for the refusal.
	 *
	 * @return array<string,mixed>
	 *
	 * @throws DomainException When the entry is gone.
	 */
	private function journalEntry(string $id, string $role): array {
		$entry = ObjectIdentifier::recordWithId(candidate: ObjectIdentifier::findScoped(scoped: $this->scoped(schema: 'JournalEntry'), id: $id));
		if ($entry === null) {
			throw new DomainException(sprintf('its %s %s cannot be found.', $role, $id));
		}

		return $entry;

	}//end journalEntry()

	/**
	 * Save and post a reversing entry, removing it when the post is refused.
	 *
	 * @param array<string,mixed> $reversing The reversing entry.
	 *
	 * @return string The reversing entry id.
	 */
	private function postReversing(array $reversing): string {
		$reversingId = $this->save(schema: 'JournalEntry', record: $reversing, name: (string)$reversing['journalNumber']);
		try {
			$this->transitions->run(objectId: $reversingId, action: 'postDirect');
		} catch (Throwable $e) {
			$this->remove(schema: 'JournalEntry', ids: [$reversingId]);
			throw $e;
		}

		return $reversingId;

	}//end postReversing()

	/**
	 * The CustomerMaster payloads of the staged customers; the rest as warnings.
	 *
	 * @param array<string,mixed>            $batch    The batch.
	 * @param array<int,array<string,mixed>> $findings Findings (by reference).
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function customers(array $batch, array &$findings): array {
		$customers = [];
		$suppliers = 0;
		foreach ((array)($batch['stagingPayload']['relations'] ?? []) as $relation) {
			if ($this->payloads->isCustomer(relation: $relation) === false) {
				$suppliers++;
				continue;
			}

			$customer = $this->stampedCustomer(batch: $batch, relation: $relation);
			if ($customer === null) {
				$findings[] = $this->finding(
					severity: ImportPipelineService::SEVERITY_WARNING,
					code: 'customer-without-email',
					message: sprintf('The customer %s has no email address and was not imported.', (string)($relation['name'] ?? ''))
				);
				continue;
			}

			$customers[] = $customer;
		}

		if ($suppliers > 0) {
			$findings[] = $this->finding(
				severity: ImportPipelineService::SEVERITY_WARNING,
				code: 'supplier-not-imported',
				message: sprintf('%d relations are not customers and were not imported: there is no supplier record to write them to.', $suppliers)
			);
		}

		return $customers;

	}//end customers()

	/**
	 * The CustomerMaster payload of a relation, stamped with its source reference when the batch is a pull.
	 *
	 * @param array<string,mixed> $batch    The batch.
	 * @param array<string,mixed> $relation The staged relation.
	 *
	 * @return array<string,mixed>|null Null when the relation has no email address.
	 */
	private function stampedCustomer(array $batch, array $relation): ?array {
		$customer  = $this->payloads->customer(relation: $relation, administrationId: (string)($batch['administrationId'] ?? ''));
		$part      = ['kind' => 'relation', 'id' => (string)($relation['code'] ?? ''), 'given' => (string)($relation['sourceRef'] ?? '')];
		$reference = $this->sourceRefs->reference(batch: $batch, part: $part);
		if ($customer === null || $reference === null) {
			return $customer;
		}

		return $this->sourceRefs->stamp(record: $customer, origin: ['reference' => $reference, 'content' => $relation]);

	}//end stampedCustomer()

	/**
	 * The opening entry, stamped with its source reference when the batch is an accounting-source pull.
	 *
	 * @param array<string,mixed> $batch   The batch.
	 * @param array<string,mixed> $journal The opening journal of the dry-run report.
	 *
	 * @return array<string,mixed>|null
	 */
	private function stampedOpeningEntry(array $batch, array $journal): ?array {
		$entry = $this->payloads->openingEntry(batch: $batch, journal: $journal);
		$period = (string)($batch['periodFrom'] ?? ($batch['migrationDate'] ?? ''));
		$reference = $this->sourceRefs->reference(batch: $batch, part: ['kind' => 'opening', 'id' => $period]);
		if ($entry === null || $reference === null) {
			return $entry;
		}

		return $this->sourceRefs->stamp(record: $entry, origin: ['reference' => $reference, 'content' => ($journal['lines'] ?? [])]);

	}//end stampedOpeningEntry()

	/**
	 * Whether a record's source reference is already booked; a booked or changed one is noted in the refs.
	 *
	 * @param array{schema:string,record:array<string,mixed>} $subject The schema and the payload.
	 * @param array<string,mixed>                            $refs    The posting refs (by reference).
	 *
	 * @return bool True when the record must not be written.
	 */
	private function isBooked(array $subject, array &$refs): bool {
		$found = $this->sourceRefs->classify(scoped: $this->scoped(schema: $subject['schema']), record: $subject['record']);
		if ($found['status'] === SourceRefLedger::STATUS_NEW) {
			return false;
		}

		$list = 'alreadyBooked';
		if ($found['status'] === SourceRefLedger::STATUS_CHANGED) {
			$list = 'changedAtSource';
		}

		$refs[$list][] = ['schema' => $subject['schema'], 'id' => $found['id'], 'sourceRef' => (string)$subject['record'][SourceRefLedger::REF]];

		return true;

	}//end isBooked()

	/**
	 * The findings of the records a pull did not write again.
	 *
	 * @param array<string,mixed> $refs The posting refs.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function sourceFindings(array $refs): array {
		$findings = [];
		foreach ($refs['changedAtSource'] as $changed) {
			$findings[] = $this->finding(
				severity: ImportPipelineService::SEVERITY_WARNING,
				code: 'changed-at-source',
				message: sprintf('%s changed at the source after it was booked; the booked %s was not overwritten.', $changed['sourceRef'], $changed['schema'])
			);
		}

		if ($refs['alreadyBooked'] !== []) {
			$message    = self::alreadyBookedMessage(refs: $refs);
			$findings[] = $this->finding(severity: ImportPipelineService::SEVERITY_WARNING, code: 'already-booked', message: $message);
		}

		return $findings;

	}//end sourceFindings()

	/**
	 * The text of the already-booked finding.
	 *
	 * @param array<string,mixed> $refs The posting refs; at least one record is already booked.
	 *
	 * @return string
	 */
	private static function alreadyBookedMessage(array $refs): string {
		if (self::wroteNothing(refs: $refs) === true) {
			return 'Every record of this pull was already booked; nothing was written.';
		}

		$booked = count($refs['alreadyBooked']);
		if ($booked === 1) {
			return 'One record was already booked from this source and was not written again.';
		}

		return sprintf('%d records were already booked from this source and were not written again.', $booked);

	}//end alreadyBookedMessage()

	/**
	 * Whether the pull wrote, linked or changed nothing.
	 *
	 * @param array<string,mixed> $refs The posting refs.
	 *
	 * @return bool
	 */
	private static function wroteNothing(array $refs): bool {
		$wroteJournals = $refs['openingJournalId'] !== null || ($refs['bookingJournalIds'] ?? []) !== [];

		return $refs['masterIds'] === [] && $refs['linkedMasterIds'] === [] && $wroteJournals === false && $refs['changedAtSource'] === [];

	}//end wroteNothing()

	/**
	 * Link each customer that exists, write the others.
	 *
	 * @param array<int,array<string,mixed>> $customers The payloads.
	 * @param array<string,mixed>            $refs      The posting refs (by reference).
	 *
	 * @return void
	 */
	private function writeCustomers(array $customers, array &$refs): void {
		foreach ($customers as $customer) {
			if ($this->isBooked(subject: ['schema' => 'CustomerMaster', 'record' => $customer], refs: $refs) === true) {
				continue;
			}

			$existing = $this->existingCustomer(customer: $customer);
			if ($existing !== null) {
				$refs['linkedMasterIds'][] = $existing;
				continue;
			}

			$refs['masterIds'][] = $this->save(schema: 'CustomerMaster', record: $customer, name: (string)$customer['customerId']);
		}

	}//end writeCustomers()

	/**
	 * The id of a customer of the administration with the same KvK number, VAT id or email.
	 *
	 * @param array<string,mixed> $customer The payload.
	 *
	 * @return string|null
	 */
	private function existingCustomer(array $customer): ?string {
		foreach (['kvkNumber', 'vatId', 'email'] as $key) {
			$value = (string)($customer[$key] ?? '');
			if ($value === '') {
				continue;
			}

			$rows = $this->scoped(schema: 'CustomerMaster')->findAll(
				['filters' => ['administrationId' => $customer['administrationId'], $key => $value], 'limit' => 1]
			);
			foreach ($rows as $row) {
				$record = ObjectIdentifier::recordWithId(candidate: $row);
				if ($record !== null) {
					return (string)$record['id'];
				}
			}
		}

		return null;

	}//end existingCustomer()

	/**
	 * Save a record and return its id.
	 *
	 * @param string              $schema The schema.
	 * @param array<string,mixed> $record The payload.
	 * @param string              $name   The record's business number, for the refusal.
	 *
	 * @return string The record id.
	 *
	 * @throws DomainException When the register returns no id.
	 */
	private function save(string $schema, array $record, string $name): string {
		$id = ObjectIdentifier::resolve(saved: $this->scoped(schema: $schema)->saveObject($record));
		if ($id === '') {
			throw new DomainException(sprintf('the %s %s was not saved.', $schema, $name));
		}

		return $id;

	}//end save()

	/**
	 * Remove what a refused post wrote; a failure here is logged, the refusal stands.
	 *
	 * @param string             $schema The schema.
	 * @param array<int,string>  $ids    The ids.
	 *
	 * @return void
	 */
	private function remove(string $schema, array $ids): void {
		foreach ($ids as $id) {
			try {
				$this->scoped(schema: $schema)->deleteObject(new ObjectDeletion(uuid: (string)$id));
			} catch (Throwable $e) {
				$this->logger->error(
					'ImportPosting: could not remove a record of a refused post',
					['schema' => $schema, 'id' => $id, 'exception' => $e->getMessage()]
				);
			}
		}

	}//end remove()

	/**
	 * Whether the batch's scope includes a part; a part the scope does not name is included.
	 *
	 * @param array<string,mixed> $batch The batch.
	 * @param string              $part  openingBalance or relations.
	 *
	 * @return bool
	 */
	private function inScope(array $batch, string $part): bool {
		return (($batch['scope'][$part] ?? true) !== false);

	}//end inScope()

	/**
	 * The register scoped to a schema.
	 *
	 * @param string $schema The schema.
	 *
	 * @return ObjectServiceInterface
	 */
	private function scoped(string $schema): ObjectServiceInterface {
		return $this->objectService->setRegister($this->registerLocation->getRegisterSlug())->setSchema($schema);

	}//end scoped()

	/**
	 * A failed post: the findings so far plus the error.
	 *
	 * @param string                         $code     The error code.
	 * @param string                         $message  The error message.
	 * @param array<int,array<string,mixed>> $findings The findings so far.
	 *
	 * @return array{failed:bool,postingRefs:null,findings:array<int,array<string,mixed>>}
	 */
	private function failed(string $code, string $message, array $findings): array {
		$findings[] = $this->finding(severity: ImportPipelineService::SEVERITY_ERROR, code: $code, message: $message);

		return ['failed' => true, 'postingRefs' => null, 'findings' => $findings];

	}//end failed()

	/**
	 * One finding.
	 *
	 * @param string $severity error or warning.
	 * @param string $code     The code.
	 * @param string $message  The message.
	 *
	 * @return array<string,mixed>
	 */
	private function finding(string $severity, string $code, string $message): array {
		return ['severity' => $severity, 'code' => $code, 'message' => $message, 'context' => []];

	}//end finding()
}//end class
