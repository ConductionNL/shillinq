<?php

/**
 * Golden parity of SalesInvoiceBooking against the current ARInvoice posting.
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

use OCA\Shillinq\Lifecycle\Action\MaterialiseGlTransactionAction;
use OCA\Shillinq\Service\Ledger\Booking\AccountLedgers;
use OCA\Shillinq\Service\Ledger\Booking\BookingJournal;
use OCA\Shillinq\Service\Ledger\Booking\SalesInvoiceBooking;
use OCA\Shillinq\Service\Vat\VatLineStamper;
use OCA\Shillinq\Tests\Unit\Service\Support\InMemoryObjectServiceStub;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;

/**
 * Every ledger ends on the same balance whether an invoice posts the current way or as a type 2 booking.
 *
 * Balances are signed (debit positive) per ledger: a credit note may book a negative amount on one side
 * where the journal books a positive amount on the other, and both leave the ledger on the same balance.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
#[CoversClass(SalesInvoiceBooking::class)]
#[UsesClass(\OCA\Shillinq\Lifecycle\Action\MaterialiseGlTransactionAction::class)]
#[UsesClass(\OCA\Shillinq\Service\Ledger\ChartRoleAccounts::class)]
#[UsesClass(\OCA\Shillinq\Service\Ledger\Booking\AccountLedgers::class)]
#[UsesClass(\OCA\Shillinq\Service\Ledger\Booking\BookingJournal::class)]
#[UsesClass(\OCA\Shillinq\Service\Ledger\Booking\BookingType::class)]
#[UsesClass(\OCA\Shillinq\Service\Ledger\Booking\JournalBalance::class)]
#[UsesClass(\OCA\Shillinq\Service\Ledger\Booking\StatedVatAllocation::class)]
#[UsesClass(\OCA\Shillinq\Service\Ledger\Booking\VatCodeTable::class)]
#[UsesClass(\OCA\Shillinq\Service\Vat\VatLineStamper::class)]
#[UsesClass(\OCA\Shillinq\Support\Cents::class)]
#[UsesClass(\OCA\Shillinq\Support\RegisterSlug::class)]
final class SalesInvoiceParityTest extends TestCase {

	/**
	 * The current posting's default account numbers, as ledgers.
	 *
	 * @var array<string,string>
	 */
	private const ACCOUNTS = ['receivables' => '1100', 'revenue' => '8000', 'advances' => '2310'];

	/**
	 * Synthetic linked output VAT codes on the default output VAT account.
	 *
	 * @var array<string,array<string,mixed>>
	 */
	private const CODES = [
		'high-sales' => ['tariffCode' => 'high', 'direction' => 'output', 'rate' => 21, 'ledgerId' => 'led-2110'],
		'low-sales'  => ['tariffCode' => 'low', 'direction' => 'output', 'rate' => 9, 'ledgerId' => 'led-2110'],
	];

	/**
	 * Invoices covering lines, tariffs, charges, allowances, a breakdown, a deduction, a down payment and a credit note.
	 *
	 * @return array<string,array{0:array<string,mixed>}>
	 */
	public static function invoices(): array {
		$high    = ['netAmount' => 33.33, 'vatCategory' => 'S', 'vatRate' => 21];
		$hundred = ['netAmount' => 100] + $high;
		$low     = ['netAmount' => 10, 'vatCategory' => 'S', 'vatRate' => 9];
		$groups  = [['category' => 'S', 'rate' => 21, 'taxAmount' => 20.99], ['category' => 'S', 'rate' => 9, 'taxAmount' => 0.91]];
		$deduct  = [['netAmount' => 500], ['netAmount' => -200, 'downPaymentInvoiceId' => 'dp-1']];
		$single  = [['category' => 'S', 'rate' => 21, 'taxAmount' => 21]];
		$charged = ['chargesTotal' => 10, 'allowancesTotal' => 5];

		return [
			'two tariffs'          => [['vatAmount' => 21.90, 'grossAmount' => 131.89, 'invoiceLines' => [$high, $high, $high, $low]]],
			'charges, allowances'  => [['vatAmount' => 22.05, 'grossAmount' => 127.05, 'invoiceLines' => [$hundred]] + $charged],
			'breakdown'            => [['vatAmount' => 21.90, 'grossAmount' => 131.90, 'vatBreakdown' => $groups, 'invoiceLines' => [$hundred, $low]]],
			'deduction'            => [['vatAmount' => 0, 'grossAmount' => 300, 'invoiceLines' => $deduct]],
			'down payment'         => [['downPayment' => ['kind' => 'down-payment'], 'vatAmount' => 21, 'grossAmount' => 121, 'invoiceLines' => [$hundred]]],
			'credit note'          => [['vatAmount' => -21, 'grossAmount' => -121, 'invoiceLines' => [['netAmount' => -100] + $high]]],
			'without lines'        => [['netAmount' => 100, 'vatAmount' => 21, 'grossAmount' => 121, 'vatBreakdown' => $single]],
			'without lines or VAT' => [['netAmount' => 40, 'vatAmount' => 0, 'grossAmount' => 40]],
		];
	}

	/**
	 * Each ledger's balance from the type 2 booking equals the current posting's.
	 *
	 * @param array<string,mixed> $invoice The ARInvoice.
	 *
	 * @return void
	 */
	#[DataProvider('invoices')]
	public function testEveryLedgerEndsOnTheSameBalance(array $invoice): void {
		$current = [];
		foreach ($this->currentPosting($invoice)['lines'] as $line) {
			$ledger           = 'led-'.$line['accountNumber'];
			$current[$ledger] = (($current[$ledger] ?? 0) + self::signed(side: $line['side'], amount: (int) $line['cents']));
		}

		$booked = [];
		foreach ((new BookingJournal(self::CODES))->lines(self::builder()->booking($invoice, 'inv-1')) as $line) {
			$booked[$line['ledgerId']] = (($booked[$line['ledgerId']] ?? 0) + self::signed(side: $line['side'], amount: (int) $line['amount']));
		}

		ksort($current);
		ksort($booked);
		$this->assertSame(array_filter($current), array_filter($booked));
	}

	/**
	 * The current posting of an invoice, through the action's own mapping.
	 *
	 * @param array<string,mixed> $invoice The ARInvoice.
	 *
	 * @return array<string,mixed>
	 */
	private function currentPosting(array $invoice): array {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(static fn (string $app, string $key, string $default = ''): string => $default);
		$objects = new InMemoryObjectServiceStub(data: [], findAllRendersEntities: true);
		$action  = new MaterialiseGlTransactionAction($objects, $appConfig, $this->createMock(LoggerInterface::class));

		return (new ReflectionMethod($action, 'mapArInvoice'))->invoke($action, $invoice, 'inv-1');
	}

	/**
	 * The type 2 builder over the default accounts.
	 *
	 * @return SalesInvoiceBooking
	 */
	private static function builder(): SalesInvoiceBooking {
		$ledger  = static fn (string $number): array => ['id' => 'led-'.$number, 'accountNumber' => $number];
		$ledgers = new AccountLedgers(array_map($ledger, array_values(self::ACCOUNTS)));
		$stamper = new VatLineStamper(objectService: new InMemoryObjectServiceStub(data: [], findAllRendersEntities: true), register: 'shillinq');

		return new SalesInvoiceBooking($stamper, ['codes' => self::CODES, 'ledgers' => $ledgers, 'accounts' => self::ACCOUNTS]);
	}

	/**
	 * An amount signed by its side: debit positive.
	 *
	 * @param string $side   `debit` or `credit`.
	 * @param int    $amount Cents.
	 *
	 * @return int
	 */
	private static function signed(string $side, int $amount): int {
		if ($side === 'credit') {
			return -$amount;
		}

		return $amount;
	}
}
