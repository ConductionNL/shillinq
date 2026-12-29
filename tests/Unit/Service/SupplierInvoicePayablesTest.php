<?php

/**
 * Tests for the approved supplier invoices that count under Open creditors.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service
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

namespace OCA\Shillinq\Tests\Unit\Service;

use DateTimeImmutable;
use OCA\Shillinq\Service\FinancialSeriesCalculator;
use OCA\Shillinq\Service\SupplierInvoicePayables;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Which supplier invoices are open creditors, and in which amount.
 */
#[CoversClass(SupplierInvoicePayables::class)]
#[UsesClass(FinancialSeriesCalculator::class)]
final class SupplierInvoicePayablesTest extends TestCase {

	/**
	 * Only approved invoices become rows, with the amount including VAT in euros.
	 *
	 * @return void
	 */
	public function testOnlyApprovedInvoicesBecomeRowsInEuros(): void {
		$rows = (new SupplierInvoicePayables())->rows(
			[
				['id' => 'a', 'invoiceNumber' => 'DL-1', 'supplierId' => 'v1', 'statusCode' => 'approved', 'dueDate' => '2026-06-01', 'totalInclVat' => 2940300],
				['id' => 'p', 'statusCode' => 'paid', 'totalInclVat' => 5000],
				['id' => 'm', 'statusCode' => 'matching', 'totalInclVat' => 6000],
				['id' => 'r', 'statusCode' => 'rejected', 'totalInclVat' => 7000],
				['id' => 'x', 'statusCode' => 'received', 'totalInclVat' => 8000],
			]
		);

		$this->assertCount(1, $rows);
		$this->assertSame('a', $rows[0]['id']);
		$this->assertSame('v1', $rows[0]['vendorId']);
		$this->assertSame('2026-06-01', $rows[0]['dueDate']);
		$this->assertSame(29403.0, $rows[0]['totalAmount']);
	}//end testOnlyApprovedInvoicesBecomeRowsInEuros()

	/**
	 * An invoice already handed to payables is left out, because its APTransaction is counted.
	 *
	 * @return void
	 */
	public function testAnInvoiceHandedToPayablesIsLeftOut(): void {
		$rows = (new SupplierInvoicePayables())->rows(
			[
				['id' => 'handed', 'statusCode' => 'approved', 'apTransactionId' => 'ap-1', 'totalInclVat' => 1000],
				['id' => 'empty', 'statusCode' => 'approved', 'apTransactionId' => '', 'totalInclVat' => 2000],
				['id' => 'none', 'statusCode' => 'approved', 'totalInclVat' => 3000],
			]
		);

		$this->assertSame(['empty', 'none'], array_column($rows, 'id'));
	}//end testAnInvoiceHandedToPayablesIsLeftOut()

	/**
	 * The rows add to the open creditors figure next to the AP transactions.
	 *
	 * @return void
	 */
	public function testTheRowsCountUnderOpenCreditorsNextToApTransactions(): void {
		$payables = (new SupplierInvoicePayables())->rows(
			[['id' => 's', 'supplierId' => 'v1', 'statusCode' => 'approved', 'dueDate' => '2026-05-10', 'totalInclVat' => 2940300]]
		);
		$kpis = (new FinancialSeriesCalculator())->computeKpis(
			['apTransactions' => array_merge([['id' => 'b', 'dueDate' => '2026-05-01', 'totalAmount' => 484, 'state' => 'received']], $payables)],
			new DateTimeImmutable('2026-04-15')
		);

		$this->assertSame(29887.0, $kpis['openApAmount']);
		$this->assertSame(2, $kpis['openApCount']);
	}//end testTheRowsCountUnderOpenCreditorsNextToApTransactions()
}//end class
