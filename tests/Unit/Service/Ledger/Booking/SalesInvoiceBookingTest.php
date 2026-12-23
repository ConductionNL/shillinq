<?php

/**
 * Unit tests for SalesInvoiceBooking.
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

use DomainException;
use OCA\Shillinq\Service\Ledger\Booking\AccountLedgers;
use OCA\Shillinq\Service\Ledger\Booking\BookingJournal;
use OCA\Shillinq\Service\Ledger\Booking\SalesInvoiceBooking;
use OCA\Shillinq\Service\Vat\VatLineStamper;
use OCA\Shillinq\Tests\Unit\Service\Support\InMemoryObjectServiceStub;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A sales invoice books as type 2 with the document's VAT to the cent.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
#[CoversClass(SalesInvoiceBooking::class)]
final class SalesInvoiceBookingTest extends TestCase {

	/**
	 * Synthetic linked VAT codes.
	 *
	 * @var array<string,array<string,mixed>>
	 */
	private const CODES = [
		'high-sales' => ['tariffCode' => 'high', 'direction' => 'output', 'rate' => 21, 'ledgerId' => 'led-vat-out'],
		'low-sales'  => ['tariffCode' => 'low', 'direction' => 'output', 'rate' => 9, 'ledgerId' => 'led-vat-out'],
	];

	/**
	 * The builder over synthetic accounts.
	 *
	 * @param array<string,string> $accounts Account numbers by role.
	 *
	 * @return SalesInvoiceBooking
	 */
	private static function builder(array $accounts=['receivables' => '1300', 'revenue' => '8000', 'advances' => '1450']): SalesInvoiceBooking {
		$ledgers = new AccountLedgers([
			['id' => 'led-ar', 'accountNumber' => '1300'],
			['id' => 'led-rev', 'accountNumber' => '8000'],
			['id' => 'led-adv', 'accountNumber' => '1450'],
		]);
		$stamper = new VatLineStamper(objectService: new InMemoryObjectServiceStub(data: [], findAllRendersEntities: true), register: 'shillinq');

		return new SalesInvoiceBooking($stamper, ['codes' => self::CODES, 'ledgers' => $ledgers, 'accounts' => $accounts]);
	}

	/**
	 * Booked lines as "ledger side amount [code]" strings.
	 *
	 * @param array<int,array<string,mixed>> $lines Journal lines.
	 *
	 * @return array<int,string>
	 */
	private static function flat(array $lines): array {
		return array_map(static fn (array $l): string => trim($l['ledgerId'].' '.$l['side'].' '.$l['amount'].' '.($l['vatCode'] ?? '')), $lines);
	}

	/**
	 * Three high lines and one low line: the output VAT ledger carries the invoice's VAT, receivables the gross.
	 *
	 * @return void
	 */
	public function testTheInvoiceBooksItsOwnVatToTheCent(): void {
		$high    = ['netAmount' => 33.33, 'vatCategory' => 'S', 'vatRate' => 21, 'itemName' => 'Hour'];
		$invoice = [
			'invoiceNumber' => 'F-1', 'vatAmount' => 21.90,
			'invoiceLines'  => [$high, $high, $high, ['netAmount' => 10, 'vatCategory' => 'S', 'vatRate' => 9, 'itemName' => 'Book']],
		];
		$booking = self::builder()->booking($invoice, 'inv-1');
		$lines   = (new BookingJournal(self::CODES))->lines($booking);

		$this->assertSame([
			'led-rev credit 3333', 'led-vat-out credit 700 high-sales',
			'led-rev credit 3333', 'led-vat-out credit 700 high-sales',
			'led-rev credit 3333', 'led-vat-out credit 700 high-sales',
			'led-rev credit 1000', 'led-vat-out credit 90 low-sales',
			'led-ar debit 13189',
		], self::flat($lines));
		$main = end($lines);
		$keys = ['accountNumber', 'subLedgerType', 'subLedgerRef', 'description'];
		$this->assertSame(['1300', 'ar', 'inv-1', 'Sales invoice F-1'], array_map(static fn (string $k): mixed => $main[$k], $keys));
		$first = $lines[0];
		$keys  = ['accountNumber', 'description', 'vatTariffCode', 'vatAmountKind'];
		$this->assertSame(['8000', 'Hour', 'high', 'base'], array_map(static fn (string $k): mixed => $first[$k], $keys));
	}

	/**
	 * A down-payment deduction releases the advance; a line without a tariff books no VAT.
	 *
	 * @return void
	 */
	public function testADeductionReleasesTheAdvance(): void {
		$invoice = [
			'vatAmount'    => 0,
			'invoiceLines' => [['netAmount' => 500], ['netAmount' => -200, 'downPaymentInvoiceId' => 'dp-1']],
		];
		$lines   = (new BookingJournal(self::CODES))->lines(self::builder()->booking($invoice, 'inv-2'));

		$this->assertSame(['led-rev credit 50000', 'led-adv debit 20000', 'led-ar debit 30000'], self::flat($lines));
		$this->assertSame('Sales invoice inv-2', $lines[0]['description']);
	}

	/**
	 * An account role whose number names no ledger is refused.
	 *
	 * @return void
	 */
	public function testAnUnknownReceivablesAccountIsRefused(): void {
		$this->expectException(DomainException::class);
		$this->expectExceptionMessage('No account carries number 1301.');
		self::builder(['receivables' => '1301', 'revenue' => '8000', 'advances' => '1450'])->booking(['invoiceLines' => [['netAmount' => 1]]], 'inv-3');
	}
	/**
	 * Per-line rounding would book 33 cents; the invoice says 32, and 32 is what the VAT ledger gets.
	 *
	 * @return void
	 */
	public function testTheDocumentsVatWinsOverPerLineRounding(): void {
		$line    = ['netAmount' => 0.50, 'vatCategory' => 'S', 'vatRate' => 21];
		$booking = self::builder()->booking(['vatAmount' => 0.32, 'invoiceLines' => [$line, $line, $line]], 'inv-4');
		$lines   = (new BookingJournal(self::CODES))->lines($booking);

		$this->assertSame([11, 10, 11], array_column($booking['lines'], 'vatAmount'));
		$this->assertSame('led-ar debit 182', self::flat([end($lines)])[0]);
	}
}
