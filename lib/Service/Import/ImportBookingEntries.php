<?php

/**
 * Shillinq ImportBookingEntries
 *
 * The journal entries an import books from the staged transactions that carry a booking (REQ-LBT-007).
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
 * @spec openspec/changes/ledger-booking-types/tasks.md#task-5
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service\Import;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Shillinq\Service\Ledger\Booking\BookingJournal;
use OCA\Shillinq\Service\Ledger\Booking\StagedBookings;
use OCA\Shillinq\Service\Ledger\Booking\VatCodeTable;
use OCA\Shillinq\Service\RegisterLocation;

/**
 * Builds the journal entries of a batch's staged bookings, with the administration's VAT codes.
 *
 * Each entry carries the transaction's source reference and hash, so a second post of the
 * same source mutation is recognised as already booked (idempotent per sourceRef).
 *
 * @spec openspec/changes/ledger-booking-types/specs/bookkeeping-journal-entries/spec.md
 *
 * @SuppressWarnings(PHPMD.StaticAccess) VatCodeTable and LedgerAccountIndex are pure value builders.
 */
class ImportBookingEntries {

	/**
	 * Constructor.
	 *
	 * @param ObjectServiceInterface $objectService    The register.
	 * @param RegisterLocation       $registerLocation Where the register lives.
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
		private readonly RegisterLocation $registerLocation,
	) {
	}//end __construct()

	/**
	 * The batch's booking entries, ready to save, and the findings of the bookings that could not book.
	 *
	 * @param array<string,mixed> $batch The ImportBatch object data.
	 *
	 * @return array{entries:list<array<string,mixed>>,findings:list<array<string,mixed>>}
	 *
	 * @spec openspec/changes/ledger-booking-types/specs/bookkeeping-journal-entries/spec.md
	 */
	public function entries(array $batch): array {
		$codes  = VatCodeTable::fromObjects(objects: $this->vatCodeObjects(batch: $batch));
		$journal = new BookingJournal(vatCodes: $codes['codes']);
		$staged  = new StagedBookings(journal: $journal, accounts: LedgerAccountIndex::fromBatch(batch: $batch));
		$result = $staged->entries(staging: (array) ($batch['stagingPayload'] ?? []));
		$ledger = new SourceRefLedger();
		foreach ($result['entries'] as $index => $entry) {
			$origin = ['reference' => $entry['sourceRef'], 'content' => $entry];
			$result['entries'][$index] = $ledger->stamp(record: self::record(batch: $batch, entry: $entry), origin: $origin);
		}

		return $result;
	}//end entries()

	/**
	 * The VAT code objects that apply to the batch's administration: the shared defaults first, then its own.
	 *
	 * @param array<string,mixed> $batch The ImportBatch object data.
	 *
	 * @return list<array<string,mixed>>
	 */
	private function vatCodeObjects(array $batch): array {
		$administration = (string) ($batch['administrationId'] ?? '');
		$shared         = [];
		$own            = [];
		foreach ($this->scoped()->findAll(['limit' => 1000]) as $row) {
			$object = self::toArray(row: $row);
			$owner  = (string) ($object['administrationId'] ?? '');
			if ($owner === '') {
				$shared[] = $object;
			} else if ($owner === $administration) {
				$own[] = $object;
			}
		}

		return array_merge($shared, $own);
	}//end vatCodeObjects()

	/**
	 * A register row as an array.
	 *
	 * @param mixed $row The row: an array or an entity with jsonSerialize.
	 *
	 * @return array<string,mixed>
	 */
	private static function toArray(mixed $row): array {
		if (is_object($row) === true && method_exists($row, 'jsonSerialize') === true) {
			return (array) $row->jsonSerialize();
		}

		return (array) $row;
	}//end toArray()

	/**
	 * The JournalEntry record of one staged booking.
	 *
	 * @param array<string,mixed> $batch The ImportBatch object data.
	 * @param array<string,mixed> $entry The staged booking's entry.
	 *
	 * @return array<string,mixed>
	 */
	private static function record(array $batch, array $entry): array {
		return [
			'journalNumber'    => self::journalNumber(batch: $batch, entry: $entry),
			'entryDate'        => $entry['entryDate'],
			'description'      => $entry['description'],
			'lines'            => $entry['lines'],
			'journalType'      => 'manual',
			'sourceApp'        => ImportPostingPayloads::SOURCE_APP,
			'approvalState'    => 'not-required',
			'administrationId' => (string) ($batch['administrationId'] ?? ''),
			'state'            => 'draft',
		];
	}//end record()

	/**
	 * The journal number of one staged booking: stable per source reference, else per batch and transaction.
	 *
	 * @param array<string,mixed> $batch The ImportBatch object data.
	 * @param array<string,mixed> $entry The staged booking's entry.
	 *
	 * @return string
	 */
	private static function journalNumber(array $batch, array $entry): string {
		$identity = $entry['sourceRef'];
		if ($identity === '') {
			$identity = (string) ($batch['id'] ?? '') . ':' . $entry['transactionId'];
		}

		return 'IMP-' . substr(string: hash(algo: 'sha256', data: $identity), offset: 0, length: 12);
	}//end journalNumber()

	/**
	 * The register scoped to the VAT codes.
	 *
	 * @return ObjectServiceInterface
	 */
	private function scoped(): ObjectServiceInterface {
		return $this->objectService->setRegister($this->registerLocation->getRegisterSlug())->setSchema('VatCode');
	}//end scoped()
}//end class
