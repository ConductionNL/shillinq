<?php

/**
 * Shillinq SalesInvoiceJournalPosting
 *
 * A sales invoice posted through the booking journal as type 2, in its own currency (design D8, D8b, task 8.3c3c).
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
use OCA\Shillinq\Service\Vat\VatLineStamper;

/**
 * An ARInvoice as a posting: header plus rows in transaction cents.
 *
 * The invoice becomes a type 2 booking (SalesInvoiceBooking), the booking
 * becomes balanced journal lines (BookingJournal) and those become posting
 * rows (JournalPostingRows). Converting to the base currency stays the
 * caller's step after this one (design D8b).
 *
 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
 */
final class SalesInvoiceJournalPosting {

	/**
	 * Wire the object service and the posting context.
	 *
	 * @param ObjectServiceInterface $objectService OpenRegister's object service (ADR-083).
	 * @param array<string,mixed>    $context       `register` and `accounts`: account numbers per role (receivables, revenue, advances).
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
	 * @param array<string,mixed> $invoice  The ARInvoice.
	 * @param string              $sourceId Its id.
	 *
	 * @return array{header:array<string,mixed>,lines:list<array<string,mixed>>}
	 *
	 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
	 */
	public function posting(array $invoice, string $sourceId): array {
		$stamper = new VatLineStamper(objectService: $this->objectService, register: (string) $this->context['register']);
		$context = $this->bookingContext(invoice: $invoice);
		$booking = (new SalesInvoiceBooking(stamper: $stamper, context: $context))->booking(invoice: $invoice, sourceId: $sourceId);
		$lines   = (new BookingJournal(vatCodes: $context['codes']))->lines(booking: $booking);
		$header  = self::header(invoice: $invoice, sourceId: $sourceId);
		$rows    = new JournalPostingRows(stamper: $stamper, context: $context + ['label' => $header['description']]);

		return ['header' => $header, 'lines' => $rows->rows(lines: $lines)];
	}//end posting()

	/**
	 * The VAT codes, ledgers and accounts of the invoice's administration.
	 *
	 * @param array<string,mixed> $invoice The ARInvoice.
	 *
	 * @return array<string,mixed>
	 */
	private function bookingContext(array $invoice): array {
		$administration = (string) ($invoice['administrationId'] ?? '');
		$configuration  = new BookingConfiguration(objectService: $this->objectService, register: (string) $this->context['register']);
		$table          = $configuration->vatTable(administrationId: $administration);

		return [
			'codes'        => $table['codes'],
			'awaitingLink' => $table['awaitingLink'],
			'ledgers'      => $configuration->ledgers(administrationId: $administration),
			'accounts'     => $this->context['accounts'],
		];
	}//end bookingContext()

	/**
	 * The posting header, as the ARInvoice mapper writes it.
	 *
	 * @param array<string,mixed> $invoice  The ARInvoice.
	 * @param string              $sourceId Its id.
	 *
	 * @return array<string,string>
	 */
	private static function header(array $invoice, string $sourceId): array {
		$number = (string) ($invoice['invoiceNumber'] ?? $sourceId);

		return [
			'transactionNumber' => 'AR-'.$number,
			'postingDate'       => (string) ($invoice['invoiceDate'] ?? date('Y-m-d')),
			'description'       => 'Sales invoice '.$number,
			'journalType'       => 'ar-invoice',
		];
	}//end header()
}//end class
