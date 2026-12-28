<?php

/**
 * OpenItemsTableTest — an open items table defaults to empty and keeps assigned values.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use DateTimeImmutable;
use OCA\Shillinq\Service\OpenItemsTable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Service\OpenItemsTable.
 */
#[CoversClass(OpenItemsTable::class)]
final class OpenItemsTableTest extends TestCase {

	/**
	 * A fresh table reads no fields and names no party.
	 *
	 * @return void
	 */
	public function testDefaultsAreEmpty(): void {
		$table = new OpenItemsTable();

		self::assertSame(expected: '', actual: $table->stateField);
		self::assertSame(expected: [], actual: $table->openStates);
		self::assertSame(expected: '', actual: $table->partyField);
		self::assertSame(expected: [], actual: $table->amountFields);
		self::assertSame(expected: [], actual: $table->names);
	}//end testDefaultsAreEmpty()

	/**
	 * Assigned fields, names and reference date are kept.
	 *
	 * @return void
	 */
	public function testKeepsAssignedValues(): void {
		$now = new DateTimeImmutable('2026-06-01');
		$table = new OpenItemsTable();
		$table->stateField = 'status';
		$table->openStates = ['open'];
		$table->amountFields = ['openAmount', 'total'];
		$table->names = ['c-1' => 'Client'];
		$table->now = $now;

		self::assertSame(expected: 'status', actual: $table->stateField);
		self::assertSame(expected: ['open'], actual: $table->openStates);
		self::assertSame(expected: ['openAmount', 'total'], actual: $table->amountFields);
		self::assertSame(expected: ['c-1' => 'Client'], actual: $table->names);
		self::assertSame(expected: $now, actual: $table->now);
	}//end testKeepsAssignedValues()
	/**
	 * The APTransaction reading keeps the old open states and counts every record.
	 *
	 * @return void
	 */
	public function testForApTransactionsReadsOpenTransactions(): void {
		$table = (new OpenItemsTable())->forApTransactions();

		self::assertSame(expected: 'state', actual: $table->stateField);
		self::assertSame(expected: ['received', 'issued', 'partially-paid', 'overdue'], actual: $table->openStates);
		self::assertSame(expected: ['totalAmount'], actual: $table->amountFields);
		self::assertSame(expected: 1.0, actual: $table->amountDivisor);
		self::assertSame(expected: '', actual: $table->countedElsewhereField);
	}//end testForApTransactionsReadsOpenTransactions()

	/**
	 * The SupplierInvoice reading counts approved invoices in cents, leaving out those handed to payables.
	 *
	 * @return void
	 */
	public function testForSupplierInvoicesReadsApprovedInvoicesInCents(): void {
		$table = (new OpenItemsTable())->forSupplierInvoices();

		self::assertSame(expected: 'statusCode', actual: $table->stateField);
		self::assertSame(expected: ['approved'], actual: $table->openStates);
		self::assertSame(expected: 'supplierId', actual: $table->partyField);
		self::assertSame(expected: ['totalInclVat'], actual: $table->amountFields);
		self::assertSame(expected: 100.0, actual: $table->amountDivisor);
		self::assertSame(expected: 'apTransactionId', actual: $table->countedElsewhereField);
	}//end testForSupplierInvoicesReadsApprovedInvoicesInCents()
}//end class
