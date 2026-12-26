<?php

/**
 * Shillinq JournalPostings
 *
 * The booking-journal path of the documents that post a GL transaction, taken when their declaration says `booking: journal` (design D8).
 *
 * @category Service
 * @package  OCA\Shillinq\Service\Ledger\Booking
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service\Ledger\Booking;

use OCA\OpenRegister\Contract\ObjectServiceInterface;

/**
 * One entry per source schema: a sales invoice (type 2), a purchase invoice (type 1) and an expense
 * claim (type 1) through BookingJournal. A document whose declaration names no journal path gets no
 * journal posting (null), so its mapper keeps posting it; an expense claim keeps its mapped posting.
 *
 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
 */
final class JournalPostings {

	/**
	 * Wire the object service and the declaration.
	 *
	 * @param ObjectServiceInterface $objectService OpenRegister's object service (ADR-083).
	 * @param array<string,mixed>    $context       `register`, `accounts` (account numbers per role) and the declared `booking` path.
	 *
	 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
		private readonly array $context,
	) {
	}//end __construct()

	/**
	 * A sales invoice as a type 2 booking, or null off the journal path.
	 *
	 * @param array<string,mixed> $invoice  The ARInvoice.
	 * @param string              $sourceId Its id.
	 *
	 * @return array{header:array<string,mixed>,lines:list<array<string,mixed>>}|null
	 *
	 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
	 */
	public function sales(array $invoice, string $sourceId): ?array {
		if ($this->onJournal() === false) {
			return null;
		}

		$posting = new SalesInvoiceJournalPosting(objectService: $this->objectService, context: $this->context);

		return $posting->posting(invoice: $invoice, sourceId: $sourceId);
	}//end sales()

	/**
	 * A purchase invoice as a type 1 booking with the deductible-share split after it, or null off the journal path.
	 *
	 * @param array<string,mixed> $invoice  The APInvoice.
	 * @param string              $sourceId Its id.
	 *
	 * @return array{header:array<string,mixed>,lines:list<array<string,mixed>>}|null
	 *
	 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
	 */
	public function purchase(array $invoice, string $sourceId): ?array {
		if ($this->onJournal() === false) {
			return null;
		}

		$posting = new PurchaseInvoiceJournalPosting(objectService: $this->objectService, context: $this->context);

		return $posting->posting(invoice: $invoice, sourceId: $sourceId);
	}//end purchase()

	/**
	 * An expense claim's mapped posting as a type 1 booking; off the journal path the mapped posting itself.
	 *
	 * @param array{header:array<string,mixed>,lines:list<array<string,mixed>>} $mapped           The claim's mapped posting.
	 * @param string                                                            $administrationId The claim's administration.
	 *
	 * @return array{header:array<string,mixed>,lines:list<array<string,mixed>>}
	 *
	 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
	 */
	public function expenseClaim(array $mapped, string $administrationId): array {
		if ($this->onJournal() === false) {
			return $mapped;
		}

		$configuration = new BookingConfiguration(objectService: $this->objectService, register: (string) $this->context['register']);

		return (new ExpenseClaimBooking(ledgers: $configuration->ledgers(administrationId: $administrationId)))->posting(mapped: $mapped);
	}//end expenseClaim()

	/**
	 * A journal entry as a type 7 memorial when its declaration names the journal path, else its mapped posting.
	 *
	 * @param array{header:array<string,mixed>,lines:list<array<string,mixed>>} $mapped The entry's mapped posting.
	 * @param array<string,mixed>                                               $source The JournalEntry, for its administration.
	 *
	 * @return array{header:array<string,mixed>,lines:list<array<string,mixed>>}
	 *
	 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
	 */
	public function memorial(array $mapped, array $source): array {
		if ($this->onJournal() === false) {
			return $mapped;
		}

		$configuration = new BookingConfiguration(objectService: $this->objectService, register: (string) $this->context['register']);

		$ledgers       = $configuration->ledgers(administrationId: (string) ($source['administrationId'] ?? ''));
		$booking       = (new MemorialBooking())->booking(ledgers: $ledgers, lines: $mapped['lines']);

		return (new BookedPosting())->posting(header: $mapped['header'], booking: $booking);
	}//end memorial()

	/**
	 * Whether the declaration names the journal path.
	 *
	 * @return bool
	 */
	private function onJournal(): bool {
		return ($this->context['booking'] ?? '') === 'journal';
	}//end onJournal()
}//end class
