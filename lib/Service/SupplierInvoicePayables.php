<?php

/**
 * Approved supplier invoices, shaped as open payables.
 *
 * @category Service
 * @package  OCA\Shillinq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/open-creditors-from-supplier-invoices/specs/financial-dashboard-graphs/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service;

/**
 * Turns the approved, unpaid SupplierInvoice objects into the rows the open creditors figure reads.
 *
 * An invoice already handed to payables carries an `apTransactionId`; that APTransaction is counted,
 * so the invoice is left out. The schema keeps cents; the rows carry euros.
 *
 * @spec openspec/specs/financial-dashboard-graphs/spec.md
 */
final class SupplierInvoicePayables {

	/**
	 * The invoice states that count as open: approved and not yet paid.
	 *
	 * @var array<int,string>
	 */
	private const OPEN_STATES = ['approved'];

	/**
	 * The open invoices as APTransaction-shaped rows, amounts in euros including VAT.
	 *
	 * @param array<int,array<string,mixed>> $invoices SupplierInvoice objects.
	 *
	 * @return array<int,array<string,mixed>> The rows, in the order given.
	 *
	 * @spec openspec/changes/open-creditors-from-supplier-invoices/specs/financial-dashboard-graphs/spec.md
	 */
	public function rows(array $invoices): array {
		$open = array_filter($invoices, fn (array $invoice): bool => $this->isOpen(invoice: $invoice));

		return array_values(array_map(fn (array $invoice): array => $this->payable(invoice: $invoice), $open));
	}//end rows()

	/**
	 * Whether the invoice is approved, unpaid and not yet handed to payables.
	 *
	 * @param array<string,mixed> $invoice A SupplierInvoice object.
	 *
	 * @return bool
	 */
	private function isOpen(array $invoice): bool {
		return in_array(($invoice['statusCode'] ?? null), self::OPEN_STATES, true) === true && $this->isHandedToPayables(invoice: $invoice) === false;
	}//end isOpen()

	/**
	 * One invoice as an APTransaction-shaped row, the amount in euros.
	 *
	 * @param array<string,mixed> $invoice A SupplierInvoice object.
	 *
	 * @return array<string,mixed>
	 */
	private function payable(array $invoice): array {
		return [
			'id' => ($invoice['@self']['id'] ?? $invoice['id'] ?? null),
			'invoiceNumber' => ($invoice['invoiceNumber'] ?? null),
			'vendorId' => ($invoice['supplierId'] ?? null),
			'invoiceDate' => ($invoice['invoiceDate'] ?? null),
			'dueDate' => ($invoice['dueDate'] ?? null),
			'totalAmount' => (((float)($invoice['totalInclVat'] ?? 0)) / 100),
			'state' => 'received',
		];
	}//end payable()

	/**
	 * Whether the invoice already has an APTransaction, which is counted on its own.
	 *
	 * @param array<string,mixed> $invoice A SupplierInvoice object.
	 *
	 * @return bool
	 */
	private function isHandedToPayables(array $invoice): bool {
		$link = ($invoice['apTransactionId'] ?? null);

		return $link !== null && $link !== '' && $link !== [];
	}//end isHandedToPayables()
}//end class
