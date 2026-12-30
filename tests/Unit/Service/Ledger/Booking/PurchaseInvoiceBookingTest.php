<?php

/**
 * Unit tests for PurchaseInvoiceBooking.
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
use InvalidArgumentException;
use OCA\Shillinq\Service\Ledger\Booking\AccountLedgers;
use OCA\Shillinq\Service\Ledger\Booking\BookingContext;
use OCA\Shillinq\Service\Ledger\Booking\BookingJournal;
use OCA\Shillinq\Service\Ledger\Booking\BookingType;
use OCA\Shillinq\Service\Ledger\Booking\JournalBalance;
use OCA\Shillinq\Service\Ledger\Booking\PurchaseInvoiceBooking;
use OCA\Shillinq\Service\Ledger\Booking\StatedVatAllocation;
use OCA\Shillinq\Service\Ledger\Booking\VatCodeTable;
use OCA\Shillinq\Service\Vat\VatLineStamper;
use OCA\Shillinq\Support\Cents;
use OCA\Shillinq\Tests\Unit\Service\Support\InMemoryObjectServiceStub;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * A purchase invoice books as type 1 with the document's input VAT to the cent.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
#[CoversClass(PurchaseInvoiceBooking::class)]
#[CoversClass(BookingContext::class)]
#[UsesClass(AccountLedgers::class)]
#[UsesClass(BookingJournal::class)]
#[UsesClass(BookingType::class)]
#[UsesClass(JournalBalance::class)]
#[UsesClass(StatedVatAllocation::class)]
#[UsesClass(VatCodeTable::class)]
#[UsesClass(VatLineStamper::class)]
#[UsesClass(Cents::class)]
final class PurchaseInvoiceBookingTest extends TestCase {

	/**
	 * Synthetic linked VAT codes.
	 *
	 * @var array<string,array<string,mixed>>
	 */
	private const CODES = [
		'high-purchases' => ['tariffCode' => 'high', 'direction' => 'input', 'rate' => 21, 'ledgerId' => 'led-vat-in'],
		'low-purchases'  => ['tariffCode' => 'low', 'direction' => 'input', 'rate' => 9, 'ledgerId' => 'led-vat-in'],
		'high-sales'     => ['tariffCode' => 'high', 'direction' => 'output', 'rate' => 21, 'ledgerId' => 'led-vat-out'],
		'eu-services'    => [
			'tariffCode' => 'reverse-charge-purchase', 'direction' => 'input', 'rate' => 21,
			'ledgerId'   => 'led-vat-in', 'reverseChargeLedgerId' => 'led-vat-owed',
		],
	];

	/**
	 * Synthetic tariffs.
	 *
	 * @var array<int,array<string,mixed>>
	 */
	private const TARIFFS = [
		['id' => 't1', 'code' => 'high', 'rate' => 21],
		['id' => 't2', 'code' => 'low', 'rate' => 9],
		['id' => 't3', 'code' => 'reverse-charge-purchase', 'reverseCharge' => true, 'rate' => 0],
	];

	/**
	 * The builder over synthetic accounts.
	 *
	 * @param array<string,string> $accounts Account numbers by role.
	 *
	 * @return PurchaseInvoiceBooking
	 */
	private static function builder(array $accounts=['payables' => '1600']): PurchaseInvoiceBooking {
		$ledgers = new AccountLedgers([
			['id' => 'led-ap', 'accountNumber' => '1600'],
			['id' => 'led-office', 'accountNumber' => '4100'],
			['id' => 'led-travel', 'accountNumber' => '4200'],
		]);
		$objects = new InMemoryObjectServiceStub(['VatTariff' => self::TARIFFS], findAllRendersEntities: true);
		$stamper = new VatLineStamper(objectService: $objects, register: 'shillinq');

		return new PurchaseInvoiceBooking($stamper, new BookingContext(self::CODES, ['ledgers' => $ledgers, 'accounts' => $accounts]));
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
	 * Two tariffs: each line debits its own account, the input VAT ledger the invoice's VAT, payables is credited the gross.
	 *
	 * @return void
	 */
	public function testTheInvoiceBooksItsOwnInputVat(): void {
		$invoice = [
			'invoiceNumber' => 'P-1', 'taxAmount' => 21.90,
			'lines'         => [
				['amount' => 100, 'accountNumber' => '4100', 'taxCode' => 'high', 'description' => 'Paper'],
				['amount' => 10, 'accountNumber' => '4200', 'taxCode' => 'low'],
			],
		];
		$booking = self::builder()->booking($invoice, 'ap-1');
		$lines   = (new BookingJournal(self::CODES))->lines($booking);

		$this->assertSame(1, $booking['type']);
		$this->assertSame([
			'led-office debit 10000', 'led-vat-in debit 2100 high-purchases',
			'led-travel debit 1000', 'led-vat-in debit 90 low-purchases',
			'led-ap credit 13190',
		], self::flat($lines));
		$main = end($lines);
		$keys = ['accountNumber', 'subLedgerType', 'subLedgerRef', 'description'];
		$this->assertSame(['1600', 'ap', 'ap-1', 'Purchase invoice P-1'], array_map(static fn (string $k): mixed => $main[$k], $keys));
		$keys = ['accountNumber', 'description', 'vatTariffCode', 'vatAmountKind'];
		$this->assertSame(['4100', 'Paper', 'high', 'base'], array_map(static fn (string $k): mixed => $lines[0][$k], $keys));
		$this->assertSame('Purchase invoice P-1', $lines[2]['description']);
	}

	/**
	 * Per-line rounding would book 33 cents; the supplier's invoice says 32, and 32 is what the input VAT ledger gets.
	 *
	 * @return void
	 */
	public function testTheSuppliersVatWinsOverPerLineRounding(): void {
		$line    = ['amount' => 0.50, 'accountNumber' => '4100', 'taxCode' => 'high'];
		$booking = self::builder()->booking(['taxAmount' => 0.32, 'lines' => [$line, $line, $line]], 'ap-2');
		$lines   = (new BookingJournal(self::CODES))->lines($booking);

		$this->assertSame([11, 10, 11], array_column($booking['lines'], 'vatAmount'));
		$this->assertSame('led-ap credit 182', self::flat([end($lines)])[0]);
	}

	/**
	 * A reverse-charged line self-assesses its VAT at its own rate on both sides; payables carries only the net.
	 *
	 * @return void
	 */
	public function testReverseChargeSelfAssessesOnBothSides(): void {
		$line    = ['amount' => 200, 'accountNumber' => '4100', 'taxCode' => 'reverse-charge-purchase', 'vatRate' => 21];
		$invoice = ['taxAmount' => 0, 'lines' => [$line]];
		$lines   = (new BookingJournal(self::CODES))->lines(self::builder()->booking($invoice, 'ap-3'));

		$this->assertSame(
			['led-office debit 20000', 'led-vat-in debit 4200 eu-services', 'led-vat-owed credit 4200 eu-services', 'led-ap credit 20000'],
			self::flat($lines)
		);
	}

	/**
	 * A reverse-charged line takes no share of the supplier's VAT, which goes to the charged tariff alone.
	 *
	 * @return void
	 */
	public function testReverseChargeTakesNoShareOfTheInvoicesVat(): void {
		$invoice = [
			'taxAmount' => 21,
			'lines'     => [
				['amount' => 100, 'accountNumber' => '4100', 'taxCode' => 'high'],
				['amount' => 100, 'accountNumber' => '4200', 'taxCode' => 'reverse-charge-purchase'],
			],
		];
		$booking = self::builder()->booking($invoice, 'ap-4');

		$this->assertSame([2100, 2100], array_column($booking['lines'], 'vatAmount'));
	}

	/**
	 * A credit note flips every side; a line without a tax code books no VAT.
	 *
	 * @return void
	 */
	public function testACreditNoteFlipsTheSides(): void {
		$lines   = [['amount' => -100, 'accountNumber' => '4100', 'taxCode' => 'high'], ['amount' => -5, 'accountNumber' => '4200']];
		$invoice = ['taxAmount' => -21, 'lines' => $lines];
		$lines   = (new BookingJournal(self::CODES))->lines(self::builder()->booking($invoice, 'ap-5'));

		$this->assertSame(
			['led-office credit 10000', 'led-vat-in credit 2100 high-purchases', 'led-travel credit 500', 'led-ap debit 12600'],
			self::flat($lines)
		);
	}

	/**
	 * A tariff without a linked purchase code is refused, naming it; the sales code is never taken.
	 *
	 * @return void
	 */
	public function testATariffWithoutAPurchaseCodeIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('No linked VAT code applies tariff "zero" for input.');
		self::builder()->booking(['lines' => [['amount' => 1, 'accountNumber' => '4100', 'taxCode' => 'zero']]], 'ap-6');
	}

	/**
	 * A reverse-charge code a bookkeeper has not linked yet refuses the post, naming the code (task 8.4b2).
	 *
	 * @return void
	 */
	public function testAnUnlinkedReverseChargeCodeIsNamedInTheRefusal(): void {
		$codes   = self::CODES;
		$pending = ['eu-services' => ['tariffCode' => 'reverse-charge-purchase', 'direction' => 'input']];
		unset($codes['eu-services']);
		$ledgers = new AccountLedgers([['id' => 'led-ap', 'accountNumber' => '1600'], ['id' => 'led-office', 'accountNumber' => '4100']]);
		$objects = new InMemoryObjectServiceStub(['VatTariff' => self::TARIFFS], findAllRendersEntities: true);
		$context = new BookingContext($codes, ['ledgers' => $ledgers, 'accounts' => ['payables' => '1600']], $pending);
		$builder = new PurchaseInvoiceBooking(new VatLineStamper(objectService: $objects, register: 'shillinq'), $context);

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage(
			'No linked VAT code applies tariff "reverse-charge-purchase" for input: VAT code eu-services is not linked to a VAT ledger yet.'
		);
		$builder->booking(['lines' => [['amount' => 200, 'accountNumber' => '4100', 'taxCode' => 'reverse-charge-purchase', 'vatRate' => 21]]], 'ap-9');
	}

	/**
	 * A line whose account no ledger carries is refused.
	 *
	 * @return void
	 */
	public function testAnUnknownAccountIsRefused(): void {
		$this->expectException(DomainException::class);
		$this->expectExceptionMessage('No account carries number 4999.');
		self::builder()->booking(['lines' => [['amount' => 1, 'accountNumber' => '4999']]], 'ap-7');
	}

	/**
	 * A line that is not an object is refused.
	 *
	 * @return void
	 */
	public function testALineThatIsNotAnObjectIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('A purchase invoice line is not an object.');
		self::builder()->booking(['lines' => ['oops']], 'ap-8');
	}
}
