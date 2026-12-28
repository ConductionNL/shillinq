<?php

/**
 * One open-items table being built.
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
 * @spec openspec/specs/financial-dashboard-graphs/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service;

use DateTimeImmutable;

/**
 * Which record fields an open receivables or payables table reads, the party
 * names it resolves against, and the reference date of its overdue flag.
 * Built and read by FinancialSeriesCalculator.
 *
 * @spec openspec/specs/financial-dashboard-graphs/spec.md
 */
final class OpenItemsTable {

	/**
	 * The record field holding the lifecycle state.
	 *
	 * @var string
	 */
	public string $stateField = '';

	/**
	 * The states that count as open.
	 *
	 * @var list<string>
	 */
	public array $openStates = [];

	/**
	 * The record field holding the party id.
	 *
	 * @var string
	 */
	public string $partyField = '';

	/**
	 * The amount fields, tried in order.
	 *
	 * @var list<string>
	 */
	public array $amountFields = [];

	/**
	 * A field that, when set on a record, says another table already counts it (empty: none).
	 *
	 * @var string
	 */
	public string $countedElsewhereField = '';

	/**
	 * What the stored amount is divided by to give euros (100 for amounts kept in cents).
	 *
	 * @var float
	 */
	public float $amountDivisor = 1.0;

	/**
	 * Party id => display name.
	 *
	 * @var array<string,string>
	 */
	public array $names = [];

	/**
	 * Reference date for the overdue flag.
	 *
	 * @var DateTimeImmutable
	 */
	public DateTimeImmutable $now;

	/**
	 * Whether another table already counts this record, by countedElsewhereField.
	 *
	 * @param array<string,mixed> $record One invoice or transaction.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/open-creditors-from-supplier-invoices/specs/financial-dashboard-graphs/spec.md
	 */
	public function isCountedElsewhere(array $record): bool {
		if ($this->countedElsewhereField === '') {
			return false;
		}

		$link = ($record[$this->countedElsewhereField] ?? null);

		return $link !== null && $link !== '' && $link !== [];
	}//end isCountedElsewhere()

	/**
	 * Read open APTransaction objects.
	 *
	 * @return self
	 *
	 * @spec openspec/changes/open-creditors-from-supplier-invoices/specs/financial-dashboard-graphs/spec.md
	 */
	public function forApTransactions(): self {
		$table = $this;
		$table->stateField   = 'state';
		$table->openStates   = ['received', 'issued', 'partially-paid', 'overdue'];
		$table->partyField   = 'vendorId';
		$table->amountFields = ['totalAmount'];

		return $table;
	}//end forApTransactions()

	/**
	 * Read approved, unpaid SupplierInvoice objects not yet handed to payables; the schema keeps cents.
	 *
	 * @return self
	 *
	 * @spec openspec/changes/open-creditors-from-supplier-invoices/specs/financial-dashboard-graphs/spec.md
	 */
	public function forSupplierInvoices(): self {
		$table = $this;
		$table->stateField    = 'statusCode';
		$table->openStates    = ['approved'];
		$table->partyField    = 'supplierId';
		$table->amountFields  = ['totalInclVat'];
		$table->amountDivisor = 100.0;
		// An invoice handed to payables carries its APTransaction, which is counted already.
		$table->countedElsewhereField = 'apTransactionId';

		return $table;
	}//end forSupplierInvoices()
}//end class
