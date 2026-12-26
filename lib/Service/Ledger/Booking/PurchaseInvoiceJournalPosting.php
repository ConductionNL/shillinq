<?php

/**
 * Shillinq PurchaseInvoiceJournalPosting
 *
 * An APInvoice posted through the booking journal, with the deductible-share split after it (design D8, task 8.4b).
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
use OCA\Shillinq\Service\Ledger\DeductibleShareSplitter;
use OCA\Shillinq\Service\Vat\VatLineStamper;

/**
 * An APInvoice as a posting: header plus rows in transaction cents.
 *
 * The invoice becomes a type 1 booking (PurchaseInvoiceBooking), the booking
 * becomes balanced journal lines (BookingJournal), those become posting rows
 * (JournalPostingRows), and the deductible-share split runs on the rows
 * (DeductibleShareRows). Converting to the base currency stays the caller's
 * step after this one (design D8b).
 *
 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
 */
final class PurchaseInvoiceJournalPosting {

	/**
	 * The posting's header kind: number prefix, label and journal type.
	 *
	 * @var array{prefix: string, label: string, journalType: string}
	 */
	private const KIND = ['prefix' => 'AP', 'label' => 'Purchase invoice', 'journalType' => 'ap-invoice'];

	/**
	 * Hold the object store and the posting context.
	 *
	 * @param array<string,mixed>    $context       `register` and `accounts`: account numbers per role (payables).
	 * @param ObjectServiceInterface $objectService The object store.
	 *
	 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
	 */
	public function __construct(
		private readonly array $context,
		private readonly ObjectServiceInterface $objectService,
	) {
	}//end __construct()

	/**
	 * The APInvoice's posting: header and rows, the deductible-share split applied after the journal.
	 *
	 * @param array<string,mixed> $invoice  The APInvoice.
	 * @param string              $sourceId The APInvoice id.
	 *
	 * @return array{header: array<string,mixed>, lines: list<array<string,mixed>>}
	 *
	 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
	 */
	public function posting(array $invoice, string $sourceId): array {
		$frame   = new InvoicePostingFrame(objectService: $this->objectService, context: $this->context);
		$stamper = $frame->stamper();
		$admin   = $frame->administration(invoice: $invoice);
		$header  = $frame->header(invoice: $invoice, kind: ['sourceId' => $sourceId] + self::KIND);
		$books   = new BookingContext(codes: $admin['codes'], books: $admin, pending: $admin['pending']);
		$builder = new PurchaseInvoiceBooking(stamper: $stamper, books: $books);
		$booking = $builder->booking(invoice: $invoice, sourceId: $sourceId);
		$lines   = (new BookingJournal(vatCodes: $admin['codes']))->lines(booking: $booking);
		$rows    = (new JournalPostingRows(stamper: $stamper, context: $admin + ['label' => $header['description']]))->rows(lines: $lines);

		return ['header' => $header, 'lines' => $this->shares(invoice: $invoice, stamper: $stamper)->rows(rows: $rows)];
	}//end posting()

	/**
	 * The deductible-share split of the invoice's administration.
	 *
	 * @param array<string,mixed> $invoice The APInvoice.
	 * @param VatLineStamper      $stamper The tariffs and rates.
	 *
	 * @return DeductibleShareRows
	 */
	private function shares(array $invoice, VatLineStamper $stamper): DeductibleShareRows {
		$shares = new DeductibleShareSplitter(
			objectService: $this->objectService,
			register: (string) $this->context['register'],
			administrationId: (string) ($invoice['administrationId'] ?? '')
		);

		return new DeductibleShareRows(shares: $shares, stamper: $stamper);
	}//end shares()
}//end class
