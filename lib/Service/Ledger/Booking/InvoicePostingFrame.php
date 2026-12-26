<?php

/**
 * Shillinq InvoicePostingFrame
 *
 * What an invoice's journal posting reads before and around its booking: the tariff stamper, the
 * administration's VAT codes and ledgers, and the posting header (design D8).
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
 * The parts every invoice posting shares, so the sales and purchase postings differ only in their booking.
 *
 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
 */
final class InvoicePostingFrame {

	/**
	 * Hold the object store and the posting context.
	 *
	 * @param ObjectServiceInterface $objectService The object store.
	 * @param array<string,mixed>    $context       `register` and `accounts`: account numbers per role.
	 *
	 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
		private readonly array $context,
	) {
	}//end __construct()

	/**
	 * The tariff stamper of the register.
	 *
	 * @return VatLineStamper
	 *
	 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
	 */
	public function stamper(): VatLineStamper {
		return new VatLineStamper(objectService: $this->objectService, register: (string) $this->context['register']);
	}//end stamper()

	/**
	 * The invoice's administration: its linked VAT codes, its ledgers and the account numbers per role.
	 *
	 * @param array<string,mixed> $invoice The invoice.
	 *
	 * @return array{codes: array<string,array<string,mixed>>, pending: array<string,array<string,mixed>>,
	 *     ledgers: AccountLedgers, accounts: array<string,string>}
	 *
	 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
	 */
	public function administration(array $invoice): array {
		$id     = (string) ($invoice['administrationId'] ?? '');
		$config = new BookingConfiguration(objectService: $this->objectService, register: (string) $this->context['register']);

		$table  = $config->vatTable(administrationId: $id);

		return [
			'codes'    => $table['codes'],
			'pending'  => $table['pending'],
			'ledgers'  => $config->ledgers(administrationId: $id),
			'accounts' => $this->context['accounts'],
		];
	}//end administration()

	/**
	 * The posting header as the invoice mappers write it.
	 *
	 * @param array<string,mixed>                                   $invoice The invoice.
	 * @param array{sourceId: string, prefix: string, label: string, journalType: string} $kind    Its id, number prefix, label and journal type.
	 *
	 * @return array<string,string>
	 *
	 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
	 */
	public function header(array $invoice, array $kind): array {
		$number = (string) ($invoice['invoiceNumber'] ?? $kind['sourceId']);

		return [
			'transactionNumber' => $kind['prefix'].'-'.$number,
			'postingDate'       => (string) ($invoice['invoiceDate'] ?? date('Y-m-d')),
			'description'       => $kind['label'].' '.$number,
			'journalType'       => $kind['journalType'],
		];
	}//end header()
}//end class
