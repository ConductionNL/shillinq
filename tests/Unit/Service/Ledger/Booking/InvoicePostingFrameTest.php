<?php

/**
 * Invoice Posting Frame test
 *
 * The parts every invoice posting shares: the posting header the invoice
 * mappers write, the tariff stamper and the administration's configuration.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service\Ledger\Booking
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

namespace OCA\Shillinq\Tests\Unit\Service\Ledger\Booking;

use OCA\Shillinq\Service\Ledger\Booking\AccountLedgers;
use OCA\Shillinq\Service\Ledger\Booking\BookingConfiguration;
use OCA\Shillinq\Service\Ledger\Booking\InvoicePostingFrame;
use OCA\Shillinq\Service\Ledger\Booking\VatCodeTable;
use OCA\Shillinq\Service\Vat\VatLineStamper;
use OCA\Shillinq\Tests\Unit\Service\Support\InMemoryObjectServiceStub;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The shared frame of the sales and purchase invoice postings.
 *
 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
 */
#[CoversClass(InvoicePostingFrame::class)]
#[UsesClass(AccountLedgers::class)]
#[UsesClass(BookingConfiguration::class)]
#[UsesClass(VatCodeTable::class)]
#[UsesClass(VatLineStamper::class)]
final class InvoicePostingFrameTest extends TestCase {

	private const KIND = [
		'sourceId'    => 'src-9',
		'prefix'      => 'PI',
		'label'       => 'Purchase invoice',
		'journalType' => 'purchase',
	];

	/**
	 * The header carries the prefix and the invoice number, its date and a described label.
	 *
	 * @return void
	 */
	public function testTheHeaderIsBuiltFromTheInvoiceNumberAndDate(): void {
		$header = $this->frame()->header(
			invoice: ['invoiceNumber' => 'F-2026-001', 'invoiceDate' => '2026-03-14'],
			kind: self::KIND
		);

		$this->assertSame(
			[
				'transactionNumber' => 'PI-F-2026-001',
				'postingDate'       => '2026-03-14',
				'description'       => 'Purchase invoice F-2026-001',
				'journalType'       => 'purchase',
			],
			$header
		);
	}//end testTheHeaderIsBuiltFromTheInvoiceNumberAndDate()

	/**
	 * An invoice without a number is numbered by its source id, and one without a date is posted today.
	 *
	 * @return void
	 */
	public function testAnInvoiceWithoutNumberOrDateFallsBackToTheSourceIdAndToday(): void {
		$header = $this->frame()->header(invoice: [], kind: self::KIND);

		$this->assertSame('PI-src-9', $header['transactionNumber']);
		$this->assertSame('Purchase invoice src-9', $header['description']);
		$this->assertSame(date('Y-m-d'), $header['postingDate']);
	}//end testAnInvoiceWithoutNumberOrDateFallsBackToTheSourceIdAndToday()

	/**
	 * The stamper is the register's tariff stamper.
	 *
	 * @return void
	 */
	public function testTheStamperIsBuiltForTheRegister(): void {
		$this->assertInstanceOf(VatLineStamper::class, $this->frame()->stamper());
	}//end testTheStamperIsBuiltForTheRegister()

	/**
	 * With no VAT codes or accounts stored, the administration is empty but keeps the context's account numbers.
	 *
	 * @return void
	 */
	public function testAnAdministrationWithoutStoredRowsKeepsTheContextAccounts(): void {
		$administration = $this->frame()->administration(invoice: ['administrationId' => 'adm-1']);

		$this->assertSame(['payable' => '1600', 'vat' => '1520'], $administration['accounts']);
		$this->assertInstanceOf(AccountLedgers::class, $administration['ledgers']);
		$this->assertSame([], $administration['codes']);
		$this->assertSame([], $administration['pending']);
	}//end testAnAdministrationWithoutStoredRowsKeepsTheContextAccounts()

	/**
	 * Build the frame over an empty store.
	 *
	 * @return InvoicePostingFrame
	 */
	private function frame(): InvoicePostingFrame {
		return new InvoicePostingFrame(
			objectService: new InMemoryObjectServiceStub(),
			context: ['register' => 'reg', 'accounts' => ['payable' => '1600', 'vat' => '1520']]
		);
	}//end frame()
}//end class
