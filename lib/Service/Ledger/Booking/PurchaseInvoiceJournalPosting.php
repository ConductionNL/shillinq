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
	 * Wire the object service and the posting context.
	 *
	 * @param ObjectServiceInterface $objectService OpenRegister's object service (ADR-083).
	 * @param array<string,mixed>    $context       `register` and `accounts`: account numbers per role (payables).
	 *
	 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
		private readonly array $context,
	) {
	}//end __construct()

	/**
	 * The posting of an invoice.
	 *
	 * @param array<string,mixed> $invoice  The APInvoice.
	 * @param string              $sourceId Its id.
	 *
	 * @return array{header:array<string,mixed>,lines:list<array<string,mixed>>}
	 *
	 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
	 */
	public function posting(array $invoice, string $sourceId): array {
		$stamper = new VatLineStamper(objectService: $this->objectService, register: (string) $this->context['register']);
		$context = $this->bookingContext(invoice: $invoice);
		$books   = new BookingContext(codes: $context['codes'], books: $context);
		$booking = (new PurchaseInvoiceBooking(stamper: $stamper, books: $books))->booking(invoice: $invoice, sourceId: $sourceId);
		$header  = self::header(invoice: $invoice, sourceId: $sourceId);
		$lines   = (new BookingJournal(vatCodes: $context['codes']))->lines(booking: $booking);
		$rows    = (new JournalPostingRows(stamper: $stamper, context: $context + ['label' => $header['description']]))->rows(lines: $lines);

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

	/**
	 * The VAT codes, ledgers and accounts of the invoice's administration.
	 *
	 * @param array<string,mixed> $invoice The APInvoice.
	 *
	 * @return array<string,mixed>
	 */
	private function bookingContext(array $invoice): array {
		$administration = (string) ($invoice['administrationId'] ?? '');
		$configuration  = new BookingConfiguration(objectService: $this->objectService, register: (string) $this->context['register']);
		$codes          = $configuration->vatCodes(administrationId: $administration);

		return ['codes' => $codes, 'ledgers' => $configuration->ledgers(administrationId: $administration), 'accounts' => $this->context['accounts']];
	}//end bookingContext()

	/**
	 * The posting header, as the APInvoice mapper writes it.
	 *
	 * @param array<string,mixed> $invoice  The APInvoice.
	 * @param string              $sourceId Its id.
	 *
	 * @return array<string,string>
	 */
	private static function header(array $invoice, string $sourceId): array {
		$number = (string) ($invoice['invoiceNumber'] ?? $sourceId);

		return [
			'transactionNumber' => 'AP-'.$number,
			'postingDate'       => (string) ($invoice['invoiceDate'] ?? date('Y-m-d')),
			'description'       => 'Purchase invoice '.$number,
			'journalType'       => 'ap-invoice',
		];
	}//end header()
}//end class
